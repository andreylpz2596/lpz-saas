<?php

namespace ByLopez\Logistica\DataObjects;

/** Recepcion fisica de una posventa en bodega. `lineas` va por id de LINEA DE POSVENTA. */
final class SolicitudRecepcionPosventa
{
    /**
     * @param  array<int, array{recibidas: int, aptas: int, novedad: int, motivo_codigo?: ?string, origen_codigo?: ?string, detalle?: ?string}>  $lineas
     */
    public function __construct(
        public readonly int $posventaId,
        public readonly string $fecha,
        public readonly array $lineas,
        public readonly string $idempotencyKey,
        public readonly bool $confirmarConteoPosterior = false,
        public readonly ?string $observacion = null,
    ) {}
}
