<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Enums\AlcanceVisibilidad;
use ByLopez\VentasAsesor\Exceptions\ComprobanteFinancieroException;
use ByLopez\VentasAsesor\Exceptions\OperacionCreditoInvalidaException;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Services\Credito\AjusteObligacionService;
use ByLopez\VentasAsesor\Services\Credito\AplicarCreditoService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use ByLopez\VentasAsesor\Services\Credito\ReembolsarCreditoService;
use ByLopez\VentasAsesor\Services\Credito\ReversarAplicacionCreditoService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\RespuestaErrorNoControlado;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Credito del cliente (D10 V1). Controlador delgado: la autoridad (permiso, alcance «todos», bloqueos, idempotencia, montos) es de
 * los servicios; aqui solo se valida la FORMA y se traducen los rechazos de negocio a JSON con su codigo estable.
 */
class CreditoClienteController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected CreditoClienteService $credito,
    ) {}

    /** Credito de un pedido (como origen) + su historial; y, con `?cliente=1`, el disponible del cliente y de donde proviene. */
    public function pedido(int $pedido, Request $request): JsonResponse
    {
        $admin = auth()->guard('admin')->user();

        abort_unless($this->autorizacion->puedeCredito($admin, AutorizacionVentasAsesor::PERMISO_CREDITO_VER)
            && $this->autorizacion->alcanceDeCartera($admin) === AlcanceVisibilidad::TODOS, 403);

        $cliente = DB::table('orders')->where('id', $pedido)->value('customer_id');
        abort_if($cliente === null, 404);

        return response()->json([
            'pedido' => $this->credito->dePedido($pedido),
            'movimientos' => $this->credito->movimientosDe($pedido),
            'ajustes' => $this->credito->ajustesDe($pedido),
            'cliente' => $request->boolean('cliente') ? $this->credito->delCliente((int) $cliente) : null,
        ]);
    }

    /** Credito disponible de un cliente (Nueva venta). Sin permiso de ver o sin alcance «todos» responde `visible:false`: la pantalla simplemente no lo ofrece. */
    public function cliente(int $cliente): JsonResponse
    {
        $admin = auth()->guard('admin')->user();
        $alcanceTotal = $this->autorizacion->alcanceDeCartera($admin) === AlcanceVisibilidad::TODOS;

        // 200 con `visible:false` (y no 403): el panel de Bagisto muestra un aviso por cada 403 y aqui solo significa «no se ofrece».
        if (! $alcanceTotal || ! $this->autorizacion->puedeCredito($admin, AutorizacionVentasAsesor::PERMISO_CREDITO_VER)) {
            return response()->json(['visible' => false]);
        }

        $c = $this->credito->delCliente($cliente);

        return response()->json([
            'visible' => true,
            'total_disponible' => $c['total_disponible'],
            'puede_aplicar' => $this->autorizacion->puedeCredito($admin, AutorizacionVentasAsesor::PERMISO_CREDITO_APLICAR),
            'origenes' => array_values(array_map(fn ($f) => ['order_id' => $f['order_id'], 'increment_id' => $f['increment_id'], 'disponible' => $f['disponible']],
                array_filter($c['pedidos'], fn ($f) => $f['disponible'] > 0))),
        ]);
    }

    /** Comprobante de un reembolso: disco privado, solo con permiso de ver credito + alcance «todos». Nunca hay URL publica. */
    public function comprobante(int $movimiento)
    {
        $admin = auth()->guard('admin')->user();

        abort_unless($this->autorizacion->puedeCredito($admin, AutorizacionVentasAsesor::PERMISO_CREDITO_VER)
            && $this->autorizacion->alcanceDeCartera($admin) === AlcanceVisibilidad::TODOS, 403);

        $ruta = DB::table('bylopez_va_creditos_cliente_movimientos')->where('id', $movimiento)->where('tipo', 'reembolso')->value('comprobante_ruta');
        $disco = Storage::disk((string) config('ventasasesor.comisiones.comprobantes.disco', 'private'));

        abort_if($ruta === null || ! $disco->exists($ruta), 404);

        return $disco->response($ruta, null, ['Cache-Control' => 'private, no-store', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function aplicar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'origen' => ['required', 'integer', 'min:1'], 'destino' => ['required', 'integer', 'min:1'],
            'monto' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'], 'motivo' => ['nullable', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'min:16', 'max:80'],
        ]);

        return $this->ejecutar(fn () => app(AplicarCreditoService::class)->aplicar(
            auth()->guard('admin')->user(), (int) $d['origen'], (int) $d['destino'], $d['monto'], $d['idempotency_key'], $d['motivo'] ?? null,
        ), 201);
    }

    public function reembolsar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'origen' => ['required', 'integer', 'min:1'], 'monto' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'],
            'medio' => ['required', 'string', 'max:40'], 'referencia' => ['nullable', 'string', 'max:100'], 'motivo' => ['required', 'string', 'max:500'],
            'idempotency_key' => ['required', 'string', 'min:16', 'max:80'], 'comprobante' => ['nullable', 'file', 'mimes:'.implode(',', (array) config('ventasasesor.comisiones.comprobantes.mimes')), 'max:'.(int) config('ventasasesor.comisiones.comprobantes.max_kb')],
        ]);

        // El MISMO comprobante no respalda dos movimientos de dinero, en ningun modulo (registro global de comprobantes). Las reglas
        // D10 del reembolso no cambian: esta guarda envuelve la llamada al servicio.
        $archivo = $request->file('comprobante');
        $sha = $archivo ? ComprobanteFinancieroService::huella($archivo) : null;
        $central = app(ComprobanteFinancieroService::class);
        $actor = auth()->guard('admin')->user();

        return $this->ejecutar(fn () => $this->traducirComprobante($actor, fn () => $central->conCerrojo([$sha], function () use ($d, $archivo, $sha, $central, $actor) {
            // Primero la idempotencia: un reintento del MISMO reembolso es el mismo movimiento (el servicio guarda «ree:<clave>»).
            $previo = DB::table('bylopez_va_creditos_cliente_movimientos')->where('idempotency_key', 'ree:'.trim($d['idempotency_key']))->value('id');
            $central->exigirLibre([$sha], ComprobanteFinancieroService::REEMBOLSO_CLIENTE, $actor, ['origen' => (int) $d['origen']], $previo ? 'reembolso:'.$previo : null);

            $disco = (string) config('ventasasesor.comisiones.comprobantes.disco', 'private');
            // store() genera un nombre unico: jamas sobrescribe otro comprobante.
            $ruta = $archivo?->store('ventas-asesor/credito', $disco) ?: null;

            try {
                // Reembolso y huella en la misma transaccion: si la huella no entra (otro modulo la tomo), no queda el reembolso.
                $r = DB::transaction(function () use ($d, $ruta, $sha, $central, $actor) {
                    $r = app(ReembolsarCreditoService::class)->reembolsar(
                        $actor, (int) $d['origen'], $d['monto'], $d['medio'], $d['referencia'] ?? null, $d['motivo'], $d['idempotency_key'], $ruta,
                    );

                    if (! ($r['duplicado'] ?? false)) {
                        $central->registrar($sha, ComprobanteFinancieroService::REEMBOLSO_CLIENTE, (int) $r['movimiento_id'], 'reembolso:'.$r['movimiento_id'], (int) $actor->id);
                    }

                    return $r;
                });
            } catch (Throwable $e) {
                $ruta !== null && Storage::disk($disco)->delete($ruta);

                throw $e;
            }

            // Repeticion idempotente: el movimiento ya tenia su comprobante; el archivo recien subido sobra.
            ($r['duplicado'] ?? false) && $ruta !== null && Storage::disk($disco)->delete($ruta);

            return $r;
        })), 201);
    }

    /**
     * Vista previa: ¿este comprobante (sha256 calculado en el navegador) ya respalda otro movimiento de dinero? Solo informa;
     * el reembolso vuelve a decidir con el cerrojo tomado. Lo que se muestra respeta los permisos del usuario.
     */
    public function verificarComprobante(Request $request): JsonResponse
    {
        $d = $request->validate(['huellas' => ['required', 'array', 'max:6'], 'huellas.*' => ['string', 'size:64']]);
        $central = app(ComprobanteFinancieroService::class);
        $actor = auth()->guard('admin')->user();
        $r = $central->verificar($d['huellas'], ComprobanteFinancieroService::REEMBOLSO_CLIENTE);
        $c = collect($r['coincidencias'])->where('mismo_movimiento', false)->values()->all();

        return response()->json([
            'bloquea' => $r['bloquea'],
            'mensaje' => $r['bloquea'] ? $central->mensajePara($actor, $c[0] ?? null) : null,
            'coincidencias' => $central->presentar($actor, $c),
            'puede_liberar' => $central->puedeLiberar($actor),
        ])->header('Cache-Control', 'private, no-store');
    }

    /** Traduce el rechazo del registro global al de credito (mismos contratos de respuesta del modulo). */
    protected function traducirComprobante($actor, callable $accion): mixed
    {
        try {
            return $accion();
        } catch (ComprobanteFinancieroException $e) {
            throw new OperacionCreditoInvalidaException($e->codigo, $e->getMessage(), ['coincidencias' => app(ComprobanteFinancieroService::class)->presentar($actor, $e->detalles['coincidencias'] ?? [])]);
        }
    }

    public function reversar(int $movimiento, Request $request): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'min:16', 'max:80']]);

        return $this->ejecutar(fn () => app(ReversarAplicacionCreditoService::class)->reversar(
            auth()->guard('admin')->user(), $movimiento, $d['motivo'], $d['idempotency_key'],
        ));
    }

    public function ajustar(Request $request): JsonResponse
    {
        $d = $request->validate([
            'pedido' => ['required', 'integer', 'min:1'], 'monto' => ['required', 'regex:/^\d{1,10}(\.\d{1,2})?$/'], 'causa' => ['required', 'string', 'max:40'],
            'motivo' => ['required', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'min:16', 'max:80'],
        ]);

        return $this->ejecutar(fn () => app(AjusteObligacionService::class)->condonarFlete(
            auth()->guard('admin')->user(), (int) $d['pedido'], $d['monto'], $d['causa'], $d['motivo'], $d['idempotency_key'],
        ), 201);
    }

    public function reversarAjuste(int $ajuste, Request $request): JsonResponse
    {
        $d = $request->validate(['motivo' => ['required', 'string', 'max:500'], 'idempotency_key' => ['required', 'string', 'min:16', 'max:80']]);

        return $this->ejecutar(fn () => app(AjusteObligacionService::class)->reversar(
            auth()->guard('admin')->user(), $ajuste, $d['motivo'], $d['idempotency_key'],
        ));
    }

    /** @param  Closure(): array<string, mixed>  $operacion */
    protected function ejecutar(Closure $operacion, int $estadoNuevo = 200): JsonResponse
    {
        try {
            $r = $operacion();
        } catch (OperacionCreditoInvalidaException $e) {
            return response()->json(array_filter(['codigo' => $e->codigo, 'mensaje' => $e->getMessage(), 'detalles' => $e->detalles ?: null], fn ($v) => $v !== null), $e->estadoHttp());
        } catch (Throwable $e) {
            if (RespuestaErrorNoControlado::esDelFramework($e)) {
                throw $e;
            }

            return RespuestaErrorNoControlado::json($e);
        }

        return response()->json($r, ($r['duplicado'] ?? false) ? 200 : $estadoNuevo);
    }
}
