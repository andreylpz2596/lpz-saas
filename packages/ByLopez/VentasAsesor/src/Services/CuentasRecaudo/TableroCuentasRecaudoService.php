<?php

namespace ByLopez\VentasAsesor\Services\CuentasRecaudo;

use ByLopez\VentasAsesor\Models\CuentaRecaudo;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Doc. 38: «cuanto entro a cada cuenta». Solo LEE `bylopez_va_pagos` (no hay saldos guardados que se puedan desfasar).
 * Confirmado = dinero ya validado; en revision = registrado sin revisar. Rechazados y reversados nunca suman. El periodo
 * se mide por la FECHA DEL PAGO (la del comprobante), no por la fecha de registro.
 */
class TableroCuentasRecaudoService
{
    public const PERIODOS = ['mes', 'mes_pasado', 'todo', 'rango'];

    /**
     * @param  array{periodo?: ?string, desde?: ?string, hasta?: ?string, dueno?: ?string, inactivas?: bool}  $f
     * @return array{filtros: array<string, mixed>, kpis: array<string, mixed>, cuentas: list<array<string, mixed>>}
     */
    public function resumen(array $f): array
    {
        $filtros = $this->filtros($f);

        $totales = $this->pagosDelPeriodo($filtros)
            ->whereNotNull('p.cuenta_recaudo_id')
            ->groupBy('p.cuenta_recaudo_id')
            ->get([
                'p.cuenta_recaudo_id',
                DB::raw("SUM(CASE WHEN p.estado = 'confirmado' THEN p.monto ELSE 0 END) as confirmado"),
                DB::raw("SUM(CASE WHEN p.estado = 'confirmado' THEN 1 ELSE 0 END) as n_confirmado"),
                DB::raw("SUM(CASE WHEN p.estado = 'sin_revisar' THEN p.monto ELSE 0 END) as revision"),
                DB::raw("SUM(CASE WHEN p.estado = 'sin_revisar' THEN 1 ELSE 0 END) as n_revision"),
                DB::raw('MAX(p.fecha_pago) as ultimo'),
            ])->keyBy('cuenta_recaudo_id');

        $cuentas = CuentaRecaudo::query()
            ->when(! $filtros['inactivas'], fn ($q) => $q->where('activa', true))
            ->when($filtros['dueno'] === 'bylopez', fn ($q) => $q->where('dueno_tipo', CuentaRecaudo::BYLOPEZ))
            ->when($filtros['dueno'] === 'terceros', fn ($q) => $q->where('dueno_tipo', '!=', CuentaRecaudo::BYLOPEZ))
            ->orderByDesc('activa')->orderBy('orden')->orderBy('alias')->get();

        $nombres = $this->nombresDuenos($cuentas);

        $filas = $cuentas->map(function (CuentaRecaudo $c) use ($totales, $nombres) {
            $t = $totales->get($c->id);

            return [
                'id' => $c->id,
                'alias' => $c->alias,
                'medio' => CuentasRecaudoService::nombreMedio($c),
                'tipo' => $c->tipo,
                'numero' => $c->numeroEnmascarado(),
                'titular' => $c->titular,
                'dueno_tipo' => $c->dueno_tipo,
                'dueno' => $nombres[$c->id] ?? 'ByLopez',
                'mostrar' => (bool) $c->mostrar_a_clientes,
                'activa' => (bool) $c->activa,
                'confirmado' => (float) ($t->confirmado ?? 0),
                'n_confirmado' => (int) ($t->n_confirmado ?? 0),
                'revision' => (float) ($t->revision ?? 0),
                'n_revision' => (int) ($t->n_revision ?? 0),
                'ultimo' => $t->ultimo ?? null,
            ];
        })->sortByDesc('confirmado')->values()->all();

        $sinIdentificar = $this->consultaSinIdentificar();

        return [
            'filtros' => $filtros,
            'kpis' => [
                'activas' => CuentaRecaudo::query()->where('activa', true)->count(),
                'mostradas' => CuentaRecaudo::query()->where('activa', true)->where('mostrar_a_clientes', true)->count(),
                'confirmado' => array_sum(array_column($filas, 'confirmado')),
                'n_confirmado' => array_sum(array_column($filas, 'n_confirmado')),
                'revision' => array_sum(array_column($filas, 'revision')),
                'n_revision' => array_sum(array_column($filas, 'n_revision')),
                'sin_identificar' => (int) (clone $sinIdentificar)->count(),
                'sin_identificar_monto' => (float) (clone $sinIdentificar)->sum('p.monto'),
                'pendientes' => (int) DB::table('bylopez_va_pagos')->where('cuenta_asignacion', AsignadorCuentaRecaudo::PENDIENTE)->count(),
            ],
            'cuentas' => $filas,
        ];
    }

