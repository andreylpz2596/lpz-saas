<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Contracts\PagosPendientesDeConfirmar;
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

    /**
     * Las 9 preguntas del administrador (doc 21 §10). Cada indicador es UNA etapa del dinero y abre su detalle (`enlace`): no se suman
     * entre sí (el mismo peso puede estar «acreditado en 99», luego «en custodia» y luego «recibido en banco»).
     *
     * @return array<string, array{n:int, valor:?string, ayuda:string, enlace:?array<string,string>}>
     */
    public function indicadores(): array
    {
        $cuenta = $this->retiros->cuenta();
        $dec = fn ($v) => Formato99::decimal((int) Formato99::centavos($v ?? 0));
        $ayuda = fn (string $k, array $p = []) => (string) trans('logistica::conciliacion99.kpi_ayuda.'.$k, $p);

        // 1. Lo que deben los clientes con envío nacional por 99 (saldo real de Cartera de sus pedidos).
        $deudaNacional = $this->deudaNacional();
        // 2. Entregado o reportado pagado y todavía sin acreditación comprobada en 99.
        $sinAcreditar = DB::table('bylopez_lg_guias as g')->where('g.origen_guia', Formato99::PROVEEDOR)->where('g.recaudo_esperado', '>', 0)
            ->whereExists(fn ($q) => $q->from('bylopez_lg_entregas as e')->whereColumn('e.shipment_id', 'g.shipment_id')->where('e.estado', 'confirmado'))
            ->whereNotExists(fn ($q) => $q->from('bylopez_lg_99_cartera as c')->whereColumn('c.guia_id', 'g.id')->where('c.estado_pago_norm', 'pagado')->whereNotNull('c.movimiento_id'))
            ->whereNotExists(fn ($q) => $q->from('bylopez_va_pagos as p')->whereColumn('p.guia_id', 'g.id')->whereIn('p.estado', ['sin_revisar', 'confirmado']))
            ->selectRaw('COUNT(*) n, SUM(g.recaudo_esperado) s')->first();
        // 3. En custodia de 99: saldo VIVO de la cuenta del intermediario (recaudos, diferencias justificadas, restos y reversos).
        $custodia = DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $cuenta->id)->where('estado', 'abierto')->selectRaw('COUNT(*) n, SUM(importe) s')->first();
        // 4. Disponible según la plataforma (último corte con disponible informado) y saldo del extracto.
        $extracto = $this->saldoExtracto();
        $ultimoCorte = DB::table('bylopez_lg_99_cortes')->whereNotNull('disponible_reportado')->orderByDesc('hasta')->first(['consecutivo', 'disponible_reportado', 'hasta']);
        // 5. En proceso de retiro.
        $retirosProceso = DB::table('bylopez_lg_99_retiros')->where('estado_norm', 'pendiente')->selectRaw('COUNT(*) n, SUM(solicitado) s')->first();
        // 6. Recibido en banco (recepciones con comprobante) y 7. pendiente de distribuir.
        $recibido = DB::table('bylopez_lg_99_retiros')->whereIn('estado_conciliacion', ['recibido', 'recibido_con_diferencia'])->selectRaw('COUNT(*) n, SUM(recibido_banco) s, SUM(distribuido) d')->first();
        $sinDistribuir = DB::table('bylopez_lg_99_retiros')->whereIn('estado_conciliacion', ['recibido', 'recibido_con_diferencia'])->whereRaw('recibido_banco > distribuido')->selectRaw('COUNT(*) n, SUM(recibido_banco - distribuido) s')->first();
        // 8. Dinero con diferencias: abiertas sin aprobar + diferencias de cobros aprobados aún sin justificar.
        $difAbiertas = DB::table('bylopez_lg_99_cartera')->whereIn('clasificacion', self::DIFERENCIAS)->where('propuesta_estado', '<>', 'aprobada')->selectRaw('COUNT(*) n, SUM(ABS(COALESCE(diferencia,0))) s')->first();
        $difAprobadas = $this->diferenciasSinJustificar();
        // 9. Pedidos que requieren intervención: propuestas por revisar + incidencias con pedido.
        $propuestas = DB::table('bylopez_lg_99_cartera')->where('propuesta_estado', 'pendiente')->selectRaw('COUNT(*) n, SUM(propuesta_importe) s')->first();
        $incidencias = DB::table('bylopez_lg_99_cartera')->whereNotNull('order_id')->where('propuesta_estado', '<>', 'aprobada')
            ->whereIn('clasificacion', ['sin_entrega', 'sin_acreditacion', 'acreditacion_ambigua', 'origen_distinto', 'cobro_insuficiente', 'guia_ambigua', 'devolucion_reportada'])->count();
        $sinPedido = DB::table('bylopez_lg_99_cartera')->where('clasificacion', 'sin_pedido')->where('estado_pago_norm', 'pagado')->selectRaw('COUNT(*) n, SUM(COALESCE(acreditado, consignado)) s')->first();

        return [
            'deuda_nacional' => ['n' => $deudaNacional['n'], 'valor' => Formato99::decimal($deudaNacional['s']), 'ayuda' => $ayuda('deuda_nacional'), 'enlace' => ['tab' => 'guias', 'estado' => 'con_saldo']],
            'por_acreditar' => ['n' => (int) $sinAcreditar->n, 'valor' => $dec($sinAcreditar->s), 'ayuda' => $ayuda('por_acreditar'), 'enlace' => ['tab' => 'diferencias', 'incidencia' => 'por_acreditar']],
            'en_custodia' => ['n' => (int) $custodia->n, 'valor' => $dec($custodia->s), 'sin_acreditar' => Formato99::decimal($difAprobadas['faltante']),
                'ayuda' => $ayuda('en_custodia').($difAprobadas['faltante'] > 0 ? ' '.$ayuda('en_custodia_faltante', ['valor' => Moneda::formatear(Formato99::decimal($difAprobadas['faltante']))]) : ''), 'enlace' => ['tab' => 'retiros', 'vista' => 'custodia']],
            'disponible' => ['n' => 0, 'valor' => $ultimoCorte?->disponible_reportado, 'ayuda' => $ayuda('disponible', ['corte' => $ultimoCorte?->consecutivo ?? '—', 'extracto' => Moneda::formatear(Formato99::decimal($extracto))]), 'enlace' => ['tab' => 'cortes']],
            'retiros_en_proceso' => ['n' => (int) $retirosProceso->n, 'valor' => $dec($retirosProceso->s), 'ayuda' => $ayuda('retiros_en_proceso'), 'enlace' => ['tab' => 'retiros', 'estado' => 'pendiente']],
            'recibido_banco' => ['n' => (int) $recibido->n, 'valor' => $dec($recibido->s), 'ayuda' => $ayuda('recibido_banco'), 'enlace' => ['tab' => 'retiros', 'estado' => 'recibido']],
            'sin_distribuir' => ['n' => (int) $sinDistribuir->n, 'valor' => $dec($sinDistribuir->s), 'ayuda' => $ayuda('sin_distribuir'), 'enlace' => ['tab' => 'retiros', 'estado' => 'sin_distribuir']],
            'diferencias' => ['n' => (int) $difAbiertas->n + $difAprobadas['n'], 'valor' => Formato99::decimal((int) Formato99::centavos($difAbiertas->s ?? 0) + $difAprobadas['s']), 'ayuda' => $ayuda('diferencias'), 'enlace' => ['tab' => 'diferencias']],
            'intervencion' => ['n' => (int) $propuestas->n + $incidencias, 'valor' => $dec($propuestas->s), 'ayuda' => $ayuda('intervencion', ['propuestas' => (int) $propuestas->n, 'incidencias' => $incidencias]), 'enlace' => ['tab' => 'guias', 'estado' => 'intervencion']],
            'sin_pedido' => ['n' => (int) $sinPedido->n, 'valor' => $dec($sinPedido->s), 'ayuda' => $ayuda('sin_pedido'), 'enlace' => ['tab' => 'guias', 'estado' => 'sin_pedido']],
        ];
    }

    public const DIFERENCIAS = ['conciliable_con_diferencia', 'cobro_insuficiente', 'acreditacion_ambigua', 'guia_ambigua', 'origen_distinto'];

    /** Σ saldo real (Cartera) de los pedidos con guía de 99 y saldo > 0. @return array{n:int, s:int} centavos */
    public function deudaNacional(): array
    {
        $ids = DB::table('bylopez_lg_guias')->where('origen_guia', Formato99::PROVEEDOR)->whereNotNull('order_id')->distinct()->pluck('order_id')->map(fn ($i) => (int) $i)->all();
        $n = 0;
        $s = 0;

        foreach (array_chunk($ids, 300) as $lote) {
            foreach ($lote as $id) {
                $saldo = (int) Formato99::centavos(app(PagosPendientesDeConfirmar::class)->estado($id)['saldo'] ?? 0);

                if ($saldo > 0) {
                    $n++;
                    $s += $saldo;
                }
            }
        }

        return ['n' => $n, 's' => $s];
    }

    /** Cobros aprobados cuya diferencia (acreditado − aplicado) sigue sin justificar. @return array{n:int, s:int, faltante:int, ids:list<int>} */
    public function diferenciasSinJustificar(): array
    {
        $dif = app(Diferencias99Service::class);
        // 'faltante': la parte NEGATIVA (99 acreditó menos de lo aplicado al cliente). Está dentro de la custodia contable, pero 99 no la
        // acreditó: no es dinero confirmado en 99 hasta justificarla (costo/flete) o reclamarla.
        $out = ['n' => 0, 's' => 0, 'faltante' => 0, 'ids' => []];

        foreach (DB::table('bylopez_lg_99_cartera')->where('propuesta_estado', 'aprobada')->whereNotNull('diferencia')->where('diferencia', '<>', 0)->get() as $c) {
            $p = $dif->pendiente($c);

            if ($p !== 0) {
                $out['n']++;
                $out['s'] += abs($p);
                $out['faltante'] += $p < 0 ? -$p : 0;
                $out['ids'][] = (int) $c->id;
            }
        }

        return $out;
    }

    /**
     * Desglose económico de UNA guía (doc 21 §10, A–I) y su trazabilidad pedido → movimiento 99 → cobro → custodia → retiro → banco →
     * distribución → corte. Solo lee.
     *
     * @return array<string, mixed>
     */
    public function desglose(object $c): array
    {
        $cent = fn ($v) => $v === null ? null : (int) Formato99::centavos($v);
        $orden = $c->order_id ? DB::table('orders')->where('id', $c->order_id)->first(['id', 'increment_id', 'base_grand_total']) : null;
        $saldo = $c->order_id ? app(PagosPendientesDeConfirmar::class)->estado((int) $c->order_id)['saldo'] : null;
        $vc = $cent($c->valor_comercial);
        $acreditado = $cent($c->acreditado);
        $aplicado = $cent($c->propuesta_importe);
        $esperado = $cent($c->recaudo_esperado);
        $justificaciones = DB::table('bylopez_lg_99_diferencias as d')->leftJoin('admins as a', 'a.id', '=', 'd.actor_admin_id')->where('d.cartera_id', $c->id)->orderBy('d.id')->get(['d.*', 'a.name as admin'])->all();
        $justificado = array_sum(array_map(fn ($d) => $d->estado === 'activa' ? (int) Formato99::centavos($d->importe) : 0, $justificaciones));

        // Custodia y banco: movimientos de la guía en la cuenta del intermediario y su conciliación (vivas y reversadas).
        $cuenta = $this->retiros->cuenta();
        $movs = $c->guia_id ? DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $cuenta->id)->where('guia_id', $c->guia_id)->orderBy('id')->get() : collect();
        $conc = $movs->isEmpty() ? collect() : DB::table('bylopez_lg_conciliaciones_movimiento as cm')->join('bylopez_lg_liquidaciones_transportadora as l', 'l.id', '=', 'cm.liquidacion_id')
            ->leftJoin('bylopez_lg_99_retiro_liquidaciones as rl', 'rl.liquidacion_id', '=', 'l.id')
            ->whereIn('cm.movimiento_id', $movs->pluck('id')->all())->orderBy('cm.id')
            ->get(['cm.*', 'l.consecutivo', 'rl.retiro_id', 'rl.reversada_en']);
        $recaudo = $movs->firstWhere('concepto', 'recaudo');
        $efectivo = (int) round($conc->where('movimiento_id', $recaudo?->id)->sum('efectivo') * 100);
        $compensado = (int) round($conc->where('movimiento_id', $recaudo?->id)->sum('compensado') * 100);
        $cobrado = $recaudo ? $cent($recaudo->importe) : 0;
        $retirosIds = $conc->pluck('retiro_id')->filter()->unique()->values()->all();
        $retiros = $retirosIds === [] ? [] : DB::table('bylopez_lg_99_retiros')->whereIn('id', $retirosIds)->get(['id', 'id_externo', 'neto', 'recibido_banco', 'fecha_recepcion', 'comprobante_ruta'])->all();
        $mov99 = $c->movimiento_id ? DB::table('bylopez_lg_99_movimientos')->where('id', $c->movimiento_id)->first(['id', 'fecha', 'importe', 'primera_carga_id']) : null;
        $cortes = $mov99 ? DB::table('bylopez_lg_99_cortes')->where('desde', '<=', $mov99->fecha)->where('hasta', '>=', $mov99->fecha)->orderBy('id')->get(['id', 'consecutivo', 'estado'])->all() : [];

        return [
            'a_valor_pedido' => $orden ? (int) round((float) $orden->base_grand_total * 100) : null,
            'b_saldo_cliente' => $saldo === null ? null : (int) Formato99::centavos($saldo),
            'c_recaudado_cliente' => $vc,
            'd_flete_cliente' => $vc !== null && $esperado !== null && $vc > $esperado ? $vc - $esperado : null,
            'e_descuentos_99' => $vc !== null && $acreditado !== null ? $vc - $acreditado : null,
            'e_servicio_reportado' => $cent($c->flete),
            'f_neto_acreditado' => $acreditado,
            'aplicado' => $aplicado,
            'g_diferencia' => $acreditado !== null && $aplicado !== null ? $acreditado - $aplicado : null,
            'g_justificada' => $justificado,
            'h_recibido_banco' => $efectivo,
            'i_distribuido' => $efectivo + $compensado,
            'compensado' => $compensado,
            'en_custodia' => $recaudo ? max(0, $cobrado - $efectivo - $compensado) : 0,
            'cobrado' => $cobrado,
            'justificaciones' => $justificaciones,
            'movimientos' => $movs->all(),
            'conciliaciones' => $conc->all(),
            'retiros' => $retiros,
            'mov99' => $mov99,
            'cortes' => $cortes,
            'pedido' => $orden?->increment_id,
        ];
    }

    /** ¿El recaudo C6 de la guía sigue sin conciliar del todo (cobrado − efectivo − compensado > 0)? Cubre reversos de distribución. */
    public function enCustodia(int $cuentaId, int $guiaId): bool
    {
        $movs = DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $cuentaId)->where('guia_id', $guiaId)->where('concepto', 'recaudo')->pluck('importe', 'id');

        if ($movs->isEmpty()) {
            return false;
        }

        $conciliado = (float) DB::table('bylopez_lg_conciliaciones_movimiento')->whereIn('movimiento_id', $movs->keys()->all())->sum(DB::raw('efectivo + compensado'));

        return round((float) $movs->sum() - $conciliado, 2) > 0.004;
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
            'diferencias' => $q->whereIn('c.clasificacion', self::DIFERENCIAS)->where('c.propuesta_estado', '<>', 'aprobada'),
            'acreditado' => $q->where('c.estado_pago_norm', 'pagado')->whereNotNull('c.movimiento_id')->whereNotNull('c.order_id'),
            'con_pedido' => $q->whereNotNull('c.order_id'),
            'intervencion' => $q->whereNotNull('c.order_id')->where('c.propuesta_estado', '<>', 'aprobada')->where(fn ($s) => $s->where('c.propuesta_estado', 'pendiente')
                ->orWhereIn('c.clasificacion', ['sin_entrega', 'sin_acreditacion', 'acreditacion_ambigua', 'origen_distinto', 'cobro_insuficiente', 'guia_ambigua', 'devolucion_reportada'])),
            'por_justificar' => $q->whereIn('c.id', $this->diferenciasSinJustificar()['ids'] ?: [0]),
            'con_saldo' => $q->whereIn('c.order_id', $this->pedidosConSaldo() ?: [0]),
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

    /** Guías de 99 entregadas con recaudo que aún no tienen acreditación comprobada ni cobro registrado (detalle del indicador 2). */
    public function porAcreditar(): array
    {
        return DB::table('bylopez_lg_guias as g')->join('orders as o', 'o.id', '=', 'g.order_id')->where('g.origen_guia', Formato99::PROVEEDOR)->where('g.recaudo_esperado', '>', 0)
            ->whereExists(fn ($q) => $q->from('bylopez_lg_entregas as e')->whereColumn('e.shipment_id', 'g.shipment_id')->where('e.estado', 'confirmado'))
            ->whereNotExists(fn ($q) => $q->from('bylopez_lg_99_cartera as c')->whereColumn('c.guia_id', 'g.id')->where('c.estado_pago_norm', 'pagado')->whereNotNull('c.movimiento_id'))
            ->whereNotExists(fn ($q) => $q->from('bylopez_va_pagos as p')->whereColumn('p.guia_id', 'g.id')->whereIn('p.estado', ['sin_revisar', 'confirmado']))
            ->orderBy('g.id')->limit(300)
            ->get(['g.id', 'g.order_id', 'o.increment_id', 'g.numero_guia', 'g.recaudo_esperado',
                DB::raw('(SELECT MAX(e.created_at) FROM bylopez_lg_entregas e WHERE e.shipment_id = g.shipment_id AND e.estado = \'confirmado\') AS entregado_en')])->all();
    }

    /** @return list<int> pedidos con guía de 99 y saldo real > 0 */
    public function pedidosConSaldo(): array
    {
        $ids = DB::table('bylopez_lg_guias')->where('origen_guia', Formato99::PROVEEDOR)->whereNotNull('order_id')->distinct()->pluck('order_id')->map(fn ($i) => (int) $i)->all();
        $pagos = app(PagosPendientesDeConfirmar::class);

        return array_values(array_filter($ids, fn ($id) => (int) Formato99::centavos($pagos->estado($id)['saldo'] ?? 0) > 0));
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

    public function retiros(array $f = []): array
    {
        $q = DB::table('bylopez_lg_99_retiros');

        match ($f['estado'] ?? null) {
            'pendiente' => $q->where('estado_norm', 'pendiente'),
            'recibido' => $q->whereIn('estado_conciliacion', ['recibido', 'recibido_con_diferencia']),
            'sin_distribuir' => $q->whereIn('estado_conciliacion', ['recibido', 'recibido_con_diferencia'])->whereRaw('recibido_banco > distribuido'),
            'sin_recepcion' => $q->whereIn('estado_norm', ['pagado', 'parcial'])->where('estado_conciliacion', 'sin_recepcion'),
            'rechazado' => $q->whereIn('estado_norm', ['rechazado', 'reintegrado']),
            default => null,
        };

        return $q->orderByDesc('fecha_solicitud')->orderByDesc('id')->get()->all();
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
                $c->propuesta_estado === 'aprobada' => $this->enCustodia((int) $cuenta->id, (int) $c->guia_id)
                    ? ['en_custodia_99', 'Recaudado por 99 Envíos · pendiente de recepción', 'azul']
                    : ['cobrado_99', 'Cobro de 99 Envíos registrado y recibido', 'verde'],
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
