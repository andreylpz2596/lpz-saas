<?php

namespace ByLopez\Logistica\Http\Controllers\Admin;

use ByLopez\Logistica\Services\Conciliacion99\Acceso99;
use ByLopez\Logistica\Services\Conciliacion99\Clasificador99;
use ByLopez\Logistica\Services\Conciliacion99\Conciliacion99Exception;
use ByLopez\Logistica\Services\Conciliacion99\Cortes99Service;
use ByLopez\Logistica\Services\Conciliacion99\Diferencias99Service;
use ByLopez\Logistica\Services\Conciliacion99\Formato99;
use ByLopez\Logistica\Services\Conciliacion99\Panel99Service;
use ByLopez\Logistica\Services\Conciliacion99\Propuestas99Service;
use ByLopez\Logistica\Services\Conciliacion99\Retiros99Service;
use ByLopez\Logistica\Services\Conciliacion99\Tolerancias99Service;
use ByLopez\Logistica\Services\Conciliacion99\Vinculos99Service;
use ByLopez\Logistica\Support\ConflictoDeConcurrencia;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Logística › Cuentas de transportadoras › 99 Envíos (Cargues doc 21 §7). Página servida en el servidor con seis pestañas y paneles
 * laterales por parámetro (`revisar`, `retiro`, `corte`, `previa`): funciona igual en escritorio y móvil, sin estado en el navegador.
 * Capa delgada: cada servicio valida de nuevo al administrador, bloquea filas y reevalúa antes de escribir.
 */
class Conciliacion99Controller extends Controller
{
    public const TABS = ['resumen', 'guias', 'movimientos', 'retiros', 'cortes', 'diferencias'];

    public const INCIDENCIAS = ['diferencias', 'por_justificar', 'sin_pedido', 'sin_entrega', 'sin_acreditacion', 'devolucion_reportada', 'acreditacion_ambigua', 'guia_ambigua', 'origen_distinto', 'fuera_de_cartera', 'cobro_insuficiente'];

    public function __construct(
        protected Acceso99 $acceso,
        protected Panel99Service $panel,
        protected Propuestas99Service $propuestas,
        protected Retiros99Service $retiros,
        protected Cortes99Service $cortes,
        protected Tolerancias99Service $tolerancias,
        protected Clasificador99 $clasificador,
        protected Diferencias99Service $diferencias,
        protected Vinculos99Service $vinculos,
    ) {}

