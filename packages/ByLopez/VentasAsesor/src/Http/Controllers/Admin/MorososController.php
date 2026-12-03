<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Services\Cartera\MorososService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\FechaCorteCartera;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Control de clientes con saldo pendiente («morosos»). Controlador delgado: la lectura sale de MorososService (derivada de Cartera,
 * con el alcance view_own / view_all). Exige el modulo, la hoja `ventas_asesor.morosos` y algun alcance de Cartera.
 */
class MorososController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected MorososService $morosos,
        protected FechaCorteCartera $fechaCorte,
    ) {}

    public function index(Request $request): View
    {
        $admin = auth()->guard('admin')->user();

        abort_unless($this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_MODULO), 401);
        abort_unless($this->morosos->puedeVer($admin), 403);

        $filtros = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'dias' => ['nullable', 'integer', 'in:0,8,15,30,60,90'],
            'orden' => ['nullable', 'in:antiguedad,saldo'],
            'page' => ['nullable', 'integer', 'min:1'],
        ]) + ['q' => null, 'dias' => 0, 'orden' => 'antiguedad'];

        return view('ventasasesor::admin.cartera.morosos', [
            'filtros' => $filtros,
            'carteraActiva' => $this->fechaCorte->activa(),
            'datos' => $this->morosos->listar($admin, $filtros, (int) $request->input('page', 1)),
        ]);
    }
}
