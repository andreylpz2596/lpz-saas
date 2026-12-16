<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Contracts\PagosPendientesDeConfirmar;
use ByLopez\Logistica\Services\Entregas\ConsultaEntregaService;
use ByLopez\Logistica\Support\Moneda;
use Illuminate\Support\Facades\DB;

/**
 * Vínculo y clasificación de una guía de la Cartera de 99 Envíos con ByLopez, y su PROPUESTA de recaudo (doc 21 §2, D1/D2).
 * Solo escribe la propia fila de `bylopez_lg_99_cartera`: nunca crea pagos, ajustes ni movimientos (eso lo hace un administrador al aprobar).
 *
 * Cobro completo comprobado ⇔ estado «pagado» + acreditación única en el extracto + vínculo inequívoco (guía completa, origen 99 Envíos)
 * + entrega registrada + valor comercial ≥ importe propuesto. Importe propuesto = min(recaudo esperado de la guía, saldo actual del
 * pedido): respeta abonos previos, otras guías y pagos ya registrados (saldo 0 ⇒ ya cobrado, sin propuesta).
 */
class Clasificador99
{
    public const CLASIFICACIONES = [
        'conciliable', 'conciliable_con_diferencia', 'cobro_insuficiente', 'ya_cobrado', 'sin_entrega', 'sin_acreditacion', 'acreditacion_ambigua',
        'sin_pedido', 'guia_ambigua', 'origen_distinto', 'fuera_de_cartera', 'devolucion_reportada', 'no_pagado', 'aprobada',
    ];

    public function __construct(
        protected PagosPendientesDeConfirmar $pagos,
        protected ConsultaEntregaService $entregas,
        protected Tolerancias99Service $tolerancias,
    ) {}

    public function clasificar(int $carteraId): ?string
    {
        return DB::transaction(function () use ($carteraId) {
            $c = DB::table('bylopez_lg_99_cartera')->where('id', $carteraId)->lockForUpdate()->first();

            if ($c === null) {
                return null;
            }

            // Una propuesta ya aprobada (con pago) no se reclasifica: es un hecho registrado; cualquier corrección va por reverso.
            if ($c->propuesta_estado === 'aprobada') {
                return 'aprobada';
            }

            $r = $this->evaluar($c);
            $pendiente = self::aprobable($r);
            $estado = $c->propuesta_estado === 'descartada' ? 'descartada' : ($pendiente ? 'pendiente' : 'sin_propuesta');

            DB::table('bylopez_lg_99_cartera')->where('id', $c->id)->update($r + [
                'propuesta_estado' => $estado,
                'updated_at' => now(),
            ]);

            return $r['clasificacion'];
        });
    }

    /** Reclasifica todo lo que no está aprobado (tras cargar extracto/cartera, cambiar tolerancias o registrar entregas). */
    public function reclasificarTodo(): int
    {
        $n = 0;

        DB::table('bylopez_lg_99_cartera')->where('propuesta_estado', '<>', 'aprobada')->orderBy('id')->select('id')->chunkById(300, function ($lote) use (&$n) {
            foreach ($lote as $f) {
                $this->clasificar((int) $f->id);
                $n++;
            }
        });

        return $n;
    }