    public function index(Request $request): View
    {
        $actor = auth()->guard('admin')->user();
        abort_unless($this->acceso->puedeVer($actor), 403);

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'resumen';
        $pagina = max(1, (int) $request->query('page', 1));
        $filtros = $request->only(['pedido', 'guia', 'cliente', 'transportadora', 'asesor', 'desde', 'hasta', 'estado', 'corte', 'solo_diferencia', 'concepto', 'vista', 'incidencia']);

        try {
            $cuenta = $this->retiros->cuenta();
        } catch (Conciliacion99Exception) {
            $cuenta = null;
        }

        $datos = [
            'tab' => $tab, 'filtros' => $filtros, 'cuenta' => $cuenta, 'admin' => $this->acceso->esAdministrador($actor),
            'cortesLista' => DB::table('bylopez_lg_99_cortes')->orderByDesc('desde')->get(['id', 'consecutivo', 'desde', 'hasta', 'estado']),
        ];

        if ($cuenta !== null) {
            $datos['indicadores'] = $this->panel->indicadores();
        }

        switch ($tab) {
            case 'resumen':
                $datos['saldoExtracto'] = $this->panel->saldoExtracto();
                $datos['tolerancia'] = $this->tolerancias->actual(Formato99::PROVEEDOR);
                $datos['ultimoCorte'] = DB::table('bylopez_lg_99_cortes')->whereNotNull('disponible_reportado')->orderByDesc('hasta')->first();
                break;

            case 'guias':
            case 'diferencias':
                if ($tab === 'diferencias' && ! in_array($filtros['estado'] ?? null, self::INCIDENCIAS, true)) {
                    $filtros['estado'] = 'diferencias';
                    $datos['filtros'] = $filtros;
                }

                if ($tab === 'diferencias' && ($filtros['incidencia'] ?? null) === 'por_acreditar') {
                    $datos['porAcreditar'] = $this->panel->porAcreditar();
                }

                $datos['guias'] = $this->panel->guias($filtros, $pagina);
                $datos['situacionesFila'] = $datos['guias']['filas']->count() ? $this->panel->situaciones($datos['guias']['filas']->pluck('order_id')->filter()->map(fn ($v) => (int) $v)->unique()->values()->all()) : [];

                if ($id = (int) $request->query('revisar')) {
                    $datos['revision'] = $this->revision($id);
                }

                if ($request->filled('previa')) {
                    $ids = array_values(array_filter(array_map('intval', (array) $request->query('ids', []))));
                    $datos['previa'] = $ids === [] ? ['filas' => [], 'total' => '0.00', 'aprobables' => 0, 'excluidas' => 0] : $this->propuestas->vistaPrevia($ids, true);
                    $datos['previaIds'] = $ids;
                }
                break;

            case 'movimientos':
                $datos['movimientos'] = $this->panel->movimientos($filtros, $pagina);
                break;

            case 'retiros':
                $datos['retirosLista'] = $this->panel->retiros($filtros);
                $datos['partidas'] = $cuenta && ($filtros['vista'] ?? null) === 'custodia' ? $this->retiros->recaudosAbiertos() : null;

                if ($id = (int) $request->query('retiro')) {
                    $datos['retiro'] = DB::table('bylopez_lg_99_retiros')->where('id', $id)->first();

                    if ($datos['retiro'] !== null) {
                        $datos['retiroEventos'] = DB::table('bylopez_lg_99_retiro_eventos')->where('retiro_id', $id)->orderByDesc('id')->get();
                        $datos['retiroSalida'] = $datos['retiro']->movimiento_id ? DB::table('bylopez_lg_99_movimientos')->where('id', $datos['retiro']->movimiento_id)->first() : null;
                        $datos['retiroLiquidaciones'] = $this->retiros->distribuciones($id);
                        $datos['recaudos'] = $cuenta ? $this->retiros->recaudosAbiertos() : [];
                        $datos['fifo'] = $request->boolean('fifo') ? $this->retiros->sugerirFifo($id) : null;
                    }
                }
                break;

            case 'cortes':
                $datos['cortesTabla'] = $this->panel->cortes();
                $datos['reemplazados'] = DB::table('bylopez_lg_99_cortes')->whereNotNull('reemplaza_a_id')->pluck('reemplaza_a_id')->map(fn ($v) => (int) $v)->all();
                $datos['sucursal'] = config('logistica.conciliacion_99.sucursal');

                if ($id = (int) $request->query('corte')) {
                    $datos['corte'] = DB::table('bylopez_lg_99_cortes')->where('id', $id)->first();
                    $datos['corteEventos'] = DB::table('bylopez_lg_99_corte_eventos')->where('corte_id', $id)->orderByDesc('id')->get();
                }
                break;
        }

        return view('logistica::admin.conciliacion99.index', $datos);
    }

    public function aprobar(int $cartera, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($cartera, $request) {
            $r = $this->propuestas->aprobar($this->actor(), $cartera, $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.aprobada', ['id' => $r['pago_id']]);
        }, ['tab' => $request->input('tab', 'guias')]);
    }

    public function aprobarLote(Request $request): RedirectResponse
    {
        return $this->operar(function () use ($request) {
            $r = $this->propuestas->aprobarLote($this->actor(), (array) $request->input('ids', []));

            return trans('logistica::conciliacion99.ok.lote', ['a' => count($r['aprobadas']), 'o' => count($r['omitidas'])]);
        }, ['tab' => 'guias', 'estado' => 'pendiente']);
    }

    public function descartar(int $cartera, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($cartera, $request) {
            $this->propuestas->descartar($this->actor(), $cartera, $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.descartada');
        }, ['tab' => $request->input('tab', 'guias'), 'revisar' => $cartera]);
    }

