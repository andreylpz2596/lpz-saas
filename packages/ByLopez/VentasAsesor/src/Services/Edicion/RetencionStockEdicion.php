<?php

namespace ByLopez\VentasAsesor\Services\Edicion;

use ByLopez\VentasAsesor\Models\PedidoEdicion;
use ByLopez\VentasAsesor\Models\PedidoEdicionLinea;
use Illuminate\Support\Facades\DB;
use Webkul\Product\Jobs\UpdateCreateInventoryIndex;

/**
 * Retencion del stock de un pedido que se esta EDITANDO (doc 36 §12).
 *
 * Al empezar a editar se LIBERA la reserva del pedido original (`product_ordered_inventories`, un total por producto y canal) para
 * que el borrador corregido pueda volver a pedir esas mismas unidades (con stock justo el carrito de Bagisto, que mira el indice de
 * inventario, las rechazaria por culpa del propio pedido). Las unidades liberadas quedan ANOTADAS (`bylopez_va_pedido_edicion_lineas`)
 * y mientras la edicion siga activa el cerco de inventario las descuenta de lo vendible para cualquier otra venta: nadie mas las
 * puede tomar. Cancelar o vencer la edicion las RESTAURA exactas; guardarla las deja como estaban (el nuevo pedido reserva lo suyo
 * y el original se retira SIN liberar dos veces).
 *
 * Misma aritmetica que `CancelarPendienteService::cancelarLinea` (Logistica): el simple reserva su cantidad; el compuesto, la de cada
 * hija con cantidad (la hija anterior a F5, con 0, no reservo nada). NO toca `product_inventories` (el stock fisico no cambia).
 * Despues de liberar o restaurar se avisa al indice de inventario de Bagisto con el mismo Job que usa al crear/cancelar un pedido.
 */
class RetencionStockEdicion
{
    /**
     * Libera la reserva del pedido y anota lo liberado. Llamar DENTRO de la transaccion que bloquea el pedido.
     *
     * @return list<int> ids de producto cuya reserva cambio (para reindexar DESPUES del commit)
     */
    public function retener(PedidoEdicion $edicion, int $orderId, int $channelId): array
    {
        $lineas = DB::table('order_items')->where('order_id', $orderId)->whereNull('parent_id')->orderBy('id')->lockForUpdate()
            ->get(['id', 'product_id', 'qty_ordered']);
        $cambiados = [];

        foreach ($lineas as $linea) {
            $hijas = DB::table('order_items')->where('parent_id', $linea->id)->lockForUpdate()->get(['id', 'product_id', 'qty_ordered']);
            $reservas = [];

            if ($hijas->isEmpty()) {
                $reservas[] = [(int) $linea->product_id, (int) $linea->qty_ordered];
            }

            foreach ($hijas as $hija) {
                if ((int) $hija->qty_ordered > 0) {
                    $reservas[] = [(int) $hija->product_id, (int) round((int) $linea->qty_ordered * (int) $hija->qty_ordered / max(1, (int) $linea->qty_ordered))];
                }
            }

            foreach ($reservas as [$productoId, $unidades]) {
                if ($unidades <= 0 || $productoId <= 0) {
                    continue;
                }

                $fila = DB::table('product_ordered_inventories')->where('product_id', $productoId)->where('channel_id', $channelId)->lockForUpdate()->first();

                if ($fila === null || (int) $fila->qty <= 0) {
                    continue;
                }

                $liberadas = min($unidades, (int) $fila->qty);
                DB::table('product_ordered_inventories')->where('id', $fila->id)->update(['qty' => (int) $fila->qty - $liberadas]);

                PedidoEdicionLinea::query()->create([
                    'edicion_id' => $edicion->id, 'order_item_id' => (int) $linea->id, 'product_id' => $productoId,
                    'channel_id' => $channelId, 'cantidad' => $liberadas,
                ]);
                $cambiados[] = $productoId;
            }
        }

        return array_values(array_unique($cambiados));
    }

    /**
     * Devuelve exactamente lo que se libero. Llamar DENTRO de una transaccion.
     *
     * @return list<int> ids de producto cuya reserva cambio
     */
    public function restaurar(PedidoEdicion $edicion): array
    {
        $cambiados = [];

        foreach (PedidoEdicionLinea::query()->where('edicion_id', $edicion->id)->orderBy('id')->get() as $l) {
            $fila = DB::table('product_ordered_inventories')->where('product_id', $l->product_id)->where('channel_id', $l->channel_id)->lockForUpdate()->first();

            if ($fila === null) {
                DB::table('product_ordered_inventories')->insert(['qty' => $l->cantidad, 'product_id' => $l->product_id, 'channel_id' => $l->channel_id]);
            } else {
                DB::table('product_ordered_inventories')->where('id', $fila->id)->update(['qty' => (int) $fila->qty + (int) $l->cantidad]);
            }

            $cambiados[] = (int) $l->product_id;
        }

        return array_values(array_unique($cambiados));
    }

    /** Avisa al indice de inventario de Bagisto (el que mira su carrito). Llamar DESPUES del commit; en linea con la cola `sync`. */
    public function reindexar(array $productIds): void
    {
        if ($productIds !== []) {
            UpdateCreateInventoryIndex::dispatch(array_values(array_unique($productIds)));
        }
    }

    /**
     * Unidades retenidas por ediciones ACTIVAS, por producto, en el canal. `$excepto` = la edicion cuyo pedido corregido se esta
     * confirmando (sus unidades ya estan libres para ella). Lo lee el cerco de inventario (solo lectura).
     *
     * @param  list<int>  $productIds
     * @return array<int, int>
     */
    public function retenidoPorOtras(array $productIds, int $channelId, ?int $excepto = null): array
    {
        if ($productIds === []) {
            return [];
        }

        $consulta = DB::table('bylopez_va_pedido_edicion_lineas as l')
            ->join('bylopez_va_pedido_ediciones as e', 'e.id', '=', 'l.edicion_id')
            ->where('e.estado', PedidoEdicion::EN_EDICION)
            ->where('l.channel_id', $channelId)
            ->whereIn('l.product_id', $productIds);

        if ($excepto !== null) {
            $consulta->where('e.id', '!=', $excepto);
        }

        return $consulta->groupBy('l.product_id')->selectRaw('l.product_id, SUM(l.cantidad) AS qty')->pluck('qty', 'product_id')
            ->map(fn ($q) => (int) $q)->all();
    }
}
