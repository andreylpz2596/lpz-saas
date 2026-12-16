<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Support\Moneda;
use Illuminate\Support\Facades\DB;

/**
 * Lectura del panel «Cuentas de transportadoras › 99 Envíos» (doc 21 §7). Solo lee. Cada indicador es UNA etapa del dinero y no se suman
 * entre sí (el mismo peso puede estar «acreditado en 99», luego «en custodia» y luego «recibido en banco»).
 */
class Panel99Service
{
    public const POR_PAGINA = 50;

    public function __construct(protected Retiros99Service $retiros) {}

    /** @return array<string, array{n:int, valor:?string, ayuda:string}> */
    public function indicadores(): array
    {
        $cuenta = $this->retiros->cuenta();
        $dec = fn ($v) => Formato99::decimal((int) Formato99::centavos($v ?? 0));
        $ayuda = fn (string $k, array $p = []) => (string) trans('logistica::conciliacion99.kpi_ayuda.'.$k, $p);

        $entregadoSinAcreditar = DB::table('bylopez_lg_guias as g')->where('g.origen_guia', Formato99::PROVEEDOR)->where('g.recaudo_esperado', '>', 0)
            ->whereExists(fn ($q) => $q->from('bylopez_lg_entregas as e')->whereColumn('e.shipment_id', 'g.shipment_id')->where('e.estado', 'confirmado'))
            ->whereNotExists(fn ($q) => $q->from('bylopez_lg_99_cartera as c')->whereColumn('c.guia_id', 'g.id')->where('c.estado_pago_norm', 'pagado')->whereNotNull('c.movimiento_id'))
            ->whereNotExists(fn ($q) => $q->from('bylopez_va_pagos as p')->whereColumn('p.guia_id', 'g.id')->whereIn('p.estado', ['sin_revisar', 'confirmado']))
            ->selectRaw('COUNT(*) n, SUM(g.recaudo_esperado) s')->first();
        $acreditado = DB::table('bylopez_lg_99_cartera')->where('estado_pago_norm', 'pagado')->whereNotNull('movimiento_id')->whereNotNull('order_id')->selectRaw('COUNT(*) n, SUM(acreditado) s')->first();
        $propuestas = DB::table('bylopez_lg_99_cartera')->where('propuesta_estado', 'pendiente')->selectRaw('COUNT(*) n, SUM(propuesta_importe) s')->first();
        $custodia = DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $cuenta->id)->where('concepto', 'recaudo')->where('estado', 'abierto')->selectRaw('COUNT(*) n, SUM(importe) s')->first();
        $retirosProceso = DB::table('bylopez_lg_99_retiros')->where('estado_norm', 'pendiente')->selectRaw('COUNT(*) n, SUM(solicitado) s')->first();
        $recibido = DB::table('bylopez_lg_99_retiros')->whereIn('estado_conciliacion', ['recibido', 'recibido_con_diferencia'])->selectRaw('COUNT(*) n, SUM(recibido_banco) s, SUM(distribuido) d')->first();
        $diferencias = DB::table('bylopez_lg_99_cartera')->whereIn('clasificacion', ['conciliable_con_diferencia', 'cobro_insuficiente', 'acreditacion_ambigua', 'guia_ambigua', 'origen_distinto'])
            ->where('propuesta_estado', '<>', 'aprobada')->selectRaw('COUNT(*) n, SUM(ABS(COALESCE(diferencia,0))) s')->first();
        $sinPedido = DB::table('bylopez_lg_99_cartera')->where('clasificacion', 'sin_pedido')->where('estado_pago_norm', 'pagado')->selectRaw('COUNT(*) n, SUM(consignado) s')->first();
        $devoluciones = DB::table('bylopez_lg_99_cartera as c')->where('c.clasificacion', 'devolucion_reportada')->whereNotNull('c.shipment_id')
            ->whereNotExists(fn ($q) => $q->from('bylopez_lg_recepciones_devolucion as r')->whereColumn('r.shipment_id', 'c.shipment_id')->where('r.estado', 'confirmado'))->count();
        $extracto = $this->saldoExtracto();
        $ultimoCorte = DB::table('bylopez_lg_99_cortes')->whereNotNull('disponible_reportado')->orderByDesc('hasta')->first(['consecutivo', 'disponible_reportado', 'hasta']);

