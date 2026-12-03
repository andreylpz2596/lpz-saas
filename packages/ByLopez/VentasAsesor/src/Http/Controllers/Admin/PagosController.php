<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException;
use ByLopez\VentasAsesor\Http\Requests\Cartera\RegistrarPagoRequest;
use ByLopez\VentasAsesor\Models\PagoEvento;
use ByLopez\Logistica\Support\Moneda;
use ByLopez\VentasAsesor\Services\Cartera\AutoConfirmacionAdministrador;
use ByLopez\VentasAsesor\Services\Cartera\DetectorPagoDuplicadoService;
use ByLopez\VentasAsesor\Services\Cartera\LecturaComprobantePagoService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\AlcanceDePagos;
use ByLopez\VentasAsesor\Support\Cartera\RespuestaErrorNoControlado;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Pagos / Cartera (PAG-C). Controlador delgado: toda la logica (autorizacion, bloqueo, saldo, idempotencia)
 * vive en RegistrarPagoService. Aqui solo se traduce el resultado o el rechazo a JSON.
 */
class PagosController extends Controller
{
    public function __construct(
        protected RegistrarPagoService $registrar,
        protected AutoConfirmacionAdministrador $autoConfirmacion,
    ) {}

    /** @param  bool  $enLinea  true = mostrarlo en el navegador (solo imagen o PDF, p. ej. en otra pestaña o como miniatura); false = descargar. */
    public function comprobante(int $pago, int $evento, bool $enLinea = false)
    {
        abort_unless(app(AlcanceDePagos::class)->incluye(auth()->guard('admin')->user(), $pago), 404);
        $evidencia = PagoEvento::query()->where('pago_id', $pago)->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->findOrFail($evento);
        $ruta = $evidencia->datos['ruta'] ?? '';
        abort_unless(str_starts_with($ruta, 'ventas-asesor/pagos/') && ! str_contains($ruta, '..') && Storage::disk('private')->exists($ruta), 404);

        $nombre = $evidencia->datos['nombre'] ?? 'comprobante';
        $cabeceras = ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store'];

        // El tipo se toma del contenido guardado (se valido al subirlo): solo imagen o PDF se muestran; lo demas se descarga.
        $mime = (string) Storage::disk('private')->mimeType($ruta);

        if ($enLinea && in_array($mime, ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'], true)) {
            return Storage::disk('private')->response($ruta, $nombre, $cabeceras + ['Content-Type' => $mime], 'inline');
        }

        return Storage::disk('private')->download($ruta, $nombre, $cabeceras);
    }

    /**
     * Vista previa de duplicados para el formulario (al adjuntar/pegar el comprobante, al terminar de leerlo y al salir de la
     * referencia o cambiar monto/fecha/plataforma). Solo informa: el registro vuelve a decidir con el cerrojo tomado.
     * `huellas` = sha256 calculados en el navegador sobre el archivo ORIGINAL (el mismo que se adjunta al registrar).
     */
    public function duplicados(Request $request, DetectorPagoDuplicadoService $detector): JsonResponse
    {
        $d = $request->validate([
            'medio' => ['nullable', 'string', 'max:40'], 'plataforma' => ['nullable', 'string', 'max:30'], 'referencia' => ['nullable', 'string', 'max:100'],
            'monto' => ['nullable', 'string', 'max:20'], 'fecha' => ['nullable', 'date_format:Y-m-d'],
            'huellas' => ['nullable', 'array', 'max:6'], 'huellas.*' => ['nullable', 'string', 'size:64'],
            'pedido_id' => ['nullable', 'integer', 'min:1'], 'cliente_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $actor = auth()->guard('admin')->user();
        $autorizacion = app(AutorizacionVentasAsesor::class);
        abort_unless($autorizacion->tienePermiso($actor, AutorizacionVentasAsesor::PERMISO_CARTERA_REGISTRAR)
            || $autorizacion->tienePermiso($actor, AutorizacionVentasAsesor::PERMISO_CARTERA_ABONO_GENERAL), 403);

        $cliente = $d['cliente_id'] ?? (isset($d['pedido_id']) ? DB::table('orders')->where('id', $d['pedido_id'])->value('customer_id') : null);

        $r = $detector->detectar([
            'medio' => $d['medio'] ?? null, 'plataforma' => $d['plataforma'] ?? null, 'referencia' => $d['referencia'] ?? null,
            'monto' => $d['monto'] ?? null, 'fecha' => $d['fecha'] ?? null, 'huellas' => $d['huellas'] ?? [], 'cliente_id' => $cliente,
        ]);

        // La deteccion es global; lo que se MUESTRA respeta permisos: detalle y enlaces solo de lo que el usuario puede ver.
        $r['mensaje'] = $detector->mensajePara($actor, $r, $d['referencia'] ?? null);
        $r['coincidencias'] = array_map(fn ($c) => isset($c['pago_id']) && ($c['visible'] ?? false) ? array_merge($c, [
            'monto_formateado' => Moneda::formatear($c['monto']),
            'url_pago' => route('admin.ventas_asesor.cartera.index', ['pago' => $c['pago_id']]),
            'pedidos' => array_map(fn ($p) => $p + ['url' => route('admin.ventas_asesor.pedidos.index', ['pedido' => $p['id']])], $c['pedidos']),
        ]) : $c, $detector->presentar($actor, $r['coincidencias']));
        $r['puede_liberar'] = app(\ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService::class)->puedeLiberar($actor);

        return response()->json($r)->header('Cache-Control', 'private, no-store');
    }

    /**
     * Lectura asistida del comprobante (borrador para autocompletar). NO guarda el archivo ni registra nada: el adjunto viaja despues
     * con el pago, por el mismo campo de siempre. Ver LecturaComprobantePagoService.
     */
    public function leerComprobante(int $pedido, Request $request, LecturaComprobantePagoService $lectura): JsonResponse
    {
        $request->validate(['comprobante' => ['required', 'file', 'max:10240']]);

        try {
            return response()->json($lectura->leer(auth()->guard('admin')->user(), $pedido, $request->file('comprobante')))
                ->header('Cache-Control', 'private, no-store');
        } catch (RegistroPagoInvalidoException $e) {
            return response()->json(['codigo' => $e->codigo, 'mensaje' => $e->getMessage()], $e->estadoHttp());
        } catch (Throwable $e) {
            if (RespuestaErrorNoControlado::esDelFramework($e)) {
                throw $e;
            }

            return RespuestaErrorNoControlado::json($e);
        }
    }

    public function store(int $pedido, RegistrarPagoRequest $request): JsonResponse
    {
        try {
            if ($request->esCombinado()) {
                $combinado = $this->registrar->registrarCombinado(
                    auth()->guard('admin')->user(),
                    $pedido,
                    $request->validated('partes'),
                    $request->safe()->only(['fecha_pago', 'observacion']),
                    (string) $request->input('idempotency_key'),
                );

                $ultimo = end($combinado['pagos']);
                $actor = auth()->guard('admin')->user();
                $pagos = array_map(fn ($r) => $this->conAutoConfirmacion($actor, $r->toArray()), $combinado['pagos']);

                return response()->json([
                    'combinado' => true,
                    'grupo' => $combinado['grupo'],
                    'pagos' => $pagos,
                    'confirmado' => collect($pagos)->every(fn ($p) => $p['estado'] === 'confirmado'),
                    'aviso_confirmacion' => collect($pagos)->pluck('aviso_confirmacion')->filter()->first(),
                    'duplicado' => collect($combinado['pagos'])->every(fn ($r) => $r->duplicado),
                    'saldo' => $ultimo->toArray()['saldo'] ?? null,
                ], 201);
            }

            $resultado = $this->registrar->registrar(
                auth()->guard('admin')->user(),
                $pedido,
                $request->safe()->only(['monto', 'medio_cobro', 'plataforma', 'fecha_pago', 'hora_pago', 'referencia', 'observacion', 'comprobante']),
                (string) $request->input('idempotency_key'),
            );
        } catch (RegistroPagoInvalidoException $e) {
            return response()->json(array_filter([
                'codigo' => $e->codigo,
                'mensaje' => $e->getMessage(),
                'detalles' => $e->detalles === [] ? null : $e->detalles,
            ], fn ($v) => $v !== null), $e->estadoHttp());
        } catch (Throwable $e) {
            if (RespuestaErrorNoControlado::esDelFramework($e)) {
                throw $e;
            }

            return RespuestaErrorNoControlado::json($e);
        }

        $datos = $this->conAutoConfirmacion(auth()->guard('admin')->user(), $resultado->toArray());

        return response()->json($datos + ['confirmado' => $datos['estado'] === 'confirmado'], $resultado->duplicado ? 200 : 201);
    }

    /** Administrador: el pago recien registrado se confirma en el acto (si no se puede, queda sin revisar con el motivo). */
    protected function conAutoConfirmacion($actor, array $pago): array
    {
        $r = $this->autoConfirmacion->despuesDeRegistrar($actor, (int) $pago['pago_id'], (string) $pago['estado'], (bool) $pago['duplicado']);

        return ['estado' => $r['estado'], 'aviso_confirmacion' => $r['aviso']] + $pago;
    }
}
