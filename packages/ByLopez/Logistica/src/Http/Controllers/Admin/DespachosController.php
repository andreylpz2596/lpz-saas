<?php

namespace ByLopez\Logistica\Http\Controllers\Admin;

use ByLopez\Logistica\DataObjects\ConfirmacionPagoEnValidacion;
use ByLopez\Logistica\DataObjects\SolicitudDespacho;
use ByLopez\Logistica\DataObjects\SolicitudRecogida;
use ByLopez\Logistica\Http\Controllers\Concerns\ResponderOperacionesLogisticas;
use ByLopez\Logistica\Services\Despachos\CancelarPendienteService;
use ByLopez\Logistica\Services\Despachos\CobroMostradorService;
use ByLopez\Logistica\Services\Despachos\ConsultaDespachoService;
use ByLopez\Logistica\Services\Despachos\ContextoDespachoService;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Despachos\DisposicionCobroService;
use ByLopez\Logistica\Services\Stock\IncidenciasStockService;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Webkul\User\Contracts\Admin;

/**
 * Logistica › Despachos. Controlador delgado: la bandeja lee de ConsultaDespachoService; el contexto del modal, de
 * ContextoDespachoService; registrar, de DespachoService (que valida permiso, cantidades, inventario e idempotencia).
 * El MISMO endpoint sirve a la bandeja de BODEGA y al listado de Pedidos del Administrador.
 */