    public function reabrir(int $cartera, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($cartera, $request) {
            $this->propuestas->reabrir($this->actor(), $cartera, $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.reabierta');
        }, ['tab' => $request->input('tab', 'guias'), 'revisar' => $cartera]);
    }

    public function recepcion(int $retiro, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($retiro, $request) {
            $this->retiros->registrarRecepcion($this->actor(), $retiro, $request->only(['valor', 'fecha', 'referencia_banco', 'motivo']), $request->file('comprobante'));

            return trans('logistica::conciliacion99.ok.recepcion');
        }, ['tab' => 'retiros', 'retiro' => $retiro]);
    }

    public function reverso(int $retiro, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($retiro, $request) {
            $this->retiros->reversarRecepcion($this->actor(), $retiro, $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.reverso');
        }, ['tab' => 'retiros', 'retiro' => $retiro]);
    }

    public function distribuir(int $retiro, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($retiro, $request) {
            $r = $this->retiros->distribuir($this->actor(), $retiro, (array) $request->input('movimientos', []), $request->only(['importe', 'motivo', 'incluir_comision']));

            return trans('logistica::conciliacion99.ok.distribuido', ['n' => $r['consecutivo'], 'resto' => $r['sin_distribuir']]);
        }, ['tab' => 'retiros', 'retiro' => $retiro]);
    }

    public function reversarDistribucion(int $retiro, int $distribucion, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($distribucion, $request) {
            $r = $this->retiros->reversarDistribucion($this->actor(), $distribucion, $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.distribucion_reversada', ['resto' => $r['sin_distribuir']]);
        }, ['tab' => 'retiros', 'retiro' => $retiro]);
    }

    public function justificar(int $cartera, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($cartera, $request) {
            $this->diferencias->justificar($this->actor(), $cartera, $request->only(['categoria', 'motivo', 'evidencia']));

            return trans('logistica::conciliacion99.ok.justificada');
        }, ['tab' => $request->input('tab', 'guias'), 'revisar' => $cartera]);
    }

    public function reversarJustificacion(int $cartera, int $diferencia, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($diferencia, $request) {
            $this->diferencias->reversar($this->actor(), $diferencia, $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.justificacion_reversada');
        }, ['tab' => $request->input('tab', 'guias'), 'revisar' => $cartera]);
    }

    public function vincular(int $cartera, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($cartera, $request) {
            $c = $this->vinculos->vincular($this->actor(), $cartera, $request->input('guia'), $request->input('motivo'), $request->input('evidencia'));

            return trans('logistica::conciliacion99.ok.vinculada', ['c' => trans('logistica::conciliacion99.clasificaciones.'.$c)]);
        }, ['tab' => $request->input('tab', 'guias'), 'revisar' => $cartera]);
    }

    public function desvincular(int $cartera, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($cartera, $request) {
            $this->vinculos->desvincular($this->actor(), $cartera, $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.desvinculada');
        }, ['tab' => $request->input('tab', 'guias'), 'revisar' => $cartera]);
    }

    public function comprobante(int $retiro): BinaryFileResponse
    {
        abort_unless($this->acceso->puedeVer(auth()->guard('admin')->user()), 403);
        $r = DB::table('bylopez_lg_99_retiros')->where('id', $retiro)->first();
        $ruta = $r ? $this->retiros->contenidoComprobante($r) : null;
        abort_if($ruta === null, 404);

        return response()->file($ruta, ['Content-Disposition' => 'inline; filename="comprobante-retiro-'.$retiro.'.'.pathinfo($ruta, PATHINFO_EXTENSION).'"', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function crearCorte(Request $request): RedirectResponse
    {
        $id = null;

        return $this->operar(function () use ($request, &$id) {
            $c = $this->cortes->crear($this->actor(), $request->only(['sucursal', 'desde', 'hasta', 'saldo_inicial', 'disponible_reportado', 'notas', 'reemplaza_a_id']));
            $id = (int) $c->id;

            return trans('logistica::conciliacion99.ok.corte', ['n' => $c->consecutivo]);
        }, fn () => ['tab' => 'cortes'] + ($id ? ['corte' => $id] : []));
    }

    public function recalcularCorte(int $corte, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($corte, $request) {
            $cambios = array_filter($request->only(['saldo_inicial', 'disponible_reportado', 'motivo']), fn ($v) => $v !== null && $v !== '');
            $c = $this->cortes->recalcular($this->actor(), $corte, $cambios);

            return trans('logistica::conciliacion99.ok.corte', ['n' => $c->consecutivo]);
        }, ['tab' => 'cortes', 'corte' => $corte]);
    }

    public function estadoCorte(int $corte, Request $request): RedirectResponse
    {
        return $this->operar(function () use ($corte, $request) {
            $this->cortes->cambiarEstado($this->actor(), $corte, (string) $request->input('estado'), $request->input('motivo'));

            return trans('logistica::conciliacion99.ok.estado');
        }, ['tab' => 'cortes', 'corte' => $corte]);
    }

    public function tolerancia(Request $request): RedirectResponse
    {
        return $this->operar(function () use ($request) {
            $this->tolerancias->actualizar($this->actor(), Formato99::PROVEEDOR, $request->only(['pesos', 'porcentaje', 'lote_permitido', 'motivo']) + ['lote_permitido' => $request->boolean('lote_permitido')]);
            $this->clasificador->reclasificarTodo();

            return trans('logistica::conciliacion99.ok.tolerancia');
        }, ['tab' => 'resumen']);
    }

    public function reclasificar(): RedirectResponse
    {
        return $this->operar(function () {
            $this->acceso->exigirAdministrador($this->actor());

            return trans('logistica::conciliacion99.ok.reclasificado', ['n' => $this->clasificador->reclasificarTodo()]);
        }, ['tab' => 'guias']);
    }

    /** Detalle de una guía de la cartera de 99 con la vista previa de su aprobación (no escribe). */
    protected function revision(int $id): ?array
    {
        $c = DB::table('bylopez_lg_99_cartera as c')->leftJoin('orders as o', 'o.id', '=', 'c.order_id')->where('c.id', $id)->first(['c.*', 'o.increment_id']);

        if ($c === null) {
            return null;
        }

        return ['fila' => $c, 'evaluacion' => $c->propuesta_estado === 'aprobada' ? null : $this->clasificador->evaluar($c),
            'previa' => $this->propuestas->vistaPrevia([$id], false)['filas'][0] ?? null, 'desglose' => $this->panel->desglose($c),
            'pendienteJustificar' => $this->diferencias->pendiente($c), 'vinculos' => $this->vinculos->historial($id)];
    }

    protected function actor()
    {
        return auth()->guard('admin')->user();
    }

    /** @param  array<string,mixed>|Closure  $volver */
    protected function operar(Closure $operacion, array|Closure $volver): RedirectResponse
    {
        try {
            $mensaje = $operacion();
            $params = $volver instanceof Closure ? $volver() : $volver;

            return redirect()->route('admin.logistica.conciliacion99.index', $params)->with('success', $mensaje);
        } catch (Conciliacion99Exception $e) {
            $params = $volver instanceof Closure ? $volver() : $volver;

            return redirect()->route('admin.logistica.conciliacion99.index', $params)->with('error', $e->getMessage())->withInput();
        } catch (Throwable $e) {
            $ref = (string) Str::uuid();
            Log::error('bylopez.conciliacion99.no_controlada', ['referencia' => $ref, 'excepcion' => $e::class, 'mensaje' => $e->getMessage(),
                'ruta' => request()->method().' '.request()->path(), 'actor_admin_id' => auth()->guard('admin')->id(), 'traza' => $e->getTraceAsString()]);
            $params = $volver instanceof Closure ? $volver() : $volver;
            $mensaje = ConflictoDeConcurrencia::es($e) ? trans('logistica::app.errores.operacion_concurrente') : trans('logistica::conciliacion99.error_inesperado', ['ref' => $ref]);

            return redirect()->route('admin.logistica.conciliacion99.index', $params)->with('error', $mensaje)->withInput();
        }
    }
}
