<?php

namespace ByLopez\Logistica\Enums;

/**
 * Naturaleza de la posventa. Se separa a proposito: el plazo comercial (30 dias) aplica SOLO a la devolucion y al cambio
 * comerciales voluntarios. Garantia, retracto y error de despacho siguen sus propias condiciones (derechos que el plazo
 * comercial nunca bloquea) y se tratan con aprobacion y revision, no con una negativa automatica.
 */
enum CategoriaPosventa: string
{
    case DEVOLUCION_COMERCIAL = 'devolucion_comercial';
    case CAMBIO_COMERCIAL = 'cambio_comercial';
    case GARANTIA = 'garantia';
    case RETRACTO = 'retracto';
    case ERROR_DESPACHO = 'error_despacho';

    public function sujetaAPlazoComercial(): bool
    {
        return $this === self::DEVOLUCION_COMERCIAL || $this === self::CAMBIO_COMERCIAL;
    }

    /** Derechos del consumidor o error nuestro: no se imponen credito en tienda ni se bloquean por plazo; van a revision. */
    public function esDerechoOError(): bool
    {
        return ! $this->sujetaAPlazoComercial();
    }
}
