<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\Logistica\DataObjects\SolicitudCambioEnvio;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Http\Controllers\Admin\GuiasController;
use ByLopez\Logistica\Http\Controllers\Concerns\ResponderOperacionesLogisticas;
use ByLopez\Logistica\Services\Guias\AgregarGuiaService;
use ByLopez\Logistica\Services\Guias\CambiarEnvioService;
use ByLopez\Logistica\Services\Guias\GuiaArchivoService;
use ByLopez\Logistica\Support\Moneda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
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

    /** «Cambiar envío»: lo actual, si se puede y las transportadoras (el servicio decide permiso, alcance y bloqueos). */
    public function contextoCambio(int $pedido, int $guia, CambiarEnvioService $servicio): JsonResponse
    {
        return $this->envolver(fn () => $servicio->contexto(auth()->guard('admin')->user(), $guia, $pedido));
    }

    /**
     * «Cambiar envío» de un envío ya despachado (otra transportadora y, si cambia de clase, otro tipo de envío y su cobro).
     * Motivo obligatorio; queda en el historial de la guía.
     */
    public function cambiarEnvio(int $pedido, int $guia, Request $request, CambiarEnvioService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($pedido, $guia, $request, $servicio) {
            $r = $servicio->cambiar(auth()->guard('admin')->user(), SolicitudCambioEnvio::desdeRequest($guia, $request, $pedido));

            return [
                'guia_id' => (int) $r['guia']->id,
                'pedido_id' => (int) $r['guia']->order_id,
                'cambio_tipo' => $r['cambio_tipo'],
                'total_anterior' => $r['total_anterior'],
                'total_nuevo' => $r['total_nuevo'],
                'mensaje' => trans($r['cambio_tipo'] ? 'logistica::app.cambiar-envio.hecho-tipo' : 'logistica::app.cambiar-envio.hecho', [
                    'transportadora' => DB::table('bylopez_lg_transportadoras')->where('codigo', $r['guia']->transportadora_codigo)->value('nombre') ?? $r['guia']->transportadora_codigo,
                    'total' => Moneda::formatear($r['total_nuevo']),
                ]),
            ];
        });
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
