<?php

namespace ByLopez\Logistica\Http\Controllers\Admin;

use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Http\Controllers\Concerns\ResponderOperacionesLogisticas;
use ByLopez\Logistica\Models\Guia;
use ByLopez\Logistica\DataObjects\SolicitudCambioEnvio;
use ByLopez\Logistica\Services\Guias\AgregarGuiaService;
use ByLopez\Logistica\Services\Guias\CambiarEnvioService;
use ByLopez\Logistica\Services\Guias\CorregirGuiaService;
use ByLopez\Logistica\Services\Guias\GuiaArchivoService;
use ByLopez\Logistica\Support\Moneda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;
use Webkul\User\Contracts\Admin;

/** PDF de la guia: ver/descargar (autenticado y autorizado en el servicio) y adjuntar/reemplazar con motivo. */
class GuiasController extends Controller
{
    use ResponderOperacionesLogisticas;

    public function __construct(protected GuiaArchivoService $archivos) {}

    public function archivo(int $guia, string $modo): Response
    {
        try {
            return $this->archivos->responder($this->actor(), $guia, $modo);
        } catch (Invalida $e) {
            abort(in_array($e->codigo, [Invalida::GUIA_INEXISTENTE, Invalida::GUIA_SIN_ARCHIVO], true) ? 404 : 403);
        }
    }

    public function guardarArchivo(int $guia, Request $request): JsonResponse
    {
        return $this->envolver(function () use ($guia, $request) {
            $this->exigirCuerpoCompleto($request);

            $archivo = $request->file('archivo') ?? throw new Invalida(Invalida::ARCHIVO_NO_RECIBIDO);
            $version = $this->archivos->adjuntarOReemplazar($this->actor(), $guia, $archivo, $request->input('motivo'));

            return [
                'guia_id' => $guia,
                'version' => $version->version,
                'pedido_id' => (int) $version->guia->order_id,
                'mensaje' => trans('logistica::app.guias.flash.guardado'),
            ];
        });
    }

    /** Corregir numero y/o transportadora de la guia (motivo obligatorio). No toca el Shipment, el inventario ni Cartera. */
    public function corregir(int $guia, Request $request, CorregirGuiaService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($guia, $request, $servicio) {
            $c = $servicio->corregir(
                $this->actor(), $guia, $request->input('numero_guia'), $request->input('transportadora'), $request->input('motivo'),
            );

            return [
                'guia_id' => $guia,
                'correccion_id' => $c->id,
                'pedido_id' => $c->order_id,
                'mensaje' => trans('logistica::app.guias.flash.corregida', ['anterior' => $c->numero_anterior, 'nuevo' => $c->numero_nuevo]),
            ];
        });
    }

    /** «Cambiar envio»: lo actual, si se puede y con que opciones (solo lectura). */
    public function contextoCambioEnvio(int $guia, CambiarEnvioService $servicio): JsonResponse
    {
        return $this->envolver(fn () => $servicio->contexto($this->actor(), $guia));
    }

    /** «Cambiar envio» de un envio ya despachado (otra transportadora y, si cambia de clase, otro tipo y su cobro). Motivo obligatorio. */
    public function cambiarEnvio(int $guia, Request $request, CambiarEnvioService $servicio): JsonResponse
    {
        return $this->envolver(fn () => self::respuestaCambioEnvio(
            $servicio->cambiar($this->actor(), SolicitudCambioEnvio::desdeRequest($guia, $request)),
        ));
    }

    /**
     * Respuesta unica del cambio de envio (la usan la puerta de Logistica y la de Ventas Asesor).
     *
     * @param  array<string, mixed>  $r  resultado de CambiarEnvioService::cambiar()
     */
    public static function respuestaCambioEnvio(array $r): array
    {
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
    }

    /**
     * E4 «Agregar guia»: el numero que remitio la transportadora para un envio que salio con la guia pendiente (PDF opcional;
     * flete distinto solo con permiso de corregir guias y motivo). Quien puede y que se escribe lo decide el servicio.
     */
    public function agregar(int $guia, Request $request, AgregarGuiaService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($guia, $request, $servicio) {
            $this->exigirCuerpoCompleto($request);

            return self::respuestaAgregar($servicio->agregar(
                $this->actor(), $guia, $request->input('numero_guia'), $request->file('archivo'),
                $request->input('valor_flete'), $request->input('motivo_flete'),
            ));
        });
    }

    /** @param  array{guia: Guia, ya_existia: bool, flete_ajustado: bool}  $r */
    public static function respuestaAgregar(array $r): array
    {
        return [
            'guia_id' => (int) $r['guia']->id,
            'pedido_id' => (int) $r['guia']->order_id,
            'numero_guia' => $r['guia']->numero_guia,
            'ya_existia' => $r['ya_existia'],
            'flete_ajustado' => $r['flete_ajustado'],
            'mensaje' => trans($r['ya_existia'] ? 'logistica::app.guias.agregar.ya-agregada' : 'logistica::app.guias.agregar.agregada', ['numero' => $r['guia']->numero_guia]),
        ];
    }

    private function actor(): ?Admin
    {
        return auth()->guard('admin')->user();
    }
}
