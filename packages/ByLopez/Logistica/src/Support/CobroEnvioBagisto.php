<?php

namespace ByLopez\Logistica\Support;

use ByLopez\Logistica\Contracts\CobroEnvioPedido;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use Illuminate\Support\Facades\DB;

/**
 * Envío cobrado al cliente en el PEDIDO y su FACTURA de Bagisto (cada pedido de ByLopez tiene una, pendiente hasta que se paga).
 * Cambiarlo mueve solo los montos de envío y el total (`shipping_*`, `grand_total*`) y los textos del método; nunca las líneas,
 * el inventario, los impuestos ni las comisiones (que salen de las líneas).
 *
 * Guardas (se rechaza con motivo, no se ajusta a medias):
 *  - una sola factura y abierta (no `paid`): cambiar el total de una factura pagada la descuadraría;
 *  - sin reembolsos, sin impuesto ni descuento sobre el envío (ByLopez no los usa; si aparecen, no se adivina);
 *  - lo pagado en Transactions nativas no puede quedar por encima del total nuevo.
 * Todo con las filas bloqueadas, dentro de la transacción de quien llama.
 */
class CobroEnvioBagisto implements CobroEnvioPedido
{
    public const METODOS = ['domicilio_local', 'envio_nacional'];

    public function cobroActual(int $orderId): float
    {
        return round((float) DB::table('orders')->where('id', $orderId)->value('base_shipping_amount'), 2);
    }

    public function bloqueo(int $orderId, float $nuevo): ?array
    {
        $pedido = DB::table('orders')->where('id', $orderId)->lockForUpdate()->first();

        if ($pedido === null) {
            return [Invalida::PEDIDO_INEXISTENTE, []];
        }

        if ((float) $pedido->base_grand_total_refunded > 0 || (float) $pedido->base_shipping_tax_amount != 0.0 || (float) $pedido->base_shipping_discount_amount != 0.0) {
            return [Invalida::COBRO_ENVIO_NO_AJUSTABLE, ['causa' => 'pedido']];
        }

        $facturas = DB::table('invoices')->where('order_id', $orderId)->lockForUpdate()->get(['id', 'state', 'base_shipping_tax_amount']);

        if ($facturas->count() > 1 || $facturas->contains(fn ($f) => (float) $f->base_shipping_tax_amount != 0.0)) {
            return [Invalida::COBRO_ENVIO_NO_AJUSTABLE, ['causa' => 'factura']];
        }

        if ($facturas->contains(fn ($f) => $f->state === 'paid')) {
            return [Invalida::COBRO_ENVIO_PEDIDO_PAGADO, []];
        }

        $totalNuevo = $this->totalCon($pedido, $nuevo);
        $transacciones = round((float) DB::table('order_transactions')->where('order_id', $orderId)->sum('amount'), 2);

        if ($transacciones > $totalNuevo + 0.004) {
            return [Invalida::COBRO_ENVIO_SUPERA_PAGADO, ['pagado' => Moneda::formatear($transacciones), 'total' => Moneda::formatear($totalNuevo)]];
        }

        return null;
    }

    public function aplicar(int $orderId, float $nuevo, string $metodo): array
    {
        if (! in_array($metodo, self::METODOS, true)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, ['campo' => 'metodo']);
        }

        if ($b = $this->bloqueo($orderId, $nuevo)) {
            throw new Invalida($b[0], $b[1]);
        }

        $pedido = DB::table('orders')->where('id', $orderId)->first();
        $anterior = round((float) $pedido->base_grand_total, 2);
        $total = $this->totalCon($pedido, $nuevo);
        $titulo = $this->titulo($metodo);
        $factura = DB::table('invoices')->where('order_id', $orderId)->first(['id']);

        DB::table('orders')->where('id', $orderId)->update([
            'shipping_method' => $metodo,
            'shipping_title' => $titulo.' - '.$titulo,
            'shipping_description' => (string) (core()->getConfigData('sales.carriers.'.$metodo.'.description') ?? config('carriers.'.$metodo.'.description', '')),
            'shipping_amount' => $nuevo,
            'base_shipping_amount' => $nuevo,
            'shipping_amount_incl_tax' => $nuevo,
            'base_shipping_amount_incl_tax' => $nuevo,
            'grand_total' => $total,
            'base_grand_total' => $total,
            'updated_at' => now(),
        ] + ($factura !== null ? [
            // Lo facturado sigue a la factura (que se ajusta abajo): el pedido sigue «facturado completo».
            'shipping_invoiced' => $nuevo,
            'base_shipping_invoiced' => $nuevo,
            'grand_total_invoiced' => $total,
            'base_grand_total_invoiced' => $total,
        ] : []));

        if ($factura !== null) {
            DB::table('invoices')->where('id', $factura->id)->update([
                'shipping_amount' => $nuevo,
                'base_shipping_amount' => $nuevo,
                'shipping_amount_incl_tax' => $nuevo,
                'base_shipping_amount_incl_tax' => $nuevo,
                'grand_total' => $total,
                'base_grand_total' => $total,
                'updated_at' => now(),
            ]);
        }

        return ['total_anterior' => $anterior, 'total_nuevo' => $total];
    }

    /** Total con otro envío: lo que no es envío (líneas, descuentos, impuestos) no cambia. */
    private function totalCon(object $pedido, float $nuevo): float
    {
        return round((float) $pedido->base_grand_total - (float) $pedido->base_shipping_amount + $nuevo, 2);
    }

    private function titulo(string $metodo): string
    {
        return (string) (core()->getConfigData('sales.carriers.'.$metodo.'.title') ?: config('carriers.'.$metodo.'.title', $metodo));
    }
}
