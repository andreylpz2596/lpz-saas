<?php

namespace ByLopez\VentasAsesor\DataObjects;

use ByLopez\VentasAsesor\Enums\TipoPropiedadComercial;
use Webkul\User\Contracts\Admin as AdminContract;

/**
 * Eleccion explicita de propiedad comercial que hara la interfaz de una fase
 * posterior: venta de empresa, asignarme como asesor o asignar otro asesor
 * (D-27). La Fase 02A solo la modela; no la expone por HTTP.
 */
final class SeleccionPropiedadComercial
{
    private function __construct(
        public readonly TipoPropiedadComercial $propiedad,
        public readonly ?AdminContract $asesor,
        public readonly bool $esElCreador,
        /** Editar pedido (doc 36): la propiedad la HEREDA del pedido que se reemplaza; no es una eleccion de quien edita. */
        public readonly bool $heredada = false,
    ) {}

    public static function ventaDeEmpresa(): self
    {
        return new self(TipoPropiedadComercial::EMPRESA, null, false);
    }

    public static function asignarmeComoAsesor(): self
    {
        return new self(TipoPropiedadComercial::ASESOR, null, true);
    }

    public static function asignarAsesor(AdminContract $asesor): self
    {
        return new self(TipoPropiedadComercial::ASESOR, $asesor, false);
    }

    /**
     * Editar pedido (doc 36): el pedido corregido conserva la propiedad comercial del original (empresa, asesor o sin asignar), sin
     * importar quien lo edite. No exige el permiso de asignar: no se reasigna nada, se conserva lo que ya era.
     */
    public static function heredada(TipoPropiedadComercial $propiedad, ?AdminContract $asesor): self
    {
        return new self($propiedad, $asesor, false, true);
    }

    public static function dejarSinAsignar(): self
    {
        return new self(TipoPropiedadComercial::SIN_ASIGNAR, null, false);
    }
}
