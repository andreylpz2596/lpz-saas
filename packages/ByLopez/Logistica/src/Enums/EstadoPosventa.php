<?php

namespace ByLopez\Logistica\Enums;

/**
 * Estado EXPLICITO de una posventa. Registrar una solicitud no mueve inventario ni dinero: el efecto nace al RECIBIR.
 *
 *   pendiente_aprobacion ─ aprobar ─▶ pendiente_recepcion ─ recibir ─▶ recibida ─ (cambio: pedido de cambio) ─▶ completada
 *            └─ rechazar ─▶ rechazada                 └─ anular ─▶ anulada (tambien desde recibida/completada si no hay consumos)
 *
 * Una devolucion pura queda `completada` al recibirse. Un cambio queda `recibida` hasta que el pedido de cambio existe y su
 * credito/cobro se aplico (estado recuperable: si algo falla despues de recibir, se reanuda desde `recibida`).
 */
enum EstadoPosventa: string
{
    case PENDIENTE_APROBACION = 'pendiente_aprobacion';
    case PENDIENTE_RECEPCION = 'pendiente_recepcion';
    case RECIBIDA = 'recibida';
    case COMPLETADA = 'completada';
    case RECHAZADA = 'rechazada';
    case ANULADA = 'anulada';

    /** Estados que YA tienen efecto en inventario y Cartera (lo recibido deja de ser exigible). */
    public static function conEfecto(): array
    {
        return [self::RECIBIDA->value, self::COMPLETADA->value];
    }

    /** Estados que comprometen unidades: no se pueden pedir de nuevo mientras la posventa siga viva. */
    public static function vivos(): array
    {
        return [self::PENDIENTE_APROBACION->value, self::PENDIENTE_RECEPCION->value, self::RECIBIDA->value, self::COMPLETADA->value];
    }

    public function esperaMercancia(): bool
    {
        return $this === self::PENDIENTE_RECEPCION;
    }
}
