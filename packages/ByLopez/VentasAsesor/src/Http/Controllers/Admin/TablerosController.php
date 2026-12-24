<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Services\Tableros\TableroGerencialService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Tableros\PeriodoTablero;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Doc. 37 — Administracion › Tablero gerencial y Productos y clientes. SOLO el administrador autorizado (identidad, no solo
 * permisos: otro rol `all` tambien recibe 403), igual que el menu «Administracion». Solo lectura.
 */
class TablerosController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected TableroGerencialService $tableros,
    ) {}

    public function gerencial(Request $request): View
    {
        $periodo = $this->periodo($request);

        return view('ventasasesor::admin.tableros.gerencial', [
            'periodo' => $periodo,
            'datos' => $this->tableros->gerencial($periodo),
            'ruta' => 'admin.ventas_asesor.tableros.gerencial',
        ]);
    }

    public function productosClientes(Request $request): View
    {
        $periodo = $this->periodo($request);

        return view('ventasasesor::admin.tableros.productos-clientes', [
            'periodo' => $periodo,
            'datos' => $this->tableros->productosClientes($periodo),
            'ruta' => 'admin.ventas_asesor.tableros.productos_clientes',
        ]);
    }

    private function periodo(Request $request): PeriodoTablero
    {
        abort_unless($this->autorizacion->esAdministradorAutorizado(auth()->guard('admin')->user()), 403);

        return PeriodoTablero::desde(
            is_string($request->query('periodo')) ? $request->query('periodo') : null,
            is_string($request->query('desde')) ? $request->query('desde') : null,
            is_string($request->query('hasta')) ? $request->query('hasta') : null,
            primerPedido: $request->query('periodo') === 'todo' ? $this->tableros->primerPedido() : null,
        );
    }
}
