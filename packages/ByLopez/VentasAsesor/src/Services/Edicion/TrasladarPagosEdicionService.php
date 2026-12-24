<?php

namespace ByLopez\VentasAsesor\Services\Edicion;

use ByLopez\VentasAsesor\Enums\EstadoPago;
use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Models\AplicacionPago;
use ByLopez\VentasAsesor\Models\PagoEvento;
use ByLopez\VentasAsesor\Models\PedidoEdicion;
use Illuminate\Support\Facades\DB;
use Webkul\Sales\Models\Invoice;
use Webkul\Sales\Models\OrderProxy;
use Webkul\Sales\Repositories\InvoiceRepository;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\OrderTransactionRepository;
use Webkul\User\Contracts\Admin;

/**
 * Pasa el dinero ya aplicado al pedido ORIGINAL al pedido CORREGIDO (doc 36 §5). Un pago es del cliente y se aplica a pedidos
 * (`bylopez_va_aplicaciones_pago`); trasladar es mover esa aplicacion, sin tocar el pago:
 *
 *  - La aplicacion al original se ANULA (logicamente, con quien y cuando: nunca se borra) y nace otra, por el mismo monto, al corregido.
 *  - Pago `sin_revisar`: solo cambia la aplicacion.
 *  - Pago `confirmado` (verificado): ademas el corregido recibe SU Transaction nativa (como hace la confirmacion), ligada a la
 *    aplicacion nueva, y su factura pasa a `paid` si queda cubierta. La Transaction que tenia el original queda en el pedido
 *    reemplazado como traza (no se borra ni se reasigna).
 *  - Cada pago trasladado deja un evento `trasladado` en su historial.
 *
 * Si el total BAJA y ya habia pagado mas, la aplicacion conserva el monto completo: el corregido queda pagado de mas y Cartera lo
 * marca para revision (saldo a favor identificado, sin devolver dinero: es una decision humana). Si SUBE, queda saldo por cobrar.
 * No se usa el credito de D10: la cancelacion de un pedido no es fuente de credito (V2) y el original ya no esta en Cartera.
 *
 * Idempotente: una aplicacion ya anulada no se vuelve a mover y la UNIQUE (pago, pedido) impide duplicar la nueva. Se llama
 * DENTRO de la transaccion que finaliza la edicion, con ambos pedidos bloqueados.
 */
class TrasladarPagosEdicionService
{
    private const TOLERANCIA = 0.0001;

    public function __construct(
        protected OrderTransactionRepository $transacciones,
        protected InvoiceRepository $facturas,
        protected OrderRepository $pedidos,
    ) {}

