<?php

namespace ByLopez\VentasAsesor\Exceptions;

use RuntimeException;

/**
 * Rechazo del registro global de comprobantes (ComprobanteFinancieroService). Cada modulo lo traduce a su propia excepcion
 * de dominio (pagos, credito, comisiones, cartera de prestadores) para conservar sus contratos de respuesta.
 */
class ComprobanteFinancieroException extends RuntimeException
{
    /** El archivo ya respalda otro movimiento financiero (de cualquier modulo). */
    public const DUPLICADO = 'comprobante_duplicado';

    /** Otro registro con el mismo comprobante esta en curso (cerrojo ocupado). */
    public const EN_CURSO = 'registro_en_curso';

    /** La liberacion no procede (sin permiso, sin motivo, operacion original aun activa...). */
    public const LIBERACION_INVALIDA = 'liberacion_invalida';

    /**
     * @param  array<string, mixed>  $detalles  coincidencias (sin filtrar por permisos: filtrar antes de mostrarlas)
     */
    public function __construct(public readonly string $codigo, string $mensaje, public readonly array $detalles = [])
    {
        parent::__construct($mensaje);
    }
}
