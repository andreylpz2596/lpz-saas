<?php

namespace ByLopez\VentasAsesor\Exceptions;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

/** El usuario de autoservicio no puede operar (sin vinculo vigente, cliente no apto). Mensajes neutros: nunca datos internos. */
class AutoservicioInvalidoException extends RuntimeException
{
    public const SIN_VINCULO = 'sin_vinculo';

    public const CLIENTE_NO_APTO = 'cliente_no_apto';

    public function __construct(public readonly string $codigo)
    {
        parent::__construct('Tu acceso no está disponible. Comunícate con nuestro equipo.');
    }

    /**
     * Sin capturar (p. ej. un administrador sin cliente vinculado abre la pantalla de autoservicio): 403 con el mensaje neutro, en
     * vez de un error 500. JSON para las llamadas de la propia pantalla.
     */
    /** Es un acceso negado esperado, no una falla: una linea informativa (sin datos del cliente) en vez de un ERROR con traza. */
    public function report(): void
    {
        Log::info('autoservicio: acceso no disponible', ['codigo' => $this->codigo, 'admin_id' => auth('admin')->id()]);
    }

    public function render(Request $request): Response
    {
        return $request->expectsJson()
            ? response()->json(['codigo' => $this->codigo, 'mensaje' => $this->getMessage()], 403)
            : response()->view('admin::errors.index', ['errorCode' => 403], 403);
    }
}
