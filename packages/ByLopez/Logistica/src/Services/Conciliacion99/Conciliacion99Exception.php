<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use RuntimeException;

/** Operación de conciliación 99 Envíos rechazada (código estable + mensaje para la persona). No deja efectos parciales. */
class Conciliacion99Exception extends RuntimeException
{
    public function __construct(public readonly string $codigo, string $mensaje, public readonly array $contexto = [])
    {
        parent::__construct($mensaje);
    }
}