    /** @return array<string, mixed> columnas de vínculo, importes, clasificación y propuesta */
    public function evaluar(object $c): array
    {
        $r = ['guia_id' => null, 'order_id' => null, 'shipment_id' => null, 'customer_id' => null, 'transportadora_codigo' => null, 'movimiento_id' => null,
            'acreditado' => null, 'recaudo_esperado' => null, 'exigible' => null, 'flete_cobrado_cliente' => null, 'diferencia' => null,
            'propuesta_importe' => null, 'requiere_revision_individual' => false, 'motivo' => null, 'clasificacion' => 'sin_clasificar'];

        // ---- Acreditación en el extracto (fuente del importe con centavos) ----
        $movs = DB::table('bylopez_lg_99_movimientos')->where('proveedor', $c->proveedor)->where('sucursal', $c->sucursal)
            ->where('numero_guia', $c->numero_guia)->where('concepto_norm', 'preenvio_pagado')->where('tipo', 'entrada')->get(['id', 'importe']);

        if ($movs->count() === 1) {
            $r['movimiento_id'] = (int) $movs[0]->id;
            $r['acreditado'] = $movs[0]->importe;
        }

        // ---- Vínculo con ByLopez: guía completa, exacta; nunca por teléfono, nombre, dirección o valor ----
        // Vínculo MANUAL (doc 21 §10): un administrador ligó la guía de 99 a una guía de ByLopez con evidencia y motivo (historial en
        // bylopez_lg_99_vinculos). Nunca se crea automáticamente por teléfono, nombre o valor.
        $guias = ($c->vinculo_manual_guia_id ?? null)
            ? DB::table('bylopez_lg_guias')->where('id', $c->vinculo_manual_guia_id)->get(['id', 'order_id', 'shipment_id', 'transportadora_codigo', 'origen_guia', 'recaudo_esperado'])
            : DB::table('bylopez_lg_guias')->where('numero_guia', $c->numero_guia)->get(['id', 'order_id', 'shipment_id', 'transportadora_codigo', 'origen_guia', 'recaudo_esperado']);

        if ($guias->isEmpty()) {
            return $this->fin($r, 'sin_pedido', 'La guía no existe en ByLopez (envío anterior a la operación o de otro remitente). No se vincula por nombre ni teléfono.');
        }

        if ($guias->count() > 1) {
            return $this->fin($r, 'guia_ambigua', 'El mismo número de guía está en '.$guias->count().' envíos de ByLopez. Requiere revisión manual.');
        }

        $g = $guias[0];
        $r['guia_id'] = (int) $g->id;
        $r['order_id'] = (int) $g->order_id;
        $r['shipment_id'] = (int) $g->shipment_id;
        $r['transportadora_codigo'] = $g->transportadora_codigo;
        $r['customer_id'] = DB::table('orders')->where('id', $g->order_id)->value('customer_id');
        $r['recaudo_esperado'] = $g->recaudo_esperado;

        $vc = Formato99::centavos($c->valor_comercial);
        $esperado = (int) Formato99::centavos($g->recaudo_esperado);
        $r['flete_cobrado_cliente'] = $vc !== null && $vc > $esperado ? Formato99::decimal($vc - $esperado) : null;

        if (($g->origen_guia ?? null) !== Formato99::PROVEEDOR) {
            return $this->fin($r, 'origen_distinto', 'La guía de ByLopez no figura como guía de 99 Envíos (origen «'.($g->origen_guia ?? '—').'»). Revise el despacho antes de conciliar.');
        }

        // ---- Estado del pago en 99 ----
        if ($c->estado_pago_norm === 'devolucion') {
            return $this->fin($r, 'devolucion_reportada', '99 Envíos reporta devolución: no hay cobro. La devolución se confirma en bodega por el flujo de retornos.');
        }

        if ($c->estado_pago_norm !== 'pagado') {
            return $this->fin($r, 'no_pagado', 'Estado de pago «'.($c->estado_pago ?? '—').'»: no es un cobro acreditado.');
        }

        if ($movs->count() > 1) {
            return $this->fin($r, 'acreditacion_ambigua', 'La guía tiene '.$movs->count().' acreditaciones en el extracto. Requiere revisión (posible duplicidad).');
        }

        if ($movs->isEmpty()) {
            return $this->fin($r, 'sin_acreditacion', 'Cartera dice «pagado» pero el extracto cargado no tiene su acreditación. Cargue un extracto que cubra la fecha.');
        }

        // ---- Entrega registrada en ByLopez ----
        $entregadas = array_sum(array_column($this->entregas->saldosDeEnvio((int) $g->shipment_id), 'entregadas'));

        if ($entregadas <= 0) {
            return $this->fin($r, 'sin_entrega', 'Acreditado en 99, pero ByLopez no tiene la entrega registrada. Cargue «Envíos completos» o registre la entrega antes de conciliar.');
        }

        // ---- Lo que el cliente aún debe y lo ya cobrado por la guía ----
        $estado = $this->pagos->estado((int) $g->order_id);

        if ($estado['saldo'] === null) {
            return $this->fin($r, 'fuera_de_cartera', 'El pedido no está en Cartera (anterior a la fecha de corte o sin cliente). No se propone cobro.');
        }

        $saldo = (int) Formato99::centavos($estado['saldo']);
        $cobradoGuia = (int) Formato99::centavos(DB::table('bylopez_va_pagos')->where('guia_id', $g->id)->whereIn('estado', ['sin_revisar', 'confirmado'])->sum('monto'));
        $exigible = max(0, min($esperado - $cobradoGuia, $saldo));
        $r['exigible'] = Formato99::decimal($exigible);
        // Lo aplicado al pedido nunca supera lo que 99 reporta haber cobrado al cliente (valor comercial): el saldo limita, no prueba.
        $propuesta = $vc === null ? $exigible : min($exigible, $vc);

        if ($exigible === 0) {
            return $this->fin($r, 'ya_cobrado', $saldo === 0
                ? 'El pedido ya no tiene saldo (pago registrado antes). No se propone otro cobro: evita duplicar.'
                : 'La guía ya tiene cobros registrados por su recaudo. No se propone otro.');
        }

        $r['propuesta_importe'] = Formato99::decimal($propuesta);

        // ---- Diferencia económica: acreditado frente a lo que se aplicará al pedido ----
        $acreditado = (int) Formato99::centavos($r['acreditado']);
        $dif = $acreditado - $propuesta;
        $r['diferencia'] = Formato99::decimal($dif);

        if ($vc === null || $vc < $exigible) {
            // Cobro PARCIAL: se puede aprobar (individualmente, con motivo) solo lo que 99 cobró; el resto sigue como deuda del cliente.
            $r['requiere_revision_individual'] = true;

            return $this->fin($r, 'cobro_insuficiente', $vc === null
                ? 'La cartera de 99 no informa el valor cobrado al cliente. No se comprueba el cobro.'
                : '99 cobró al cliente '.Moneda::formatear(Formato99::decimal($vc)).', menos de lo que debe por esta guía ('.Moneda::formatear(Formato99::decimal($exigible)).'). Solo se puede aprobar lo cobrado; el resto sigue en su cartera.');
        }

        if ($this->tolerancias->dentro(Formato99::PROVEEDOR, $dif, $propuesta)) {
            $r['requiere_revision_individual'] = ! $this->tolerancias->lotePermitido(Formato99::PROVEEDOR);

            return $this->fin($r, 'conciliable', $dif === 0 ? 'Cobro comprobado; la acreditación coincide al centavo.' : 'Cobro comprobado; diferencia dentro de la tolerancia configurada (no se ajusta nada).');
        }

        $r['requiere_revision_individual'] = true;

        return $this->fin($r, 'conciliable_con_diferencia', 'Cobro comprobado, pero 99 acreditó '.($dif < 0 ? 'menos' : 'más').' de lo que se aplica al pedido ('.Moneda::formatear(Formato99::decimal($dif), true).'). Revise flete cobrado, costo de 99 y seguro antes de aprobar.');
    }

    /** ¿La evaluación admite una propuesta de cobro? (cobro parcial solo si 99 informó cuánto cobró al cliente). */
    public static function aprobable(array $r): bool
    {
        return in_array($r['clasificacion'], ['conciliable', 'conciliable_con_diferencia'], true)
            || ($r['clasificacion'] === 'cobro_insuficiente' && $r['propuesta_importe'] !== null && (int) Formato99::centavos($r['propuesta_importe']) > 0
                && ! str_starts_with((string) $r['motivo'], 'La cartera de 99 no informa'));
    }

    protected function fin(array $r, string $clasificacion, string $motivo): array
    {
        $r['clasificacion'] = $clasificacion;
        $r['motivo'] = mb_substr($motivo, 0, 500);

        return $r;
    }
}
