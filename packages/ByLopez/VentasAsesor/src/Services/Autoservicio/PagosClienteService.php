<?php

namespace ByLopez\VentasAsesor\Services\Autoservicio;

use ByLopez\VentasAsesor\Enums\EstadoPago;
use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Support\Cartera\MediosCobro;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Webkul\Customer\Models\Customer;

/**
 * «Mis pagos» del cliente de autoservicio (2026-12-16): sus pagos, a qué pedidos se aplicó cada uno y sus comprobantes.
 *
 * Solo lectura y SOLO lo del cliente vinculado: pagos con `customer_id` = el cliente y aplicaciones a pedidos suyos. Nunca
 * expone quién registró o revisó, el motivo interno de un rechazo, observaciones ni rutas de archivos. El comprobante se
 * sirve por una ruta propia del autoservicio que vuelve a comprobar que el pago es del cliente.
 *
 * Estados para el cliente: confirmado, verificacion (sin revisar: ya descontado del saldo) y no_confirmado (rechazado o
 * reversado: no cuenta). El «hoy» de cada pedido es su saldo ACTUAL en Cartera, no el del día del pago.
 */
class PagosClienteService
{
    public const MAXIMO = 300;

    public const CONFIRMADO = 'confirmado';

    public const VERIFICACION = 'verificacion';

    public const NO_CONFIRMADO = 'no_confirmado';

    public function __construct(protected MediosCobro $medios) {}

    /**
     * Todos los pagos del cliente, del más reciente al más antiguo.
     *
     * @param  array<int, array{saldo: float}>  $cuentas  saldos de Cartera por pedido (los de PedidosClienteService)
     * @return list<array<string, mixed>>
     */
    public function listar(Customer $cliente, array $cuentas): array
    {
        $pagos = DB::table('bylopez_va_pagos')->where('customer_id', $cliente->id)
            ->orderByDesc('fecha_pago')->orderByDesc('id')->limit(self::MAXIMO)
            ->get(['id', 'monto', 'medio_cobro', 'plataforma', 'grupo_pago', 'fecha_pago', 'referencia', 'estado']);

        if ($pagos->isEmpty()) {
            return [];
        }

        $ids = $pagos->pluck('id')->map(fn ($id) => (int) $id)->all();
        $aplicaciones = $this->aplicaciones($cliente, $ids);
        $comprobantes = $this->comprobantes($ids);
        $grupos = $this->grupos($pagos);

        return $pagos->map(function ($p) use ($aplicaciones, $comprobantes, $grupos, $cuentas) {
            $estado = $this->estado((string) $p->estado);
            $propias = $aplicaciones->get((int) $p->id, collect());
            // Un pago que no cuenta conserva sus aplicaciones solo para nombrar los pedidos (anuladas al rechazarlo).
            $vigentes = $estado === self::NO_CONFIRMADO ? $propias : $propias->whereNull('anulada_en');

            return [
                'id' => (int) $p->id,
                'monto' => (float) $p->monto,
                'fecha' => (string) $p->fecha_pago,
                'medio' => $this->medio((string) $p->medio_cobro, $p->plataforma),
                'saldo_a_favor' => $p->medio_cobro === 'credito_cliente',
                'referencia' => $p->referencia ?: null,
                'estado' => $estado,
                'grupo' => $grupos[(int) $p->id] ?? null,
                'comprobantes' => array_values(($comprobantes[(int) $p->id] ?? collect())->all()),
                'pedidos' => $vigentes->map(fn ($a) => [
                    'id' => (int) $a->order_id,
                    'numero' => (string) $a->increment_id,
                    'monto' => (float) $a->monto,
                    // Hoy: pagado, cuánto le falta, o sin cifras (fuera de Cartera / en revisión / pago que no cuenta).
                    'saldo_hoy' => $estado === self::NO_CONFIRMADO || ! isset($cuentas[(int) $a->order_id]) ? null : (float) $cuentas[(int) $a->order_id]['saldo'],
                ])->values()->all(),
            ];
        })->values()->all();
    }

