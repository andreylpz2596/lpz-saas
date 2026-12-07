<?php

namespace ByLopez\VentasAsesor\Services\Cartera;

use ByLopez\VentasAsesor\Enums\AlcanceVisibilidad;
use ByLopez\VentasAsesor\Enums\EstadoPago;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Webkul\User\Contracts\Admin as AdminContract;

/**
 * E2 (2026-12-07): seguimiento en Cartera de los pedidos que salieron con «Entregar con pago en validacion» (decision F6
 * `pago_en_validacion` que escribe Logistica). SOLO LECTURA y DERIVADO: no hay tabla de incidencias ni evento financiero propio.
 *
 * Estado de cada pedido, con el saldo ACTUAL de Cartera (misma fuente que todo lo demas):
 *  - pendiente (hoy / atrasada): sigue habiendo dinero sin revisar en el pedido. Atrasada desde el DIA SIGUIENTE (fecha local de
 *    operacion, APP_TIMEZONE) a la primera entrega con pago en validacion. Nunca se confirma nada por vencer el plazo.
 *  - incidencia: ya no hay nada por revisar y aun hay saldo → el cobro no quedo cubierto (tipicamente un comprobante rechazado
 *    despues de entregar). Saldo por recuperar = ese saldo. El despacho y el stock no se tocan.
 *  - resuelta: saldo 0 y nada por revisar.
 */
class EntregasPagoEnValidacionService
{
    public const HOY = 'hoy';

    public const ATRASADAS = 'atrasadas';

    public const INCIDENCIAS = 'incidencias';

    public const RESUELTAS = 'resueltas';

    public const FILTROS = [self::HOY, self::ATRASADAS, self::INCIDENCIAS, self::RESUELTAS];

    private const TIPO = 'pago_en_validacion';

