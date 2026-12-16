<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use ByLopez\Logistica\Support\AutorizacionLogistica;
use Webkul\User\Contracts\Admin;

/**
 * Autorización de la conciliación 99 Envíos (doc 21 §9). Ver: permiso `logistica.cuentas.conciliacion_99`. Cualquier acción con efecto
 * económico (aprobar propuestas, recepción bancaria, distribuir retiros, cortes, tolerancias): permiso `…conciliacion_99.aprobar` Y rol
 * administrador (el mismo que exige Cargues). Ocultar botones no basta: cada servicio lo verifica.
 */
class Acceso99
{
    public const PERMISO_VER = 'logistica.cuentas.conciliacion_99';

    public const PERMISO_APROBAR = 'logistica.cuentas.conciliacion_99.aprobar';

    public function __construct(protected AutorizacionLogistica $autorizacion) {}

    public function puedeVer(?Admin $actor): bool
    {
        return $this->autorizacion->tienePermiso($actor, self::PERMISO_VER);
    }

    public function esAdministrador(?Admin $actor): bool
    {
        return $actor !== null && (bool) ($actor->status ?? true)
            && (int) $actor->role_id === (int) config('cargues.rol_administrador_id', 1)
            && $this->autorizacion->tienePermiso($actor, self::PERMISO_APROBAR);
    }

    public function exigirAdministrador(?Admin $actor): void
    {
        if (! $this->esAdministrador($actor)) {
            throw new Conciliacion99Exception('SOLO_ADMINISTRADOR', 'Solo el administrador puede realizar esta acción de conciliación.');
        }
    }
}
