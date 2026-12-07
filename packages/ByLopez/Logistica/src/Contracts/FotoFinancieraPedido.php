<?php

namespace ByLopez\Logistica\Contracts;

/**
 * E1: foto del dinero de un pedido para la decision «Entregar con pago en validacion», desde Cartera (solo lectura): total del
 * pedido y los pagos con aplicacion ACTIVA (id, monto aplicado, medio y estado en ese momento). Logistica trae una implementacion
 * neutra (sin Cartera no hay pagos); VentasAsesor la reemplaza.
 */
interface FotoFinancieraPedido
{
    /** @return array{total: ?float, pagos: list<array{pago_id: int, monto: float, medio: string, estado: string}>} */
    public function dePedido(int $orderId): array;
}
