<?php

namespace ByLopez\Logistica\Contracts;

/**
 * Lo que el cliente paga de envío DENTRO del pedido y el método de entrega del pedido (`domicilio_local` / `envio_nacional`).
 * «Cambiar envío» lo usa cuando un envío despachado cambia de tipo: p. ej. domicilio local cobrado ($16.000) → Inter
 * Rapidísimo como los demás nacionales (el envío sale del pedido y el cliente paga el flete a la transportadora al recibir).
 *
 * Logistica trae la parte de Bagisto (pedido + factura, con sus guardas); VentasAsesor la amplía con Cartera (lo ya pagado o
 * reportado no puede quedar por encima del total nuevo). Ambas se llaman DENTRO de la transacción del cambio.
 */
interface CobroEnvioPedido
{
    /** Envío cobrado al cliente hoy (moneda base). */
    public function cobroActual(int $orderId): float;

    /**
     * Por qué NO se puede dejar el envío cobrado en `$nuevo` (código de OperacionLogisticaInvalidaException + detalles), o null.
     * Bloquea las filas que lee (llamar dentro de la transacción).
     *
     * @return array{0: string, 1: array<string, mixed>}|null
     */
    public function bloqueo(int $orderId, float $nuevo): ?array;

    /**
     * Deja el envío cobrado en `$nuevo` y el método de entrega en `$metodo`: pedido y factura (montos y textos) sin tocar las
     * líneas, el inventario ni las comisiones. Devuelve el total anterior y el nuevo del pedido.
     *
     * @return array{total_anterior: float, total_nuevo: float}
     */
    public function aplicar(int $orderId, float $nuevo, string $metodo): array;
}
