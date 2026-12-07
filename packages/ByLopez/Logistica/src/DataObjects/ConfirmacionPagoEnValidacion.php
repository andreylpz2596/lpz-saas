<?php

namespace ByLopez\Logistica\DataObjects;

/**
 * E1: lo que la persona de Bodega VIO y ACEPTO al elegir «Entregar con pago en validacion». El servidor compara estas cifras
 * con las de Cartera bajo el bloqueo del pedido: si cambiaron (pago confirmado o rechazado mientras tanto) no entrega sobre una
 * foto vieja y devuelve la situacion actual para decidir de nuevo.
 */
final class ConfirmacionPagoEnValidacion
{
    public function __construct(
        public readonly bool $aceptaResponsabilidad,
        public readonly ?float $vistoVerificado,
        public readonly ?float $vistoSinRevisar,
        public readonly ?float $vistoSaldo,
    ) {}

    /** Huella estable para la idempotencia del despacho (misma clave + misma confirmacion = mismo resultado). */
    public function huella(): array
    {
        return ['pev', $this->aceptaResponsabilidad, $this->vistoVerificado, $this->vistoSinRevisar, $this->vistoSaldo];
    }
}