        return [
            'entregado_sin_acreditar' => ['n' => (int) $entregadoSinAcreditar->n, 'valor' => $dec($entregadoSinAcreditar->s), 'ayuda' => $ayuda('entregado_sin_acreditar'), 'filtro' => null],
            'acreditado_99' => ['n' => (int) $acreditado->n, 'valor' => $dec($acreditado->s), 'ayuda' => $ayuda('acreditado_99'), 'filtro' => 'acreditado'],
            'por_conciliar' => ['n' => (int) $propuestas->n, 'valor' => $dec($propuestas->s), 'ayuda' => $ayuda('por_conciliar'), 'filtro' => 'pendiente'],
            'en_custodia' => ['n' => (int) $custodia->n, 'valor' => $dec($custodia->s), 'ayuda' => $ayuda('en_custodia'), 'filtro' => null],
            'disponible' => ['n' => 0, 'valor' => $ultimoCorte?->disponible_reportado, 'ayuda' => $ayuda('disponible', ['corte' => $ultimoCorte?->consecutivo ?? '—', 'extracto' => Moneda::formatear(Formato99::decimal($extracto))]), 'filtro' => null],
            'retiros_en_proceso' => ['n' => (int) $retirosProceso->n, 'valor' => $dec($retirosProceso->s), 'ayuda' => $ayuda('retiros_en_proceso'), 'filtro' => null],
            'recibido_banco' => ['n' => (int) $recibido->n, 'valor' => $dec($recibido->s), 'ayuda' => $ayuda('recibido_banco', ['resto' => Moneda::formatear(Formato99::decimal((int) Formato99::centavos($recibido->s ?? 0) - (int) Formato99::centavos($recibido->d ?? 0)))]), 'filtro' => null],
            'diferencias' => ['n' => (int) $diferencias->n, 'valor' => $dec($diferencias->s), 'ayuda' => $ayuda('diferencias'), 'filtro' => 'diferencias'],
            'sin_pedido' => ['n' => (int) $sinPedido->n, 'valor' => $dec($sinPedido->s), 'ayuda' => $ayuda('sin_pedido'), 'filtro' => 'sin_pedido'],
            'devoluciones' => ['n' => $devoluciones, 'valor' => null, 'ayuda' => $ayuda('devoluciones'), 'filtro' => 'devolucion_reportada'],
        ];
    }

    /** Saldo reconstruido de TODO el extracto cargado (Σ entradas − Σ salidas), en centavos. Sin saldo inicial. */
    public function saldoExtracto(): int
    {
        $r = DB::table('bylopez_lg_99_movimientos')->selectRaw("SUM(CASE WHEN tipo='entrada' THEN importe ELSE -importe END) s")->value('s');

        return (int) Formato99::centavos($r ?? 0);
    }

    /** @param  array<string, mixed>  $f */
    public function guias(array $f, int $pagina = 1): array
    {
        $q = DB::table('bylopez_lg_99_cartera as c')->leftJoin('orders as o', 'o.id', '=', 'c.order_id')
            ->leftJoin('customers as cu', 'cu.id', '=', 'c.customer_id');

        if ($v = Formato99::texto($f['pedido'] ?? null, 40)) {
            $q->where(fn ($s) => $s->where('o.increment_id', 'like', '%'.$v.'%')->orWhere('c.order_id', ctype_digit($v) ? (int) $v : 0));
        }

        if ($v = Formato99::texto($f['guia'] ?? null, 40)) {
            $q->where('c.numero_guia', 'like', '%'.$v.'%');
        }

        if ($v = Formato99::texto($f['cliente'] ?? null, 80)) {
            $q->where(fn ($s) => $s->where('cu.first_name', 'like', '%'.$v.'%')->orWhere('cu.last_name', 'like', '%'.$v.'%'));
        }

        if ($v = Formato99::texto($f['transportadora'] ?? null, 40)) {
            $q->where('c.transportadora_codigo', $v);
        }

        if ($v = Formato99::texto($f['asesor'] ?? null, 10)) {
            $q->whereExists(fn ($s) => $s->from('bylopez_va_order_attributions as a')->whereColumn('a.order_id', 'c.order_id')->where('a.advisor_id', (int) $v));
        }

        if ($v = Formato99::fecha($f['desde'] ?? null)) {
            $q->where('c.fecha_consignacion', '>=', $v->format('Y-m-d 00:00:00'));
        }

        if ($v = Formato99::fecha($f['hasta'] ?? null)) {
            $q->where('c.fecha_consignacion', '<=', $v->format('Y-m-d 23:59:59'));
        }

        match ($f['estado'] ?? null) {
            'pendiente', 'aprobada', 'descartada' => $q->where('c.propuesta_estado', $f['estado']),
            'diferencias' => $q->whereIn('c.clasificacion', ['conciliable_con_diferencia', 'cobro_insuficiente', 'acreditacion_ambigua', 'guia_ambigua', 'origen_distinto'])->where('c.propuesta_estado', '<>', 'aprobada'),
            'acreditado' => $q->where('c.estado_pago_norm', 'pagado')->whereNotNull('c.movimiento_id')->whereNotNull('c.order_id'),
            'con_pedido' => $q->whereNotNull('c.order_id'),
            null, '' => null,
            default => in_array($f['estado'], Clasificador99::CLASIFICACIONES, true) ? $q->where('c.clasificacion', $f['estado']) : null,
        };

        if (! empty($f['solo_diferencia'])) {
            $q->whereNotNull('c.diferencia')->where('c.diferencia', '<>', 0);
        }

        if ($v = (int) ($f['corte'] ?? 0)) {
            $corte = DB::table('bylopez_lg_99_cortes')->where('id', $v)->first(['desde', 'hasta']);

            if ($corte) {
                $q->whereExists(fn ($s) => $s->from('bylopez_lg_99_movimientos as m')->whereColumn('m.id', 'c.movimiento_id')->whereBetween('m.fecha', [$corte->desde, $corte->hasta]));
            }
        }

        $total = (clone $q)->count();
        $filas = $q->orderByRaw("FIELD(c.propuesta_estado,'pendiente','sin_propuesta','descartada','aprobada')")->orderByDesc('c.fecha_consignacion')->orderByDesc('c.id')
            ->forPage(max(1, $pagina), self::POR_PAGINA)
            ->get(['c.*', 'o.increment_id', DB::raw("TRIM(CONCAT(COALESCE(cu.first_name,''),' ',COALESCE(cu.last_name,''))) AS cliente")]);

        return ['filas' => $filas, 'total' => $total, 'pagina' => max(1, $pagina), 'paginas' => (int) max(1, ceil($total / self::POR_PAGINA))];
    }

    public function movimientos(array $f, int $pagina = 1): array
    {
        $q = DB::table('bylopez_lg_99_movimientos');

        if ($v = Formato99::texto($f['guia'] ?? null, 40)) {
            $q->where('numero_guia', 'like', '%'.$v.'%');
        }

        if (($v = $f['concepto'] ?? null) && $v !== '') {
            $q->where('concepto_norm', $v);
        }

        if ($v = Formato99::fecha($f['desde'] ?? null)) {
            $q->where('fecha', '>=', $v->format('Y-m-d 00:00:00'));
        }

        if ($v = Formato99::fecha($f['hasta'] ?? null)) {
            $q->where('fecha', '<=', $v->format('Y-m-d 23:59:59'));
        }

        $total = (clone $q)->count();
        $resumen = (clone $q)->selectRaw("SUM(CASE WHEN tipo='entrada' THEN importe ELSE 0 END) e, SUM(CASE WHEN tipo='salida' THEN importe ELSE 0 END) s")->first();

        return ['filas' => $q->orderByDesc('fecha')->orderByDesc('id')->forPage(max(1, $pagina), self::POR_PAGINA)->get(), 'total' => $total, 'pagina' => max(1, $pagina),
            'paginas' => (int) max(1, ceil($total / self::POR_PAGINA)), 'entradas' => Formato99::decimal((int) Formato99::centavos($resumen->e ?? 0)),
            'salidas' => Formato99::decimal((int) Formato99::centavos($resumen->s ?? 0))];
    }

    public function retiros(): array
    {
        return DB::table('bylopez_lg_99_retiros')->orderByDesc('fecha_solicitud')->orderByDesc('id')->get()->all();
    }

    public function cortes(): array
    {
        return DB::table('bylopez_lg_99_cortes')->orderByDesc('desde')->orderByDesc('id')->get()->all();
    }

    /**
     * Situación del cobro por pedido para Cartera / Clientes morosos (doc 21 §8). Distingue deuda real de dinero cobrado por 99.
     *
     * @param  list<int>  $orderIds
     * @return array<int, array{codigo:string, etiqueta:string, tono:string}>
     */
    public function situaciones(array $orderIds): array
    {
        if ($orderIds === []) {
            return [];
        }

        $out = [];
        $cuenta = $this->retiros->cuenta();
        $filas = DB::table('bylopez_lg_99_cartera')->whereIn('order_id', $orderIds)->get(['order_id', 'guia_id', 'clasificacion', 'propuesta_estado', 'pago_id']);

        foreach ($filas as $c) {
            $s = match (true) {
                $c->propuesta_estado === 'aprobada' => DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $cuenta->id)->where('guia_id', $c->guia_id)
                    ->where('concepto', 'recaudo')->where('estado', 'abierto')->exists()
                    ? ['en_custodia_99', 'Recaudado por 99 Envíos · pendiente de recepción', 'azul']
                    : ['cobrado_99', 'Cobro de 99 Envíos registrado', 'verde'],
                $c->propuesta_estado === 'pendiente' && $c->clasificacion === 'conciliable' => ['acreditado_por_conciliar', 'Acreditado por 99 Envíos · por conciliar', 'amarillo'],
                in_array($c->clasificacion, ['conciliable_con_diferencia', 'cobro_insuficiente', 'acreditacion_ambigua', 'guia_ambigua', 'origen_distinto'], true) => ['diferencia_investigacion', 'Diferencia en investigación (99 Envíos)', 'rojo'],
                $c->clasificacion === 'sin_entrega' => ['acreditado_sin_entrega', '99 reporta cobrado · falta registrar la entrega', 'amarillo'],
                $c->clasificacion === 'devolucion_reportada' => ['devolucion_pendiente', 'Devolución reportada por 99 · pendiente de recepción', 'gris'],
                default => null,
            };

            if ($s !== null && (! isset($out[(int) $c->order_id]) || $s[0] === 'diferencia_investigacion')) {
                $out[(int) $c->order_id] = ['codigo' => $s[0], 'etiqueta' => $s[1], 'tono' => $s[2]];
            }
        }

        // Guías de 99 sin noticia en la cartera: pendiente de entrega o entregado por verificar.
        $resto = array_diff($orderIds, array_keys($out));

        if ($resto !== []) {
            foreach (DB::table('bylopez_lg_guias as g')->whereIn('g.order_id', $resto)->where('g.origen_guia', Formato99::PROVEEDOR)->where('g.recaudo_esperado', '>', 0)
                ->get(['g.order_id', 'g.shipment_id']) as $g) {
                $entregado = DB::table('bylopez_lg_entregas')->where('shipment_id', $g->shipment_id)->where('estado', 'confirmado')->exists();
                $out[(int) $g->order_id] = $entregado
                    ? ['codigo' => 'entregado_por_verificar', 'etiqueta' => 'Entregado · recaudo de 99 por verificar', 'tono' => 'amarillo']
                    : ['codigo' => 'pendiente_entrega', 'etiqueta' => 'Pendiente de entrega (99 Envíos)', 'tono' => 'gris'];
            }
        }

        return $out;
    }
}
