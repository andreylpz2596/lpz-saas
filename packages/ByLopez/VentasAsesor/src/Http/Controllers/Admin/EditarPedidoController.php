<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Services\Edicion\EditarPedidoService;
use ByLopez\VentasAsesor\Services\Edicion\PoliticaEdicionPedido;
use ByLopez\VentasAsesor\Support\Http\RespuestaErrorNuevaVenta as Respuesta;
use Illuminate\Http\JsonResponse;
use Illuminate\Routing\Controller;
use Webkul\User\Contracts\Admin;

/**
 * «Editar pedido» (doc 36): empezar y cancelar una edicion. Lo usan el asesor/administrador (Mis ventas) y el cliente frecuente
 * (Mis pedidos) con las MISMAS reglas: la autoridad es PoliticaEdicionPedido (quien, que pedido, que condiciones), no la ruta. Guardar
 * no esta aqui: es el «Confirmar» de la propia Nueva venta, que al ver una edicion reemplaza el pedido (ReemplazarPedidoService).
 */
class EditarPedidoController extends Controller
{
    public function __construct(
        protected EditarPedidoService $ediciones,
        protected PoliticaEdicionPedido $politica,
    ) {}

    /** Empieza (o continua) la edicion del pedido y devuelve a donde ir: la pantalla de Nueva venta con el borrador ya armado. */
    public function iniciar(int $pedido): JsonResponse
    {
        return Respuesta::envolver(function () use ($pedido) {
            $r = $this->ediciones->iniciar($this->actor(), $pedido);
            $cliente = $r['edicion']->actor_tipo === PoliticaEdicionPedido::TIPO_CLIENTE;

            return [
                'edicion_id' => (int) $r['edicion']->id,
                'borrador_id' => $r['borrador_id'],
                'continua' => $r['continua'],
                'url' => $cliente
                    ? route('admin.autoservicio.pantalla', ['editar' => $r['borrador_id']])
                    : route('admin.ventas_asesor.nueva_venta.pantalla', ['editar' => $r['borrador_id']]),
            ];
        });
    }

    /** Cancela la edicion: el pedido sigue como estaba y el stock retenido vuelve. Quien la empezo o el administrador. */
    public function cancelar(int $edicion): JsonResponse
    {
        return Respuesta::envolver(function () use ($edicion) {
            $e = $this->ediciones->cancelar($this->actor(), $edicion);

            return ['edicion_id' => (int) $e->id, 'estado' => $e->estado, 'pedido_id' => (int) $e->original_order_id];
        });
    }

    protected function actor(): Admin
    {
        return auth()->guard('admin')->user();
    }
}
