<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Http\Controllers\Admin\GuiasController;
use ByLopez\Logistica\Http\Controllers\Concerns\ResponderOperacionesLogisticas;
use ByLopez\Logistica\Services\Guias\AgregarGuiaService;
use ByLopez\Logistica\Services\Guias\GuiaArchivoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ver / descargar la guia (PDF) de un pedido desde Ventas Asesor. Es la puerta del ASESOR: la ruta vive aqui porque su
 * clave ACL es `ventas_asesor.pedidos.view_own` (el asesor no tiene ninguna clave `logistica.*`). La autorizacion real
 * es del servicio de Logistica (contrato AccesoGuiaPedido → propiedad comercial del pedido), no de la ruta: un asesor
 * pidiendo la guia de un pedido AJENO recibe 403.
 *
 * E4 (2026-12-08): la asesora tambien AGREGA la guia que remitio la transportadora en SUS pedidos (envio que salio con la
 * guia pendiente). Mismo servicio que Logistica; el pedido de la ruta debe ser el de la guia.
 */
class GuiaPedidoController extends Controller
{
    use ResponderOperacionesLogisticas;

    public function __construct(protected GuiaArchivoService $archivos) {}

    public function archivo(int $pedido, int $guia, string $modo): Response
    {
        try {
            return $this->archivos->responder(auth()->guard('admin')->user(), $guia, $modo, $pedido);
        } catch (Invalida $e) {
            abort(in_array($e->codigo, [Invalida::GUIA_INEXISTENTE, Invalida::GUIA_SIN_ARCHIVO], true) ? 404 : 403);
        }
    }

    public function agregar(int $pedido, int $guia, Request $request, AgregarGuiaService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($pedido, $guia, $request, $servicio) {
            $this->exigirCuerpoCompleto($request);

            return GuiasController::respuestaAgregar($servicio->agregar(
                auth()->guard('admin')->user(), $guia, $request->input('numero_guia'), $request->file('archivo'),
                $request->input('valor_flete'), $request->input('motivo_flete'), $pedido,
            ));
        });
    }
}