    /**
     * Pagos que cubren cada pedido (para la línea «con qué se pagó» y el detalle). Solo pagos que cuentan.
     *
     * @param  list<int>  $orderIds
     * @return array<int, list<array<string, mixed>>>
     */
    public function porPedido(Customer $cliente, array $orderIds, bool $conComprobantes = false): array
    {
        if ($orderIds === []) {
            return [];
        }

        $filas = DB::table('bylopez_va_aplicaciones_pago as a')
            ->join('bylopez_va_pagos as p', 'p.id', '=', 'a.pago_id')
            ->join('orders as o', 'o.id', '=', 'a.order_id')
            ->where('p.customer_id', $cliente->id)->where('o.customer_id', $cliente->id)
            ->whereIn('a.order_id', $orderIds)->whereNull('a.anulada_en')
            ->whereIn('p.estado', [EstadoPago::CONFIRMADO->value, EstadoPago::SIN_REVISAR->value])
            ->orderBy('p.fecha_pago')->orderBy('p.id')
            ->get(['a.order_id', 'a.monto as aplicado', 'p.id as pago_id', 'p.monto', 'p.medio_cobro', 'p.plataforma', 'p.fecha_pago', 'p.estado']);

        if ($filas->isEmpty()) {
            return [];
        }

        $pagoIds = $filas->pluck('pago_id')->unique()->map(fn ($id) => (int) $id)->values()->all();
        // Cuántos pedidos cubre cada pago: un pago repartido se nombra «abono».
        $repartos = DB::table('bylopez_va_aplicaciones_pago')->whereIn('pago_id', $pagoIds)->whereNull('anulada_en')
            ->groupBy('pago_id')->pluck(DB::raw('count(*)'), 'pago_id');
        $comprobantes = $conComprobantes ? $this->comprobantes($pagoIds) : collect();

        return $filas->groupBy('order_id')->map(fn (Collection $g) => $g->map(fn ($f) => [
            'pago_id' => (int) $f->pago_id,
            'aplicado' => (float) $f->aplicado,
            'monto' => (float) $f->monto,
            'fecha' => (string) $f->fecha_pago,
            'medio' => $this->medio((string) $f->medio_cobro, $f->plataforma),
            'saldo_a_favor' => $f->medio_cobro === 'credito_cliente',
            'estado' => $this->estado((string) $f->estado),
            'pedidos_cubiertos' => (int) ($repartos[(int) $f->pago_id] ?? 1),
            'comprobantes' => $conComprobantes ? array_values(($comprobantes[(int) $f->pago_id] ?? collect())->all()) : [],
        ])->values()->all())->mapWithKeys(fn ($v, $k) => [(int) $k => $v])->all();
    }

    /**
     * El pago más reciente que cuenta (confirmado o en verificación) y cuántos pedidos cubrió; null si no tiene.
     *
     * @return array{id: int, monto: float, fecha: string, estado: string, pedidos: int}|null
     */
    public function ultimo(Customer $cliente): ?array
    {
        $p = DB::table('bylopez_va_pagos')->where('customer_id', $cliente->id)
            ->whereIn('estado', [EstadoPago::CONFIRMADO->value, EstadoPago::SIN_REVISAR->value])
            ->orderByDesc('fecha_pago')->orderByDesc('id')->first(['id', 'monto', 'fecha_pago', 'estado']);

        if (! $p) {
            return null;
        }

        return [
            'id' => (int) $p->id,
            'monto' => (float) $p->monto,
            'fecha' => (string) $p->fecha_pago,
            'estado' => $this->estado((string) $p->estado),
            'pedidos' => DB::table('bylopez_va_aplicaciones_pago')->where('pago_id', $p->id)->whereNull('anulada_en')->count(),
        ];
    }

    public function contar(Customer $cliente): int
    {
        return DB::table('bylopez_va_pagos')->where('customer_id', $cliente->id)->count();
    }

