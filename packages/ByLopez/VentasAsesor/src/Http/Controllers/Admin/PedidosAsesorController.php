<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\Logistica\Support\AutorizacionLogistica;
use ByLopez\VentasAsesor\Enums\AlcanceVisibilidad;
use ByLopez\VentasAsesor\Http\Requests\Pedidos\ListarPedidosAsesorRequest;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Comisiones\AvanceAsesorService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use ByLopez\VentasAsesor\Services\Cupo\CupoCarteraClienteService;
use ByLopez\VentasAsesor\Services\Pedidos\ConsultaPedidosAsesorService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\MediosCobro;
use ByLopez\VentasAsesor\Support\Comisiones\MesComercial;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Webkul\User\Contracts\Admin;

/**
 * "Mis ventas / Pedidos" (OPERACION ASESOR). Una sola ruta GET:
 *  - sin `pedido`: listado filtrado y paginado en backend, acotado por alcance;
 *  - con `pedido=ID`: detalle de solo lectura, autorizado registro a registro.
 * Un unico endpoint evita una segunda ruta en la clave de agrupacion
 * `ventas_asesor.pedidos` (ver Config/acl.php, regla del redirect de login).
 */
class PedidosAsesorController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected ConsultaPedidosAsesorService $consulta,
        protected MediosCobro $medios,
        protected AutorizacionLogistica $logistica,
        protected AvanceAsesorService $avance,
    ) {}

    /** D10 V1: bloque «Saldo a favor» del pedido (solo con permiso de ver credito y alcance «todos»; los servicios revalidan al operar). */
    private function creditoDelPedido(?Admin $admin, int $pedidoId, bool $verCartera): array
    {
        $ver = $verCartera && $this->autorizacion->alcanceDeCartera($admin) === AlcanceVisibilidad::TODOS
            && $this->autorizacion->puedeCredito($admin, AutorizacionVentasAsesor::PERMISO_CREDITO_VER);

        if (! $ver) {
            return ['creditoPedido' => null];
        }

        $servicio = app(CreditoClienteService::class);
        $orden = DB::table('orders')->where('id', $pedidoId)->first(['customer_id', 'increment_id', 'base_shipping_amount']);
        $c = $servicio->dePedido($pedidoId);
        $condonado = round((float) collect($servicio->ajustesDe($pedidoId))->where('estado', 'activo')->sum('monto'), 2);
        $fichaElegibles = $orden->customer_id ? (app(CarteraConsultaService::class)->fichaDelCliente((int) $orden->customer_id, $admin)['elegibles'] ?? []) : [];
        $tiene = fn (string $permiso) => $this->autorizacion->puedeCredito($admin, $permiso);

        $puedeAjustar = $tiene(AutorizacionVentasAsesor::PERMISO_CREDITO_AJUSTAR);
        $flete = max(0.0, round((float) $orden->base_shipping_amount - $condonado, 2));
        // Sin nada que mostrar ni hacer, el bloque no aparece (el detalle no se satura).
        $visible = $c['economico'] > 0 || $c['usado'] > 0 || $c['aplicado_a_este_pedido'] > 0 || $condonado > 0 || ($puedeAjustar && $flete > 0);

        return $visible ? ['creditoPedido' => [
            'credito' => ['total_disponible' => $c['disponible'], 'pedidos' => [['order_id' => $pedidoId, 'increment_id' => (string) $orden->increment_id] + $c]],
            'elegibles' => $fichaElegibles,
            'puedeAplicar' => $tiene(AutorizacionVentasAsesor::PERMISO_CREDITO_APLICAR),
            'puedeReembolsar' => $tiene(AutorizacionVentasAsesor::PERMISO_CREDITO_REEMBOLSAR),
            'puedeReversar' => $tiene(AutorizacionVentasAsesor::PERMISO_CREDITO_REVERSAR),
            'puedeAjustar' => $puedeAjustar,
            'pedidoFlete' => $flete,
        ]] : ['creditoPedido' => null];
    }

    /**
     * Despacho V1: lo que el usuario puede hacer sobre el envio desde esta pantalla. Solo decide que botones se ofrecen;
     * la autorizacion real la repite el servicio de Logistica en cada operacion.
     *
     * @return array{puedeDespachar: bool, puedeVerEnvio: bool}
     */
    private function permisosDeEnvio(?Admin $admin): array
    {
        return [
            'puedeDespachar' => $this->logistica->tienePermiso($admin, AutorizacionLogistica::PERMISO_DESPACHAR),
            'puedeVerEnvio' => $this->logistica->tienePermiso($admin, AutorizacionLogistica::PERMISO_DESPACHOS),
        ];
    }

    /**
     * «Tu avance del mes»: solo para quien ES una asesora con perfil (siempre SUS cifras: nunca las de todas las asesoras, ni siquiera
     * con `view_all`). La estimacion de comision y el acceso a «Mis comisiones» exigen ademas `comisiones.view_own`.
     *
     * @return array{avance: ?array<string, mixed>, verEstimacion: bool, urlMisComisiones: ?string}
     */
    private function tarjetaDeAvance(?Admin $admin): array
    {
        $sinTarjeta = ['avance' => null, 'verEstimacion' => false, 'urlMisComisiones' => null];

        if ($admin === null || ! DB::table('bylopez_va_asesores')->where('admin_id', (int) $admin->id)->exists()) {
            return $sinTarjeta;
        }

        $verComisiones = $this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_COMISIONES_VER_PROPIAS);

        return [
            'avance' => $this->avance->deAsesor((int) $admin->id, MesComercial::calendario((int) $admin->id)->clave(now())),
            'verEstimacion' => $verComisiones,
            'urlMisComisiones' => $verComisiones ? route('admin.ventas_asesor.comisiones.mias') : null,
        ];
    }

    public function index(ListarPedidosAsesorRequest $request): View
    {
        $admin = auth()->guard('admin')->user();

        abort_unless($this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_MODULO), 401);

        $alcance = $this->autorizacion->alcanceDeVisibilidad($admin);

        // Sin view_own ni view_all no hay listado (tener solo la clave de agrupacion no basta).
        abort_if($alcance === AlcanceVisibilidad::NINGUNO, 403);

        $verTodos = $alcance === AlcanceVisibilidad::TODOS;

        if ($request->filled('pedido')) {
            $detalle = $this->consulta->detalle((int) $request->input('pedido'));

            abort_if($detalle === null, 404);

            // RA-6: sin atribucion valida y sin view_all → denegado; view_own → solo lo suyo.
            abort_unless($this->autorizacion->puedeVerRegistroDe($admin, $detalle['advisor_id']), 403);

            // PAG-C: el bloque Pago / Cartera lo ve quien tenga alcance de cartera sobre ESTE pedido; el boton
            // solo se ofrece con `cartera.registrar` (la autoridad real es RegistrarPagoService).
            $verCartera = $this->autorizacion->puedeVerCarteraDe($admin, $detalle['advisor_id']);

            return view('ventasasesor::admin.pedidos.detalle', $detalle + $this->permisosDeEnvio($admin) + [
                'verCartera' => $verCartera,
                // «Cambiar envío» tras despachar: permiso de corregir guías + alcance sobre el pedido. Hasta cuándo, lo dice la ventana.
                'puedeCambiarEnvio' => app(\ByLopez\Logistica\Services\Guias\CambiarEnvioService::class)->puedeCambiar($admin, (int) $detalle['pedido']->id),
                // Pagos registrados de este pedido (medio, plataforma, referencia, estado y comprobantes); solo lectura y con el alcance de Cartera.
                'pagosPedido' => $verCartera ? app(\ByLopez\VentasAsesor\Services\Cartera\BandejaPagosService::class)->delPedido($admin, (int) $detalle['pedido']->id) : [],
                // C6: «¿donde esta el dinero?» (custodia / conciliado); solo lectura, por la misma regla de alcance que Cartera.
                'caja' => $verCartera ? (app(\ByLopez\VentasAsesor\Services\Cartera\CajaPedidoService::class)->dePedidos([(int) $detalle['pedido']->id])[(int) $detalle['pedido']->id] ?? null) : null,
                'puedeRegistrarPago' => $verCartera
                    && $this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_CARTERA_REGISTRAR),
                'verTodos' => $verTodos,
            ] + $this->mediosDePago() + $this->creditoDelPedido($admin, (int) $detalle['pedido']->id, $verCartera) + [
                'volver' => route('admin.ventas_asesor.pedidos.index', $request->except(['pedido'])),
            ]);
        }

        $filtros = $request->filtros();
        $pedidos = $this->consulta->listar($alcance, $admin, $filtros, (int) $request->input('page', 1))->withQueryString();

        // Doc. 35: alerta de cupo (cerca del limite, agotado, excedido, bloqueado) junto al cliente de cada fila. Solo con la hoja
        // `cartera.cupo.ver`; un lote por pagina (una llamada a Cartera para todos los clientes de la pagina), y solo clientes CON cupo.
        $alertasCupo = $this->autorizacion->puedeCupo($admin, AutorizacionVentasAsesor::PERMISO_CUPO_VER)
            ? app(CupoCarteraClienteService::class)->alertasDeClientes(collect($pedidos->items())->pluck('customer_id')->filter()->all())
            : [];

        return view('ventasasesor::admin.pedidos.index', $this->permisosDeEnvio($admin) + $this->tarjetaDeAvance($admin) + [
            'pedidos' => $pedidos,
            'alertasCupo' => $alertasCupo,
            'filtros' => $filtros,
            'indicadores' => $this->consulta->indicadores($alcance, $admin),
            'metodosEntrega' => $this->consulta->metodosEntrega($alcance, $admin),
            'asesores' => $verTodos ? $this->consulta->asesoresConPedidos() : [],
            'verTodos' => $verTodos,
        ] + $this->pagoDesdeListado($admin, $pedidos->items()));
    }

    /**
     * Medios de cobro y plataformas activas para el modal «Registrar pago» (detalle y listado).
     *
     * @return array{mediosCobro: list<array<string, mixed>>, plataformasTransferencia: list<array{codigo: string, etiqueta: string}>}
     */
    private function mediosDePago(): array
    {
        return [
            'mediosCobro' => collect($this->medios->activos())->map(fn (array $m) => [
                'codigo' => $m['codigo'],
                'etiqueta' => $this->medios->etiqueta($m['codigo']),
                'referencia' => $m['referencia'],
                'plataforma' => $m['plataforma'],
            ])->values()->all(),
            'plataformasTransferencia' => collect($this->medios->plataformasActivas())
                ->map(fn (string $etiqueta, string $codigo) => ['codigo' => $codigo, 'etiqueta' => $etiqueta])->values()->all(),
        ];
    }

    /**
     * Boton «Registrar pago» en cada fila/tarjeta del listado: solo con `cartera.registrar`, alcance de Cartera sobre ESE pedido
     * y un pedido cobrable (en Cartera, sin revision y con saldo). Solo decide que botones se ofrecen; la autoridad es
     * RegistrarPagoService, que valida todo de nuevo.
     *
     * @param  list<object>  $filas
     * @return array<string, mixed>
     */
    private function pagoDesdeListado(?Admin $admin, array $filas): array
    {
        if (! $this->autorizacion->tienePermiso($admin, AutorizacionVentasAsesor::PERMISO_CARTERA_REGISTRAR)) {
            return ['cobrables' => []];
        }

        $cobrables = [];

        foreach ($filas as $fila) {
            $asesor = $fila->advisor_id === null ? null : (int) $fila->advisor_id;

            if (($fila->cobrable ?? false) && $this->autorizacion->puedeVerCarteraDe($admin, $asesor)) {
                $cobrables[(int) $fila->id] = true;
            }
        }

        return ['cobrables' => $cobrables] + ($cobrables === [] ? [] : $this->mediosDePago());
    }
}
