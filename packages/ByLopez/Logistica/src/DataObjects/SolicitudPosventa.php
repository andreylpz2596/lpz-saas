<?php

namespace ByLopez\Logistica\DataObjects;

/**
 * Solicitud de posventa (devolucion o cambio de mercancia YA entregada). Sin Request ni Blade: la usan la pantalla, pruebas y, mas
 * adelante, otras puertas.
 */
final class SolicitudPosventa
{
    /**
     * @param  array<int, int>  $lineas  order_item_id (linea del pedido original) => unidades a devolver
     * @param  array<int, int>  $salidas  product_id (variante nueva) => unidades (solo en un cambio)
     * @param  array<int, array{aptas?: int, novedad?: int, motivo_codigo?: ?string, origen_codigo?: ?string, detalle?: ?string}>  $recepcion
     *         estado fisico confirmado por Bodega por linea (solo con `recibirAhora`); sin entrada la linea llega toda APTA
     */
    public function __construct(
        public readonly int $customerId,
        public readonly string $tipo,
        public readonly string $categoria,
        public readonly string $canal,
        public readonly array $lineas,
        public readonly string $motivo,
        public readonly string $idempotencyKey,
        public readonly ?string $observacion = null,
        public readonly array $salidas = [],
        public readonly ?string $pagadorFlete = null,
        public readonly bool $recibirAhora = false,
        public readonly array $recepcion = [],
        public readonly bool $confirmarConteoPosterior = false,
        public readonly ?string $fecha = null,
    ) {}
}