    /**
     * Archivo de un comprobante, solo si el pago es del cliente y el evento es una evidencia de ese pago.
     *
     * @return array{ruta: string, nombre: string}|null
     */
    public function archivoComprobante(Customer $cliente, int $pagoId, int $eventoId): ?array
    {
        $esSuyo = DB::table('bylopez_va_pagos')->where('id', $pagoId)->where('customer_id', $cliente->id)->exists();

        if (! $esSuyo) {
            return null;
        }

        $evento = DB::table('bylopez_va_pagos_eventos')->where('id', $eventoId)->where('pago_id', $pagoId)
            ->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->first(['datos']);
        $datos = $evento ? (json_decode((string) $evento->datos, true) ?: []) : [];
        $ruta = (string) ($datos['ruta'] ?? '');

        if (! str_starts_with($ruta, 'ventas-asesor/pagos/') || str_contains($ruta, '..')) {
            return null;
        }

        return ['ruta' => $ruta, 'nombre' => (string) ($datos['nombre'] ?? 'comprobante')];
    }

    protected function estado(string $estado): string
    {
        return match ($estado) {
            EstadoPago::CONFIRMADO->value => self::CONFIRMADO,
            EstadoPago::SIN_REVISAR->value => self::VERIFICACION,
            default => self::NO_CONFIRMADO,
        };
    }

    protected function medio(string $codigo, ?string $plataforma): string
    {
        if ($codigo === 'credito_cliente') {
            return 'Saldo a favor';
        }

        $etiqueta = $this->medios->existe($codigo) ? $this->medios->etiqueta($codigo) : ucfirst($codigo);
        $plataforma = $this->medios->etiquetaPlataforma($plataforma);

        return $plataforma === null ? $etiqueta : $etiqueta.' · '.$plataforma;
    }

    /** Aplicaciones de los pagos a pedidos DEL CLIENTE (todas; el llamador decide si cuenta las anuladas). */
    protected function aplicaciones(Customer $cliente, array $pagoIds): Collection
    {
        return DB::table('bylopez_va_aplicaciones_pago as a')
            ->join('orders as o', 'o.id', '=', 'a.order_id')
            ->whereIn('a.pago_id', $pagoIds)->where('o.customer_id', $cliente->id)
            ->orderBy('a.order_id')
            ->get(['a.pago_id', 'a.order_id', 'a.monto', 'a.anulada_en', 'o.increment_id'])
            ->groupBy(fn ($a) => (int) $a->pago_id);
    }

    /** Comprobantes (evidencias) por pago, con la URL del autoservicio. */
    protected function comprobantes(array $pagoIds): Collection
    {
        return DB::table('bylopez_va_pagos_eventos')->whereIn('pago_id', $pagoIds)
            ->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->orderBy('id')
            ->get(['id', 'pago_id', 'datos'])
            ->map(function ($e) {
                $datos = json_decode((string) $e->datos, true) ?: [];

                return isset($datos['ruta']) ? [
                    'pago_id' => (int) $e->pago_id,
                    'es_imagen' => str_starts_with((string) ($datos['mime'] ?? ''), 'image/'),
                    'es_pdf' => ($datos['mime'] ?? '') === 'application/pdf',
                    'url_ver' => route('admin.autoservicio.pagos.comprobante', ['pago' => $e->pago_id, 'evento' => $e->id, 'ver' => 1]),
                    'url_descargar' => route('admin.autoservicio.pagos.comprobante', ['pago' => $e->pago_id, 'evento' => $e->id]),
                ] : null;
            })
            ->filter()
            ->groupBy('pago_id');
    }

    /** Pagos que son parte de un abono combinado (varias transferencias con el mismo `grupo_pago`). */
    protected function grupos(Collection $pagos): array
    {
        $salida = [];

        foreach ($pagos->whereNotNull('grupo_pago')->groupBy('grupo_pago') as $partes) {
            if ($partes->count() < 2) {
                continue;
            }

            foreach ($partes as $p) {
                $salida[(int) $p->id] = ['partes' => $partes->count(), 'total' => round((float) $partes->sum('monto'), 2)];
            }
        }

        return $salida;
    }
}
