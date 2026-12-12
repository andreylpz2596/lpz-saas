<?php

namespace ByLopez\Logistica\Contracts;

use Webkul\User\Contracts\Admin;

/**
 * Frontera de Logistica con el modulo de ventas para el CAMBIO de prenda (posventa). Logistica no calcula precios ni arma carritos:
 * pregunta el precio y el stock VENDIBLE de una variante para ESE cliente y crea el pedido por la MISMA cadena que Nueva venta
 * (borrador → solicitud → linea → entrega → pago → confirmacion), con el tipo de operacion `cambio` y venta de empresa.
 *
 * `crear()` NO puede ir dentro de una transaccion exterior: OrderRepository::create() de Bagisto hace su propio commit. Es idempotente
 * por `$clave` (una reintentada devuelve el mismo pedido), y por eso el flujo de posventa lo trata como un paso recuperable.
 */
interface PedidoDeCambio
{
    /**
     * Precio y stock vendible de una variante para el cliente (grupo comercial real, stock menos reservas).
     *
     * @return array{product_id: int, padre_id: int, sku: string, nombre: string, activa: bool, gestiona_stock: bool, stock_vendible: int, precio_unitario: ?float, opciones: array<string, string>, grupo_id: ?int}
     */
    public function variante(int $customerId, int $productId, int $cantidad = 1): array;

    /**
     * Crea el pedido de cambio. `$lineas`: product_id (variante) => unidades.
     *
     * @param  array<int, int>  $lineas
     * @return array{order_id: int, increment_id: string, total: float, existia: bool}
     */
    public function crear(Admin $actor, int $customerId, array $lineas, string $clave): array;
}
