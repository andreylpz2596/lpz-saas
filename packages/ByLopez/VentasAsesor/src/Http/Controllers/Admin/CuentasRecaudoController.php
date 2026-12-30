<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException as Rechazo;
use ByLopez\VentasAsesor\Models\CuentaRecaudo;
use ByLopez\VentasAsesor\Services\CuentasRecaudo\CuentasRecaudoService;
use ByLopez\VentasAsesor\Services\CuentasRecaudo\TableroCuentasRecaudoService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Webkul\User\Contracts\Admin;

/**
 * Administracion › Cuentas de recaudo (Doc. 38). Pantallas de solo lectura (tablero y detalle) y acciones JSON para los cajones
 * (crear/editar cuenta, activar/inactivar, asignar a mano). Toda regla vive en CuentasRecaudoService; aqui solo se traduce.
 */
class CuentasRecaudoController extends Controller
{
    public function __construct(
        protected CuentasRecaudoService $cuentas,
        protected TableroCuentasRecaudoService $tablero,
    ) {}

    public function index(Request $request): View
    {
        $actor = $this->actor();
        abort_unless($this->cuentas->puedeVer($actor), 403);

        $resumen = $this->tablero->resumen($this->filtrosDe($request));

        return view('ventasasesor::admin.cuentas-recaudo.index', $resumen + [
            'puedeGestionar' => $this->cuentas->puedeGestionar($actor),
            'sinIdentificar' => $this->tablero->sinIdentificar(),
            'catalogo' => CuentaRecaudo::query()->orderByDesc('activa')->orderBy('orden')->orderBy('alias')->get(),
            'cuentasActivas' => CuentaRecaudo::query()->where('activa', true)->orderBy('alias')->get(['id', 'alias', 'numero', 'tipo']),
            'talleres' => DB::table('bylopez_cc_talleres')->where('estado', 'activo')->orderBy('nombre')->pluck('nombre', 'id'),
            'cortadores' => DB::table('bylopez_cc_cortadores')->where('estado', 'activo')->orderBy('nombre')->pluck('nombre', 'id'),
        ]);
    }

    public function show(Request $request, int $cuenta): View
    {
        $actor = $this->actor();
        abort_unless($this->cuentas->puedeVer($actor), 403);

        $modelo = CuentaRecaudo::query()->findOrFail($cuenta);
        $filtros = $this->filtrosDe($request);

        return view('ventasasesor::admin.cuentas-recaudo.show', [
            'cuenta' => $modelo,
            'filtros' => $this->tablero->filtros($filtros),
            'totales' => $this->tablero->totalesDeCuenta($modelo, $filtros),
            'pagos' => $this->tablero->pagosDeCuenta($modelo, $filtros),
            'dueno' => $this->tablero->nombreDueno($modelo),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->responder(fn () => $this->cuentas->guardar($this->actor(), $this->datosDe($request)));
    }

    public function update(Request $request, int $cuenta): JsonResponse
    {
        $modelo = CuentaRecaudo::query()->findOrFail($cuenta);

        return $this->responder(fn () => $this->cuentas->guardar($this->actor(), $this->datosDe($request), $modelo));
    }

    public function estado(Request $request, int $cuenta): JsonResponse
    {
        $modelo = CuentaRecaudo::query()->findOrFail($cuenta);

        return $this->responder(fn () => $this->cuentas->cambiarEstado($this->actor(), $modelo, $request->boolean('activa')));
    }

    public function asignar(Request $request, int $pago): JsonResponse
    {
        $request->validate(['cuenta_id' => ['required', 'integer']]);

        return $this->responder(function () use ($request, $pago) {
            $this->cuentas->asignarManual($this->actor(), $pago, (int) $request->input('cuenta_id'));

            return null;
        });
    }

    /** @return array<string, mixed> */
    protected function datosDe(Request $request): array
    {
        $datos = $request->only(['tipo', 'banco', 'tipo_cuenta', 'numero', 'titular', 'alias', 'dueno_tipo', 'taller_id', 'cortador_id', 'dueno_nombre', 'orden']);
        $datos['mostrar_a_clientes'] = $request->boolean('mostrar_a_clientes');

        if ($request->has('activa')) {
            $datos['activa'] = $request->boolean('activa');
        }

        return array_map(fn ($v) => $v === '' ? null : $v, $datos);
    }

    protected function responder(callable $accion): JsonResponse
    {
        try {
            $resultado = $accion();
        } catch (Rechazo $e) {
            return response()->json(['message' => $e->getMessage()], 403);
        }

        return response()->json([
            'message' => trans('ventasasesor::cuentas.guardado'),
            'cuenta_id' => $resultado instanceof CuentaRecaudo ? $resultado->id : null,
        ]);
    }

    protected function filtrosDe(Request $request): array
    {
        return [
            'periodo' => $request->query('periodo'),
            'desde' => $request->query('desde'),
            'hasta' => $request->query('hasta'),
            'dueno' => $request->query('dueno'),
            'inactivas' => $request->query('inactivas') === '1',
        ];
    }

    protected function actor(): ?Admin
    {
        return auth()->guard('admin')->user();
    }
}