    /** Pagos de UNA cuenta en el periodo, del mas reciente al mas antiguo. */
    public function pagosDeCuenta(CuentaRecaudo $cuenta, array $f, int $porPagina = 25): LengthAwarePaginator
    {
        $filtros = $this->filtros($f);

        $pagina = $this->pagosDelPeriodo($filtros)
            ->where('p.cuenta_recaudo_id', $cuenta->id)
            ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
            ->orderByDesc('p.fecha_pago')->orderByDesc('p.id')
            ->select(['p.id', 'p.fecha_pago', 'p.hora_pago', 'p.monto', 'p.estado', 'p.plataforma', 'p.referencia', 'p.cuenta_asignacion',
                'p.customer_id', DB::raw("TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) as cliente")])
            ->paginate($porPagina)->withQueryString();

        return $this->conPedidos($pagina);
    }

    /** Totales de UNA cuenta en el periodo (mismas reglas que el resumen). */
    public function totalesDeCuenta(CuentaRecaudo $cuenta, array $f): array
    {
        $t = $this->pagosDelPeriodo($this->filtros($f))->where('p.cuenta_recaudo_id', $cuenta->id)->first([
            DB::raw("COALESCE(SUM(CASE WHEN p.estado = 'confirmado' THEN p.monto ELSE 0 END), 0) as confirmado"),
            DB::raw("SUM(CASE WHEN p.estado = 'confirmado' THEN 1 ELSE 0 END) as n_confirmado"),
            DB::raw("COALESCE(SUM(CASE WHEN p.estado = 'sin_revisar' THEN p.monto ELSE 0 END), 0) as revision"),
            DB::raw("SUM(CASE WHEN p.estado = 'sin_revisar' THEN 1 ELSE 0 END) as n_revision"),
        ]);

        return ['confirmado' => (float) $t->confirmado, 'n_confirmado' => (int) $t->n_confirmado, 'revision' => (float) $t->revision, 'n_revision' => (int) $t->n_revision];
    }

    /** Transferencias que el sistema no pudo asignar (de cualquier fecha), con el motivo. */
    public function sinIdentificar(int $limite = 100): array
    {
        $filas = $this->consultaSinIdentificar()
            ->leftJoin('customers as c', 'c.id', '=', 'p.customer_id')
            ->orderByDesc('p.fecha_pago')->orderByDesc('p.id')->limit($limite)
            ->get(['p.id', 'p.fecha_pago', 'p.monto', 'p.estado', 'p.plataforma', 'p.cuenta_motivo', 'p.customer_id',
                DB::raw("TRIM(CONCAT(COALESCE(c.first_name, ''), ' ', COALESCE(c.last_name, ''))) as cliente")]);

        $pedidos = $this->pedidosDe($filas->pluck('id')->all());

        return $filas->map(fn ($f) => [
            'id' => (int) $f->id,
            'fecha' => (string) $f->fecha_pago,
            'monto' => (float) $f->monto,
            'estado' => (string) $f->estado,
            'plataforma' => $f->plataforma,
            'motivo' => $f->cuenta_motivo,
            'cliente' => $f->cliente !== '' ? $f->cliente : null,
            'pedidos' => $pedidos[(int) $f->id] ?? [],
        ])->all();
    }

