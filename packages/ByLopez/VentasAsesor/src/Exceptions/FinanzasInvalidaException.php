<?php

namespace ByLopez\VentasAsesor\Exceptions;

use RuntimeException;

/** Doc. 38 — operacion de Finanzas rechazada. El mensaje es para la persona (se muestra tal cual en pantalla). */
class FinanzasInvalidaException extends RuntimeException
{
    public const SIN_PERMISO = 'sin_permiso';

    public const NO_ENCONTRADO = 'no_encontrado';

    public const DATOS_INVALIDOS = 'datos_invalidos';

    public const ESTADO_INVALIDO = 'estado_invalido';

    public function __construct(public readonly string $codigo, string $mensaje)
    {
        parent::__construct($mensaje);
    }
}