    /** @return array{trasladados: int, monto: float, verificado: float, sin_revisar: float} */
    public function trasladar(PedidoEdicion $edicion, Admin $actor): array
    {
        $origen = (int) $edicion->original_order_id;
        $destino = (int) $edicion->nuevo_order_id;
        $resumen = ['trasladados' => 0, 'monto' => 0.0, 'verificado' => 0.0, 'sin_revisar' => 0.0];

        $aplicaciones = AplicacionPago::query()->where('order_id', $origen)->whereNull('anulada_en')->orderBy('id')->lockForUpdate()->get();

        if ($aplicaciones->isEmpty()) {
            return $resumen;
        }

        $pagos = DB::table('bylopez_va_pagos')->whereIn('id', $aplicaciones->pluck('pago_id'))->lockForUpdate()->get(['id', 'estado', 'medio_cobro', 'referencia'])->keyBy('id');
        $facturas = DB::table('invoices')->where('order_id', $destino)->orderBy('id')->lockForUpdate()->get(['id', 'state', 'base_grand_total']);
        $pagado = DB::table('order_transactions')->whereIn('invoice_id', $facturas->pluck('id'))->groupBy('invoice_id')->selectRaw('invoice_id, SUM(amount) AS total')->pluck('total', 'invoice_id');
        $posicion = (int) DB::table('bylopez_va_aplicaciones_pago')->where('order_id', $destino)->max('posicion');

        foreach ($aplicaciones as $a) {
            $pago = $pagos[$a->pago_id] ?? null;
            $estado = $pago === null ? null : EstadoPago::tryFrom((string) $pago->estado);

            // Solo el dinero que cuenta (sin revisar o verificado). Un pago rechazado/reversado ya tiene sus aplicaciones anuladas.
            if ($estado === null || ! $estado->cuentaParaSaldo()) {
                continue;
            }

            $monto = (float) $a->monto;
            $a->forceFill(['anulada_en' => now(), 'anulada_por_admin_id' => (int) $actor->id])->save();

            $nueva = AplicacionPago::query()->create(['pago_id' => $a->pago_id, 'order_id' => $destino, 'monto' => $a->monto, 'posicion' => ++$posicion]);
            $transaccionId = null;

            if ($estado->esVerificado()) {
                $transaccionId = $this->transaccionNueva($nueva, $pago, $destino, $facturas, $pagado, $monto);
                $resumen['verificado'] = round($resumen['verificado'] + $monto, 2);
            } else {
                $resumen['sin_revisar'] = round($resumen['sin_revisar'] + $monto, 2);
            }

            PagoEvento::query()->create([
                'pago_id' => $a->pago_id, 'tipo' => TipoEventoPago::TRASLADADO->value, 'actor_admin_id' => (int) $actor->id, 'mecanismo' => 'ventas_asesor',
                'motivo' => null,
                'datos' => [
                    'edicion_id' => (int) $edicion->id, 'order_origen_id' => $origen, 'order_destino_id' => $destino, 'monto' => $monto,
                    'aplicacion_anulada_id' => (int) $a->id, 'aplicacion_nueva_id' => (int) $nueva->id, 'order_transaction_id' => $transaccionId,
                ],
            ]);

            $resumen['trasladados']++;
            $resumen['monto'] = round($resumen['monto'] + $monto, 2);
        }

        return $resumen;
    }

    /**
     * La Transaction nativa del dinero verificado, en la factura abierta del corregido (como ConfirmarPagoService). Si el corregido no
     * tiene una factura abierta con capacidad (p. ej. nace `paid` por la configuracion del metodo), la aplicacion queda sin Transaction
     * y el evento lo deja dicho: el dinero NO se pierde, solo no se refleja en la factura. Devuelve el id o null.
     */
    protected function transaccionNueva(AplicacionPago $nueva, object $pago, int $destino, $facturas, &$pagado, float $monto): ?int
    {
        $metodo = (string) DB::table('order_payment')->where('order_id', $destino)->value('method');

        if ($metodo === '' || ! array_key_exists($metodo, (array) config('payment_methods'))) {
            return null;
        }

        foreach ($facturas as $factura) {
            if ($factura->state === Invoice::STATUS_PAID) {
                continue;
            }

            $capacidad = (float) $factura->base_grand_total - (float) ($pagado[$factura->id] ?? 0);

            if ($capacidad <= self::TOLERANCIA) {
                continue;
            }

            $importe = round(min($monto, $capacidad), 4);

            $transaccion = $this->transacciones->create([
                'transaction_id' => 'BYL-PAGO-'.$pago->id.'-AP-'.$nueva->id,
                'status' => 'paid',
                'type' => $pago->medio_cobro,
                'payment_method' => $metodo,
                'invoice_id' => $factura->id,
                'order_id' => $destino,
                'amount' => $importe,
                'data' => json_encode(['origen' => 'bylopez_ventas_asesor', 'pago_id' => (int) $pago->id, 'aplicacion_id' => (int) $nueva->id, 'medio_cobro' => $pago->medio_cobro,
                    'referencia' => $pago->referencia, 'trasladado_por_edicion' => true]),
            ]);

            $nueva->forceFill(['order_transaction_id' => $transaccion->id, 'invoice_id' => $factura->id])->save();
            $pagado[$factura->id] = (float) ($pagado[$factura->id] ?? 0) + $importe;

            if ($pagado[$factura->id] >= (float) $factura->base_grand_total - self::TOLERANCIA) {
                $this->facturas->updateState(Invoice::query()->findOrFail($factura->id), Invoice::STATUS_PAID);
                $this->pedidos->updateOrderStatus(OrderProxy::modelClass()::query()->findOrFail($destino));
            }

            return (int) $transaccion->id;
        }

        return null;
    }
}