    /** @return array{periodo: string, desde: ?string, hasta: ?string, dueno: string, inactivas: bool} */
    public function filtros(array $f): array
    {
        $periodo = in_array($f['periodo'] ?? null, self::PERIODOS, true) ? $f['periodo'] : 'mes';
        $hoy = CarbonImmutable::today();
        $fecha = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? $v : null;

        [$desde, $hasta] = match ($periodo) {
            'mes' => [$hoy->startOfMonth()->toDateString(), $hoy->endOfMonth()->toDateString()],
            'mes_pasado' => [$hoy->subMonthNoOverflow()->startOfMonth()->toDateString(), $hoy->subMonthNoOverflow()->endOfMonth()->toDateString()],
            'rango' => [$fecha($f['desde'] ?? null), $fecha($f['hasta'] ?? null)],
            default => [null, null],
        };

        if ($desde !== null && $hasta !== null && $desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }

        return [
            'periodo' => $periodo,
            'desde' => $desde,
            'hasta' => $hasta,
            'dueno' => in_array($f['dueno'] ?? null, ['bylopez', 'terceros'], true) ? $f['dueno'] : 'todas',
            'inactivas' => (bool) ($f['inactivas'] ?? false),
        ];
    }

    protected function pagosDelPeriodo(array $filtros): Builder
    {
        return DB::table('bylopez_va_pagos as p')
            ->whereIn('p.estado', ['confirmado', 'sin_revisar'])
            ->when($filtros['desde'], fn ($q, $d) => $q->where('p.fecha_pago', '>=', $d))
            ->when($filtros['hasta'], fn ($q, $h) => $q->where('p.fecha_pago', '<=', $h));
    }

    protected function consultaSinIdentificar(): Builder
    {
        return DB::table('bylopez_va_pagos as p')
            ->where('p.cuenta_asignacion', AsignadorCuentaRecaudo::SIN_IDENTIFICAR)
            ->whereNull('p.cuenta_recaudo_id')
            ->whereNotIn('p.estado', ['rechazado', 'reversado']);
    }

    protected function conPedidos(LengthAwarePaginator $pagina): LengthAwarePaginator
    {
        $pedidos = $this->pedidosDe(collect($pagina->items())->pluck('id')->all());

        $pagina->setCollection($pagina->getCollection()->map(function ($f) use ($pedidos) {
            $f->pedidos = $pedidos[(int) $f->id] ?? [];

            return $f;
        }));

        return $pagina;
    }

    /** @return array<int, list<array{id: int, numero: string}>> pedidos vigentes a los que aplica cada pago. */
    protected function pedidosDe(array $pagoIds): array
    {
        if ($pagoIds === []) {
            return [];
        }

        $mapa = [];

        DB::table('bylopez_va_aplicaciones_pago as a')->join('orders as o', 'o.id', '=', 'a.order_id')
            ->whereIn('a.pago_id', $pagoIds)->whereNull('a.anulada_en')->orderBy('a.id')
            ->get(['a.pago_id', 'o.id', 'o.increment_id'])
            ->each(function ($r) use (&$mapa) {
                $mapa[(int) $r->pago_id][] = ['id' => (int) $r->id, 'numero' => (string) $r->increment_id];
            });

        return $mapa;
    }

    public function nombreDueno(CuentaRecaudo $cuenta): string
    {
        return $this->nombresDuenos(collect([$cuenta]))[$cuenta->id];
    }

    /** @return array<int, string> nombre del dueño por cuenta (taller, cortador o tercero). */
    protected function nombresDuenos($cuentas): array
    {
        $talleres = DB::table('bylopez_cc_talleres')->whereIn('id', $cuentas->pluck('taller_id')->filter()->all())->pluck('nombre', 'id');
        $cortadores = DB::table('bylopez_cc_cortadores')->whereIn('id', $cuentas->pluck('cortador_id')->filter()->all())->pluck('nombre', 'id');

        return $cuentas->mapWithKeys(fn (CuentaRecaudo $c) => [$c->id => match ($c->dueno_tipo) {
            'taller' => 'Taller · '.($talleres[$c->taller_id] ?? '—'),
            'cortador' => 'Cortador · '.($cortadores[$c->cortador_id] ?? '—'),
            'tercero' => (string) ($c->dueno_nombre ?: 'Tercero'),
            default => 'ByLopez',
        }])->all();
    }
}
