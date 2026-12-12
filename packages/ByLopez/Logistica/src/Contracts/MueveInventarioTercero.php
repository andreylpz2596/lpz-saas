<?php

namespace ByLopez\Logistica\Contracts;

use Webkul\User\Contracts\Admin;

/**
 * Entradas y salidas de inventario por intercambio con un tercero, en el libro de inventario (stock fisico + indice vendible +
 * movimiento auditado). Idempotente por `$clave`. Una salida que dejaria el stock en negativo se rechaza.
 */
interface MueveInventarioTercero
{
    /** @return array{movimiento_id: int, anterior: int, nueva: int} */
    public function entrar(Admin $actor, int $productId, int $inventorySourceId, int $cantidad, string $motivo, int $intercambioId, string $clave): array;

    /** @return array{movimiento_id: int, anterior: int, nueva: int} */
    public function sacar(Admin $actor, int $productId, int $inventorySourceId, int $cantidad, string $motivo, int $intercambioId, string $clave): array;
}