class DespachosController extends Controller
{
    use ResponderOperacionesLogisticas;

    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected ConsultaDespachoService $consulta,
        protected ContextoDespachoService $contexto,
        protected DespachoService $despachos,
        protected IncidenciasStockService $incidencias,
    ) {}

    public function index(Request $request): View
    {
        $admin = $this->actor();
        abort_unless($this->autorizacion->tienePermiso($admin, AutorizacionLogistica::PERMISO_DESPACHOS), 401);

        $filtros = [
            'q' => ($q = trim((string) $request->query('q', ''))) === '' ? null : mb_substr($q, 0, 100),
            'estado' => in_array($request->query('estado'), ConsultaDespachoService::ESTADOS, true) ? $request->query('estado') : 'por_despachar',
            'tipo' => in_array($request->query('tipo'), ConsultaDespachoService::TIPOS, true) ? $request->query('tipo') : 'todos',
        ];

        // Pestana «Incidencias de stock»: solo para quien puede verlas; el resto la ve como la bandeja normal.
        $puedeVerIncidencias = $this->incidencias->puedeVer($admin);
        $vista = $puedeVerIncidencias && $request->query('vista') === 'incidencias' ? 'incidencias' : 'pedidos';

        if ($vista === 'incidencias') {
            $filtrosIncidencias = [
                'estado' => $request->query('estado') === 'todas' ? 'todas' : 'abiertas',
                'q' => $filtros['q'],
            ];
        }

        return view('logistica::admin.despachos.index', [
            'vista' => $vista,
            'puedeVerIncidencias' => $puedeVerIncidencias,
            'incidenciasAbiertas' => $puedeVerIncidencias ? $this->incidencias->abiertas() : 0,
            'incidencias' => $vista === 'incidencias' ? $this->incidencias->listar($filtrosIncidencias, (int) $request->query('page', 1))->withQueryString() : null,
            'filtrosIncidencias' => $filtrosIncidencias ?? ['estado' => 'abiertas', 'q' => null],
            'pedidos' => $vista === 'pedidos' ? $this->consulta->listar($filtros, (int) $request->query('page', 1))->withQueryString() : collect(),
            'filtros' => $filtros,
            'indicadores' => $this->consulta->indicadores(),
            'puedeDespachar' => $this->autorizacion->tienePermiso($admin, AutorizacionLogistica::PERMISO_DESPACHAR),
            'puedeVerGuia' => $this->autorizacion->tienePermiso($admin, AutorizacionLogistica::PERMISO_GUIAS_VER),
            // E4: solo quien corrige guias puede ajustar el flete al agregar la guia que remite la transportadora.
            'puedeCorregirGuia' => $this->autorizacion->tienePermiso($admin, AutorizacionLogistica::PERMISO_GUIAS_CORREGIR),
        ]);
    }

    public function contexto(int $pedido): JsonResponse
    {
        return $this->envolver(fn () => ['contexto' => $this->contexto->paraPedido($pedido, $this->actor())]);
    }

    public function despachar(int $pedido, Request $request): JsonResponse
    {
        return $this->envolver(function () use ($pedido, $request) {
            $this->exigirCuerpoCompleto($request);

            $r = $this->despachos->despachar($this->actor(), new SolicitudDespacho(
                orderId: $pedido,
                idempotencyKey: (string) $request->input('idempotency_key'),
                transportadora: (string) $request->input('transportadora'),
                numeroGuia: (string) $request->input('numero_guia'),
                origenGuia: (string) $request->input('origen_guia'),
                fletePagador: (string) $request->input('flete_pagador'),
                unidades: (array) $request->input('unidades', []),
                valorFlete: $request->input('valor_flete'),
                recaudoEsperado: $request->input('recaudo_esperado'),
                tracking: $request->input('tracking'),
                observacion: $request->input('observacion'),
                zonaId: $request->filled('zona_id') ? (int) $request->input('zona_id') : null,
                motivoPagador: $request->input('motivo_pagador'),
                motivoCosto: $request->input('motivo_costo'),
                motivoRecaudo: $request->input('motivo_recaudo'),
                archivo: $request->file('archivo'),
                pagoEnValidacion: $this->confirmacionPagoEnValidacion($request),
                guiaPendiente: $request->boolean('guia_pendiente'),
            ));

            $pendiente = $r->guia?->estado_guia === 'pendiente';

            return [
                'pedido_id' => $r->orderId,
                'envio_id' => $r->shipmentId,
                'guia_id' => $r->guia?->id,
                'guia_pendiente' => $pendiente,
                'ya_existia' => $r->yaExistia,
                'mensaje' => trans($r->yaExistia ? 'logistica::app.despachos.flash.ya-registrado' : ($pendiente ? 'logistica::app.despachos.flash.despachado-guia-pendiente' : 'logistica::app.despachos.flash.despachado'), ['guia' => $r->guia?->numero_guia]),
            ];
        });
    }

    /** F6: decision de cobro del pedido (cobrar al entregar / credito autorizado). Permisos y vigencia los valida el servicio. */
    public function disposicionCobro(int $pedido, Request $request, DisposicionCobroService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($pedido, $request, $servicio) {
            $d = $servicio->registrar($this->actor(), $pedido, (string) $request->input('tipo'), $request->input('motivo'));

            return [
                'disposicion_id' => (int) $d->id,
                'situacion' => $servicio->situacion($pedido, $this->actor()),
                'mensaje' => trans('logistica::app.despachos.disposicion.registrada-'.$d->tipo->value),
            ];
        });
    }

    /** Cancela lo pendiente de despacho del pedido (motivo obligatorio). Libera la reserva; no toca el stock fisico. */
    public function cancelarPendiente(int $pedido, Request $request, CancelarPendienteService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($pedido, $request, $servicio) {
            $c = $servicio->cancelar($this->actor(), $pedido, $request->input('motivo'));

            return [
                'cancelacion_id' => (int) $c->id,
                'unidades' => (int) $c->unidades,
                'valor' => round((float) $c->valor_cancelado, 2),
                'situacion' => $servicio->situacion($pedido, $this->actor()),
                'mensaje' => trans('logistica::app.despachos.cancelacion.registrada', ['unidades' => $c->unidades]),
            ];
        });
    }

    public function entregarEnBodega(int $pedido, Request $request): JsonResponse
    {
        return $this->envolver(function () use ($pedido, $request) {
            $r = $this->despachos->entregarEnBodega($this->actor(), new SolicitudRecogida(
                orderId: $pedido,
                idempotencyKey: (string) $request->input('idempotency_key'),
                unidades: (array) $request->input('unidades', []),
                quienRetira: $request->input('quien_retira'),
                pagoEnValidacion: $this->confirmacionPagoEnValidacion($request),
            ));

            return [
                'pedido_id' => $r->orderId,
                'envio_id' => $r->shipmentId,
                'entrega_id' => $r->entrega?->id,
                'ya_existia' => $r->yaExistia,
                'mensaje' => trans($r->yaExistia ? 'logistica::app.despachos.flash.ya-registrado' : 'logistica::app.despachos.flash.entregado-bodega'),
            ];
        });
    }

    /**
     * E1: efectivo recibido en el mostrador (primer paso; la entrega es el segundo, aparte). Cartera valida permiso, monto e idempotencia.
     */
    public function registrarEfectivo(int $pedido, Request $request, CobroMostradorService $servicio): JsonResponse
    {
        return $this->envolver(function () use ($pedido, $request, $servicio) {
            $r = $servicio->registrarEfectivo($this->actor(), $pedido, (string) $request->input('monto'), (string) $request->input('idempotency_key'));

            return $r + ['mensaje' => trans('logistica::app.despachos.efectivo.registrado-'.($r['estado'] === 'confirmado' ? 'confirmado' : 'sin-revisar'))];
        });
    }

    /** E1: «Entregar con pago en validacion» elegido en el drawer: lo que vio quien entrega y si acepto la responsabilidad. */
    private function confirmacionPagoEnValidacion(Request $request): ?ConfirmacionPagoEnValidacion
    {
        if (! $request->boolean('pago_en_validacion')) {
            return null;
        }

        $cifra = fn (string $campo) => is_numeric($request->input($campo)) ? round((float) $request->input($campo), 2) : null;

        return new ConfirmacionPagoEnValidacion(
            $request->boolean('acepta_responsabilidad'),
            $cifra('visto_verificado'),
            $cifra('visto_sin_revisar'),
            $cifra('visto_saldo'),
        );
    }

    private function actor(): ?Admin
    {
        return auth()->guard('admin')->user();
    }
}
