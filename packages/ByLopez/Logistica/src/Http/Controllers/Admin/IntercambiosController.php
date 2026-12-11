<?php

namespace ByLopez\Logistica\Http\Controllers\Admin;

use ByLopez\Logistica\Http\Controllers\Concerns\ResponderOperacionesLogisticas;
use ByLopez\Logistica\Services\Posventa\IntercambioTerceroService;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Logistica › Posventa › Intercambios con terceros. Delgado: el servicio valida permisos, variantes, stock, bodega e idempotencia.
 */
class IntercambiosController extends Controller
{
    use ResponderOperacionesLogisticas;

    public function __construct(
        protected IntercambioTerceroService $intercambios,
        protected AutorizacionLogistica $autorizacion,
    ) {}

    public function index(Request $request)
    {
        $disponible = IntercambioTerceroService::disponible();
        $filtros = ['tercero' => trim((string) $request->query('tercero')), 'estado' => (string) $request->query('estado')];
        $actor = auth()->guard('admin')->user();

        return view('logistica::admin.posventa.intercambios', [
            'disponible' => $disponible,
            'filtros' => $filtros,
            'intercambios' => $disponible ? $this->intercambios->listar($filtros, max(1, (int) $request->query('page', 1)))->withQueryString() : collect(),
            'saldos' => $disponible ? $this->intercambios->saldos() : [],
            'terceros' => $disponible ? $this->intercambios->terceros() : [],
            'bodegas' => $this->intercambios->bodegas(),
            'permisos' => [
                'intercambiar' => $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_INTERCAMBIAR),
                'anular' => $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_ANULAR),
            ],
        ]);
    }

    public function variantes(Request $request): JsonResponse
    {
        return $this->envolver(fn () => [
            'variantes' => $this->intercambios->buscarVariantes(mb_substr((string) $request->query('q'), 0, 60), $request->integer('bodega') ?: null),
        ]);
    }

    public function guardar(Request $request): JsonResponse
    {
        return $this->envolver(function () use ($request) {
            $i = $this->intercambios->registrar([
                'tercero' => (string) $request->input('tercero'),
                'contacto' => $request->input('contacto'),
                'bodega' => $request->integer('bodega') ?: null,
                'nota' => $request->input('nota'),
                'sale' => array_values((array) $request->input('sale', [])),
                'entra' => array_values((array) $request->input('entra', [])),
                'clave' => (string) $request->input('clave'),
            ], auth()->guard('admin')->user());

            return ['intercambio_id' => (int) $i->id, 'mensaje' => trans('logistica::posventa.intercambio.guardado', ['id' => $i->id])];
        });
    }

    public function anular(int $intercambio, Request $request): JsonResponse
    {
        return $this->envolver(function () use ($intercambio, $request) {
            $i = $this->intercambios->anular($intercambio, (string) $request->input('motivo'), auth()->guard('admin')->user());

            return ['intercambio_id' => (int) $i->id, 'mensaje' => trans('logistica::posventa.intercambio.anulado', ['id' => $i->id])];
        });
    }
}
