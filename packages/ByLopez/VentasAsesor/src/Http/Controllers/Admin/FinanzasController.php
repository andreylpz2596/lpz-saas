<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException;
use ByLopez\VentasAsesor\Models\FinGasto;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Services\Finanzas\EsquemaPagoService;
use ByLopez\VentasAsesor\Services\Finanzas\FinanzasMesService;
use ByLopez\VentasAsesor\Services\Finanzas\GastosService;
use ByLopez\VentasAsesor\Services\Finanzas\LecturaComprobanteFinanzasService;
use ByLopez\VentasAsesor\Services\Finanzas\SoporteFinanzasService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38 — Administracion › Finanzas del mes, Gastos y Configuracion. SOLO el administrador autorizado (identidad, no solo
 * permisos: otro rol `all` tambien recibe 403), igual que los tableros. Controlador delgado: la logica vive en los servicios.
 */
class FinanzasController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected FinanzasMesService $finanzas,
        protected GastosService $gastos,
        protected SoporteFinanzasService $soportes,
        protected EsquemaPagoService $esquemas,
    ) {}

    public function index(Request $request): View
    {
        $this->exigir();
        $mes = $this->mes($request);

        return view('ventasasesor::admin.finanzas.index', ['mes' => $mes, 'datos' => $this->finanzas->mes($mes), 'pestana' => 'finanzas']);
    }

    public function gastos(Request $request): View
    {
        $this->exigir();
        $mes = $this->mes($request);

        return view('ventasasesor::admin.finanzas.gastos', [
            'mes' => $mes,
            'datos' => $this->gastos->mes($mes),
            'categorias' => $this->gastos->categorias(true),
            'pestana' => 'gastos',
        ]);
    }

    public function configuracion(Request $request): View
    {
        $this->exigir();

        return view('ventasasesor::admin.finanzas.configuracion', [
            'mes' => $this->mes($request),
            'categorias' => $this->gastos->categorias(),
            'enUso' => $this->gastos->categoriasEnUso(),
            'fijos' => $this->gastos->gastosFijos(),
            'asesoras' => $this->esquemas->resumenAsesoras(),
            'pestana' => 'configuracion',
        ]);
    }

    public function guardarGasto(Request $request): RedirectResponse
    {
        return $this->ejecutar(function () use ($request) {
            $gasto = $this->gastos->registrar($this->actor(), $request->only([
                'clave', 'gasto_fijo_id', 'categoria_id', 'periodo', 'descripcion', 'proveedor', 'valor', 'pagado', 'fecha_pago', 'medio', 'referencia', 'nota',
            ]), $this->archivo($request));

            return $this->aGastos($gasto->periodo)->with('success', '«'.$gasto->descripcion.'» quedó registrado'.($gasto->estado === FinGasto::PAGADO ? ' y pagado.' : ' como pendiente de pago.'));
        });
    }

    public function pagarGasto(int $gasto, Request $request): RedirectResponse
    {
        return $this->ejecutar(function () use ($gasto, $request) {
            $g = $this->gastos->pagar($this->actor(), $gasto, $request->only(['fecha_pago', 'medio', 'referencia']), $this->archivo($request));

            return $this->aGastos($g->periodo)->with('success', '«'.$g->descripcion.'» quedó pagado.');
        });
    }

    public function anularGasto(int $gasto, Request $request): RedirectResponse
    {
        return $this->ejecutar(function () use ($gasto, $request) {
            $g = $this->gastos->anular($this->actor(), $gasto, $request->input('motivo'));
            $libre = $g->soporte_ruta !== null && $this->soportes->huellaActiva(ComprobanteFinancieroService::FIN_GASTO, (int) $g->id) === null;

            return $this->aGastos($g->periodo)->with('success', '«'.$g->descripcion.'» quedó anulado.'.($libre ? ' Su comprobante quedó libre para registrarlo de nuevo.' : ''));
        });
    }

    public function noAplica(int $fijo, Request $request): RedirectResponse
    {
        return $this->ejecutar(function () use ($fijo, $request) {
            $g = $this->gastos->noAplica($this->actor(), $fijo, $request->input('periodo'), $request->input('motivo'), $request->input('clave'));

            return $this->aGastos($g->periodo)->with('success', '«'.$g->descripcion.'» no aplica este mes.');
        });
    }

    public function soporteGasto(int $gasto): StreamedResponse
    {
        $this->exigir();
        $g = FinGasto::query()->findOrFail($gasto);

        return $this->soportes->descargar($g->soporte_ruta, $g->soporte_nombre, $g->soporte_mime);
    }

    /**
     * Lectura asistida del comprobante (gasto o pago a asesora): propone valor, fecha, medio y referencia, y avisa si el archivo
     * ya respalda otro movimiento (registro global). No guarda nada: el archivo se adjunta al guardar el formulario.
     */
    public function leerComprobante(Request $request, LecturaComprobanteFinanzasService $lectura): JsonResponse
    {
        if (! $this->autorizacion->esAdministradorAutorizado($this->actor())) {
            return response()->json(['mensaje' => 'Solo el administrador lee comprobantes de Finanzas.'], 403);
        }

        $archivo = $request->file('comprobante');

        if (! $archivo instanceof UploadedFile || ! $archivo->isValid()) {
            return response()->json(['mensaje' => 'Elige la foto o el PDF del comprobante.'], 422);
        }

        try {
            return response()->json($lectura->leer($this->actor(), $archivo, $request->input('ambito'), $request->input('huella')));
        } catch (FinanzasInvalidaException $e) {
            return response()->json(['mensaje' => $e->getMessage()], $e->codigo === FinanzasInvalidaException::SIN_PERMISO ? 403 : 422);
        }
    }

    public function guardarCategoria(Request $request): RedirectResponse
    {
        return $this->ejecutar(function () use ($request) {
            $c = $this->gastos->guardarCategoria($this->actor(), $request->only(['id', 'nombre', 'tipo', 'descripcion', 'presupuesto_mensual']) + ['activo' => $request->boolean('activo')]);

            return redirect()->route('admin.ventas_asesor.finanzas.configuracion')->with('success', 'Categoría «'.$c->nombre.'» guardada.');
        });
    }

    public function guardarGastoFijo(Request $request): RedirectResponse
    {
        return $this->ejecutar(function () use ($request) {
            $f = $this->gastos->guardarGastoFijo($this->actor(), $request->only([
                'id', 'categoria_id', 'nombre', 'proveedor', 'valor_estimado', 'dia_pago', 'cada_meses', 'desde', 'hasta', 'nota',
            ]) + ['activo' => $request->boolean('activo')]);

            return redirect()->route('admin.ventas_asesor.finanzas.configuracion')->with('success', 'Gasto fijo «'.$f->nombre.'» guardado.');
        });
    }

    private function exigir(): void
    {
        abort_unless($this->autorizacion->esAdministradorAutorizado($this->actor()), 403);
    }

    private function actor(): ?Admin
    {
        return auth()->guard('admin')->user();
    }

    private function mes(Request $request): MesFinanzas
    {
        return MesFinanzas::de(is_string($request->query('mes')) ? $request->query('mes') : null);
    }

    private function archivo(Request $request): ?UploadedFile
    {
        $archivo = $request->file('soporte');

        return $archivo instanceof UploadedFile ? $archivo : null;
    }

    private function aGastos(string $periodo): RedirectResponse
    {
        return redirect()->route('admin.ventas_asesor.finanzas.gastos', ['mes' => $periodo]);
    }

    private function ejecutar(callable $accion): RedirectResponse
    {
        $this->exigir();

        try {
            return $accion();
        } catch (FinanzasInvalidaException $e) {
            abort_if($e->codigo === FinanzasInvalidaException::SIN_PERMISO, 403);
            abort_if($e->codigo === FinanzasInvalidaException::NO_ENCONTRADO, 404);

            return redirect()->back()->withInput()->with('error', $e->getMessage());
        }
    }
}
