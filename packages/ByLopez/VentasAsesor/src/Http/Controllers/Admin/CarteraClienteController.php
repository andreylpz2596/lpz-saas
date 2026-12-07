<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Enums\AlcanceVisibilidad;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException;
use ByLopez\VentasAsesor\Http\Requests\Cartera\RegistrarAbonoClienteRequest;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\AutoConfirmacionAdministrador;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarAbonoClienteService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use ByLopez\VentasAsesor\Services\Cupo\CupoCarteraClienteService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\MediosCobro;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;

/**
 * Cartera del cliente + abono general (PAG-D). Controlador delgado: la cartera sale de CarteraConsultaService y el
 * abono de RegistrarAbonoClienteService. Una sola ruta GET (`?cliente=ID`, como `pedidos?pedido=ID`) para que la
 * clave agrupadora `ventas_asesor.cartera` apunte a una ruta sin parametros (regla 3 de Config/acl.php).
 */
class CarteraClienteController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected CarteraConsultaService $consulta,
        protected RegistrarAbonoClienteService $abonos,
        protected MediosCobro $medios,
    ) {}

    public function show(Request $request): View|RedirectResponse
    {
        $admin = auth()->guard('admin')->user();

        abort_unless($this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_MODULO), 401);

        // Sin view_own ni view_all no hay cartera (tener solo la clave agrupadora no basta).
        abort_if($this->autorizacion->alcanceDeCartera($admin) === AlcanceVisibilidad::NINGUNO, 403);

        $clienteId = (int) $request->query('cliente');

        if ($clienteId < 1) {
            return redirect()->route('admin.ventas_asesor.inicio.index');
        }

        $abono = $request->query('abono');
        $ficha = $this->consulta->fichaDelCliente($clienteId, $admin, is_numeric($abono) ? (int) $abono : null);

        abort_if($ficha === null, 404);

        // D10 V1: credito del cliente. Solo se calcula y se muestra con permiso de ver y alcance «todos»; los servicios revalidan al operar.
        $alcanceTotal = $this->autorizacion->alcanceDeCartera($admin) === AlcanceVisibilidad::TODOS;
        $verCredito = $alcanceTotal && $this->autorizacion->puedeCredito($admin, AutorizacionVentasAsesor::PERMISO_CREDITO_VER);
        $credito = $verCredito && $ficha['cartera']->carteraActiva ? app(CreditoClienteService::class)->delCliente($clienteId) : null;
        $tiene = fn (string $permiso) => $alcanceTotal && $this->autorizacion->puedeCredito($admin, $permiso);

        // Doc. 35: cupo de cartera. Las cifras (autorizado, exposicion, disponible) con la hoja `cupo.ver`; el detalle por pedido solo con
        // alcance «todos»; quien/por que del cambio solo con `historial` o `autorizar_exceso`. Los botones reflejan permisos; el servidor revalida.
        $cupoPuedeVer = $this->autorizacion->puedeCupo($admin, AutorizacionVentasAsesor::PERMISO_CUPO_VER);
        $cupoPuedeHistorial = $this->autorizacion->puedeCupo($admin, AutorizacionVentasAsesor::PERMISO_CUPO_HISTORIAL);
        $cupoPuedeExceso = $this->autorizacion->puedeCupo($admin, AutorizacionVentasAsesor::PERMISO_CUPO_AUTORIZAR_EXCESO);
        $cupo = $cupoPuedeVer ? app(CupoCarteraClienteService::class)->delCliente($clienteId, $alcanceTotal) : null;

        return view('ventasasesor::admin.cartera.cliente', $ficha + [
            'cupo' => $cupo !== null && ! ($cupoPuedeHistorial || $cupoPuedeExceso) ? $cupo->sinAuditoria() : $cupo,
            'cupoBloqueoActivo' => app(CupoCarteraClienteService::class)->bloqueoActivo(),
            'cupoVerDetalle' => $alcanceTotal,
            'cupoPuedeEditar' => $this->autorizacion->puedeCupo($admin, AutorizacionVentasAsesor::PERMISO_CUPO_EDITAR),
            'cupoPuedeHistorial' => $cupoPuedeHistorial,
            'cupoPuedeExceso' => $cupoPuedeExceso,
            'credito' => $credito,
            'puedeAplicar' => $tiene(AutorizacionVentasAsesor::PERMISO_CREDITO_APLICAR),
            'puedeReembolsar' => $tiene(AutorizacionVentasAsesor::PERMISO_CREDITO_REEMBOLSAR),
            'puedeReversar' => $tiene(AutorizacionVentasAsesor::PERMISO_CREDITO_REVERSAR),
            'puedeAbonar' => $this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_CARTERA_ABONO_GENERAL),
            // Pago de UN pedido desde la lista (mismo endpoint y regla que el detalle del pedido). La lista ya viene recortada al
            // alcance del actor; RegistrarPagoService revalida alcance y saldo al registrar.
            'puedeRegistrarPago' => $this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_CARTERA_REGISTRAR),
            // Estado de cuenta de WhatsApp: con Cartera activa, para «todos» y para «ver propios» (la ficha ya exige pedidos suyos del
            // cliente; el servicio vuelve a autorizar).
            'puedeMensaje' => $ficha['cartera']->carteraActiva,
            'mediosCobro' => collect($this->medios->activos())->map(fn (array $m) => [
                'codigo' => $m['codigo'],
                'etiqueta' => $this->medios->etiqueta($m['codigo']),
                'referencia' => $m['referencia'],
                'plataforma' => $m['plataforma'],
            ])->values()->all(),
            'plataformasTransferencia' => collect($this->medios->plataformasActivas())
                ->map(fn (string $etiqueta, string $codigo) => ['codigo' => $codigo, 'etiqueta' => $etiqueta])->values()->all(),
        ]);
    }

    public function abonar(int $cliente, RegistrarAbonoClienteRequest $request): JsonResponse
    {
        $actor = auth()->guard('admin')->user();

        try {
            // Varias transferencias que juntas pagan el abono: un Pago por transferencia (mismo grupo), cada uno con su comprobante.
            if ($request->esCombinado()) {
                $combinado = $this->abonos->registrarAbonoCombinado(
                    $actor,
                    $cliente,
                    $request->validated('partes'),
                    $request->safe()->only(['fecha_pago', 'observacion']),
                    $request->validated('distribucion'),
                    (string) $request->input('idempotency_key'),
                );

                $pagos = array_map(function ($r) use ($actor) {
                    $auto = app(AutoConfirmacionAdministrador::class)->despuesDeRegistrar($actor, $r->pagoId, $r->estado, $r->duplicado);

                    return ['estado' => $auto['estado'], 'aviso_confirmacion' => $auto['aviso']] + $r->toArray();
                }, $combinado['pagos']);

                return response()->json([
                    'combinado' => true,
                    'grupo' => $combinado['grupo'],
                    'pagos' => $pagos,
                    'pago_id' => $pagos[0]['pago_id'] ?? null,
                    'confirmado' => collect($pagos)->every(fn ($p) => $p['estado'] === 'confirmado'),
                    'aviso_confirmacion' => collect($pagos)->pluck('aviso_confirmacion')->filter()->first(),
                    'duplicado' => collect($pagos)->every(fn ($p) => $p['duplicado']),
                ], 201);
            }

            $resultado = $this->abonos->registrarAbono(
                $actor,
                $cliente,
                $request->safe()->only(['monto', 'medio_cobro', 'plataforma', 'fecha_pago', 'hora_pago', 'referencia', 'observacion', 'comprobante']),
                $request->validated('distribucion'),
                (string) $request->input('idempotency_key'),
            );
        } catch (RegistroPagoInvalidoException $e) {
            return response()->json(array_filter([
                'codigo' => $e->codigo,
                'mensaje' => $e->getMessage(),
                'detalles' => $e->detalles === [] ? null : $e->detalles,
            ], fn ($v) => $v !== null), $e->estadoHttp());
        }

        // Administrador: el abono recien registrado se confirma en el acto (si no se puede, queda sin revisar con el motivo).
        $auto = app(AutoConfirmacionAdministrador::class)
            ->despuesDeRegistrar(auth()->guard('admin')->user(), $resultado->pagoId, $resultado->estado, $resultado->duplicado);

        return response()->json(
            ['estado' => $auto['estado'], 'aviso_confirmacion' => $auto['aviso']] + $resultado->toArray(),
            $resultado->duplicado ? 200 : 201,
        );
    }
}
