<?php

namespace ByLopez\VentasAsesor\Enums;

/**
 * Clasificacion comercial POR PEDIDO (COM-D-15, G-11). Explicita: nunca se infiere de precio, cliente ni comentario.
 * Solo `venta_normal` es comisionable; muestra, reposicion, garantia y cambio NO comisionan aunque tengan precio. Un pedido sin
 * clasificacion (historico u otro canal) tampoco es comisionable por si mismo (COM-D-13).
 *
 * `cambio` (Posventa, D-PV-06): pedido que nace SOLO de una posventa de tipo cambio. Tiene precio real (el vigente del grupo del
 * cliente) pero no comisiona por si mismo: el efecto comercial sobre la comision se resuelve en la venta ORIGINAL (unidades netas).
 * No se puede elegir a mano en Nueva venta ni por la API de confirmacion.
 */
enum TipoOperacionPedido: string
{
    case VENTA_NORMAL = 'venta_normal';
    case MUESTRA = 'muestra';
    case REPOSICION = 'reposicion';
    case GARANTIA = 'garantia';
    case CAMBIO = 'cambio';

    public function comisionable(): bool
    {
        return $this === self::VENTA_NORMAL;
    }

    /** Reposicion y garantia deberian ir normalmente a precio 0 (regla operativa): con total > 0 se advierte. */
    public function esperaPrecioCero(): bool
    {
        return $this === self::REPOSICION || $this === self::GARANTIA;
    }

    /** Tipos que una persona puede elegir en Nueva venta. `cambio` nace unicamente de una posventa. */
    public function seleccionableEnNuevaVenta(): bool
    {
        return $this !== self::CAMBIO;
    }

    /** @return list<self> */
    public static function seleccionables(): array
    {
        return array_values(array_filter(self::cases(), fn (self $t) => $t->seleccionableEnNuevaVenta()));
    }
}