    /** @var array<int, array<int, array<string, mixed>>> casos por actor (una sola lectura por peticion) */
    private array $memo = [];

    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected CarteraConsultaService $consulta,
    ) {}

    /** La decision existe donde Logistica tiene la migracion de E1; sin ella no hay nada que mostrar. */
    public static function disponible(): bool
    {
        static $disponible = null;

        return $disponible ??= Schema::hasTable('bylopez_lg_disposiciones_cobro') && Schema::hasColumn('bylopez_lg_disposiciones_cobro', 'pagos_referencia');
    }

    /**
     * Un caso por pedido (aunque haya salido en varias entregas parciales), dentro del alcance de Cartera del actor.
     *
     * @return array<int, array{order_id: int, increment_id: string, fecha: string, dias: int, responsables: list<string>,
     *               pagos_referencia: list<int>, rechazados: list<int>, sin_revisar: float, saldo: float, estado: string}>
     */
    public function casos(AdminContract $actor): array
    {
        $clave = (int) $actor->getAuthIdentifier();

        if (isset($this->memo[$clave])) {
            return $this->memo[$clave];
        }

        if (! self::disponible() || ($alcance = $this->autorizacion->alcanceDeCartera($actor)) === AlcanceVisibilidad::NINGUNO) {
            return $this->memo[$clave] = [];
        }

        $consulta = DB::table('bylopez_lg_disposiciones_cobro as d')->join('orders as o', 'o.id', '=', 'd.order_id')
            ->where('d.tipo', self::TIPO)->orderBy('d.id');

        if ($alcance === AlcanceVisibilidad::PROPIOS) {
            $consulta->join('bylopez_va_order_attributions as at', 'at.order_id', '=', 'd.order_id')->where('at.advisor_id', (int) $actor->getAuthIdentifier());
        }

        $grupos = [];

        foreach ($consulta->get(['d.order_id', 'd.created_at', 'd.actor_name_snapshot', 'd.pagos_referencia', 'o.increment_id']) as $d) {
            $id = (int) $d->order_id;
            $g = $grupos[$id] ??= ['order_id' => $id, 'increment_id' => (string) $d->increment_id, 'desde' => (string) $d->created_at, 'responsables' => [], 'pagos' => []];
            $g['responsables'][] = (string) $d->actor_name_snapshot;

            foreach (json_decode((string) $d->pagos_referencia, true) ?: [] as $p) {
                if (($p['estado'] ?? null) === EstadoPago::SIN_REVISAR->value) {
                    $g['pagos'][] = (int) $p['pago_id'];
                }
            }

            $grupos[$id] = $g;
        }

        if ($grupos === []) {
            return $this->memo[$clave] = [];
        }

        $saldos = $this->consulta->saldosDePedidos(array_keys($grupos));
        $todosLosPagos = array_values(array_unique(array_merge(...array_map(fn ($g) => $g['pagos'], array_values($grupos)))));
        $pagos = $todosLosPagos === [] ? collect() : DB::table('bylopez_va_pagos')->whereIn('id', $todosLosPagos)->get(['id', 'estado', 'revisado_en'])->keyBy('id');
        $hoy = CarbonImmutable::now()->startOfDay();
        $casos = [];

        foreach ($grupos as $id => $g) {
            $s = $saldos[$id] ?? null;
            $sinRevisar = round((float) ($s?->sinRevisar ?? 0), 2);
            $saldo = round((float) ($s?->saldo ?? 0), 2);
            $desde = CarbonImmutable::parse($g['desde']);
            $referencia = array_values(array_unique($g['pagos']));
            $rechazados = array_values(array_filter($referencia, fn ($p) => ($pagos[$p]->estado ?? null) === EstadoPago::RECHAZADO->value
                && $pagos[$p]->revisado_en !== null && CarbonImmutable::parse($pagos[$p]->revisado_en)->greaterThanOrEqualTo($desde->startOfSecond())));

            $estado = match (true) {
                $sinRevisar > 0.001 => $desde->startOfDay()->lessThan($hoy) ? self::ATRASADAS : self::HOY,
                $saldo > 0.001 => self::INCIDENCIAS,
                default => self::RESUELTAS,
            };

            $casos[$id] = [
                'order_id' => $id,
                'increment_id' => $g['increment_id'],
                'fecha' => $desde->toDateTimeString(),
                'dias' => (int) $desde->startOfDay()->diffInDays($hoy),
                'responsables' => array_values(array_unique($g['responsables'])),
                'pagos_referencia' => $referencia,
                'rechazados' => $rechazados,
                'sin_revisar' => $sinRevisar,
                'saldo' => $saldo,
                'estado' => $estado,
            ];
        }

        return $this->memo[$clave] = $casos;
    }

    /**
     * @return array{disponible: bool, hoy: int, atrasadas: int, incidencias: int, resueltas: int, monto_en_revision: float, saldo_por_recuperar: float}
     */
    public function indicadores(AdminContract $actor): array
    {
        $casos = collect($this->casos($actor));
        $de = fn (string $estado) => $casos->where('estado', $estado);

        return [
            'disponible' => self::disponible(),
            'hoy' => $de(self::HOY)->count(),
            'atrasadas' => $de(self::ATRASADAS)->count(),
            'incidencias' => $de(self::INCIDENCIAS)->count(),
            'resueltas' => $de(self::RESUELTAS)->count(),
            'monto_en_revision' => round((float) $casos->whereIn('estado', [self::HOY, self::ATRASADAS])->sum('sin_revisar'), 2),
            'saldo_por_recuperar' => round((float) $de(self::INCIDENCIAS)->sum('saldo'), 2),
        ];
    }

    /**
     * Pagos que muestra la bandeja con el filtro `?entrega=`: pendientes → los pagos SIN REVISAR del pedido (lo que hay que revisar);
     * incidencias → los comprobantes rechazados despues de entregar (o, si no los hay, los de la entrega); resueltas → los de la entrega.
     *
     * @return list<int>
     */
    public function pagosDelFiltro(AdminContract $actor, string $filtro): array
    {
        $casos = array_filter($this->casos($actor), fn ($c) => $c['estado'] === $filtro);

        if ($casos === []) {
            return [];
        }

        if (in_array($filtro, [self::HOY, self::ATRASADAS], true)) {
            return DB::table('bylopez_va_aplicaciones_pago as a')->join('bylopez_va_pagos as p', 'p.id', '=', 'a.pago_id')
                ->whereIn('a.order_id', array_keys($casos))->whereNull('a.anulada_en')->where('p.estado', EstadoPago::SIN_REVISAR->value)
                ->distinct()->pluck('p.id')->map(fn ($i) => (int) $i)->all();
        }

        $ids = [];

        foreach ($casos as $c) {
            array_push($ids, ...($filtro === self::INCIDENCIAS && $c['rechazados'] !== [] ? $c['rechazados'] : $c['pagos_referencia']));
        }

        return array_values(array_unique($ids));
    }

    /** Caso del pedido (para marcar la tarjeta del pago en la bandeja), o null. */
    public function casoDePedido(AdminContract $actor, int $orderId): ?array
    {
        return $this->casos($actor)[$orderId] ?? null;
    }
}
