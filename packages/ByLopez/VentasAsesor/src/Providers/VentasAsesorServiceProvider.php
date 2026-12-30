<?php

namespace ByLopez\VentasAsesor\Providers;

use Bagisto\Pickup\Listeners\Shipment as PickupShipmentListener;
use ByLopez\Logistica\Contracts\AccesoGuiaPedido;
use ByLopez\Logistica\Contracts\DomiciliarioElegidoEnCarrito;
use ByLopez\Logistica\Contracts\PagosPendientesDeConfirmar;
use ByLopez\Logistica\Contracts\ResuelveMunicipio;
use ByLopez\Logistica\Contracts\SugiereRecaudo;
use ByLopez\VentasAsesor\Console\Commands\DiagnosticoCostosVentaCommand;
use ByLopez\VentasAsesor\Console\Commands\EvaluarComisionesCommand;
use ByLopez\VentasAsesor\Console\Commands\GeoImportarDivipolaCommand;
use ByLopez\VentasAsesor\Console\Commands\IndexarTelefonosClientesCommand;
use ByLopez\VentasAsesor\Console\Commands\NormalizarSkuCommand;
use ByLopez\VentasAsesor\Console\Commands\ProgramarReglaComisionCommand;
use ByLopez\VentasAsesor\Console\Commands\ReconciliarAtribucionesCommand;
use ByLopez\VentasAsesor\Console\Commands\RolClienteFrecuenteCommand;
use ByLopez\VentasAsesor\Console\Commands\VencerEdicionesPedidoCommand;
use ByLopez\VentasAsesor\Contracts\CalendarioLaboral;
use ByLopez\VentasAsesor\Contracts\NormalizadorTelefono;
use ByLopez\VentasAsesor\Listeners\Correo\CustomerConDestinatarioVerificado;
use ByLopez\VentasAsesor\Listeners\Correo\InvoiceConDestinatarioVerificado;
use ByLopez\VentasAsesor\Listeners\Correo\OrderConDestinatarioVerificado;
use ByLopez\VentasAsesor\Listeners\Correo\PickupShipmentConDestinatarioVerificado;
use ByLopez\VentasAsesor\Listeners\Correo\RefundConDestinatarioVerificado;
use ByLopez\VentasAsesor\Listeners\Correo\ShipmentConDestinatarioVerificado;
use ByLopez\VentasAsesor\Services\Comisiones\ReevaluacionComisionesService;
use ByLopez\VentasAsesor\Support\Calendario\CalendarioLaboralConfigurable;
use ByLopez\VentasAsesor\Support\ClasificadorOrigenPedido;
use ByLopez\VentasAsesor\Support\ContextoComercialDePeticion;
use ByLopez\VentasAsesor\Support\ContextoPrecioComercial;
use ByLopez\VentasAsesor\Support\CustomerRepositoryConContextoComercial;
use ByLopez\VentasAsesor\Support\Logistica\AccesoGuiaDelAsesor;
use ByLopez\VentasAsesor\Support\Logistica\DomiciliarioDesdeBorrador;
use ByLopez\VentasAsesor\Support\Logistica\MunicipioDesdeCatalogo;
use ByLopez\VentasAsesor\Support\Logistica\PagosPendientesDesdeCartera;
use ByLopez\VentasAsesor\Support\Logistica\SugiereRecaudoDesdeCartera;
use ByLopez\VentasAsesor\Support\Telefono\NormalizadorTelefonoBasico;
use ByLopez\VentasAsesor\Support\Venta\ConfirmacionEnCurso;
use Illuminate\Console\Scheduling\Schedule;
use ByLopez\VentasAsesor\Http\Middleware\RestringirUsuarioAutoservicio;
use ByLopez\VentasAsesor\Exceptions\PaginaPanelExpiradaException;
use ByLopez\VentasAsesor\Http\Middleware\BouncerConInicioPorPermiso;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;
use Webkul\Customer\Repositories\CustomerRepository;
use Webkul\Shop\Listeners\Customer as ShopCustomerListener;
use Webkul\Shop\Listeners\Invoice as ShopInvoiceListener;
use Webkul\Shop\Listeners\Order as ShopOrderListener;
use Webkul\Shop\Listeners\Refund as ShopRefundListener;
use Webkul\Shop\Listeners\Shipment as ShopShipmentListener;

class VentasAsesorServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Un solo cerrojo de comprobantes por solicitud: guarda la profundidad del registro anidado (pago/abono combinado).
        $this->app->singleton(\ByLopez\VentasAsesor\Support\Cartera\CerrojoComprobantes::class);

        $this->mergeConfigFrom(__DIR__.'/../Config/menu.php', 'menu.admin');
        $this->mergeConfigFrom(__DIR__.'/../Config/acl.php', 'acl');
        // Configuracion > Ventas Asesor > Cotizaciones (datos de pago, condiciones y vigencia editables por el administrador).
        $this->mergeConfigFrom(__DIR__.'/../Config/system.php', 'core');

        $this->app->register(EventServiceProvider::class);

        /*
         * `scoped`, nunca `singleton`. El contenedor descarta estas instancias al
         * terminar cada peticion, tambien bajo Octane, donde un singleton seguiria
         * vivo entre peticiones y filtraria el contexto comercial de un cliente al
         * pedido del siguiente.
         */
        $this->app->scoped(ContextoComercialDePeticion::class);

        $this->app->scoped(ClasificadorOrigenPedido::class);

        // 03F. Intento de confirmacion en curso (cart_id → borrador + token), mismo criterio.
        $this->app->scoped(ConfirmacionEnCurso::class);

        // Doc. 35 §8. Autorizacion de exceso de cupo consumida por el pedido en curso (cerco → save.after), mismo criterio.
        $this->app->scoped(\ByLopez\VentasAsesor\Support\Venta\ConsumoExcesoEnCurso::class);

        /*
         * RT-03B. Contexto de precio comercial por peticion (scoped, nunca singleton) y
         * CustomerRepository que lo respeta. Sin contexto explicito, el repositorio
         * delega en el core: la tienda y cualquier flujo sin contexto no cambian.
         */
        $this->app->scoped(ContextoPrecioComercial::class);

        // Doc. 23 §10.2: bandeja de reevaluacion de comisiones. Guarda los pedidos marcados en la peticion (o job) para
        // despacharlos tras el commit: scoped, por el mismo motivo.
        $this->app->scoped(ReevaluacionComisionesService::class);

        $this->app->bind(CustomerRepository::class, CustomerRepositoryConContextoComercial::class);

        /*
         * RT-04B1a. Normalizacion de telefonos detras de un contrato: una futura
         * implementacion con libphonenumber se enlaza aqui sin tocar consumidores.
         */
        $this->mergeConfigFrom(__DIR__.'/../Config/ventasasesor.php', 'ventasasesor');

        $this->app->bind(NormalizadorTelefono::class, NormalizadorTelefonoBasico::class);

        // Fase 03B. Calendario laboral por configuracion (sin festivos en el codigo).
        $this->app->bind(CalendarioLaboral::class, CalendarioLaboralConfigurable::class);

        // Despacho V1. Logistica define los contratos con una implementacion por defecto; aqui se reemplazan por las que
        // conocen Cartera (recaudo sugerido) y la propiedad comercial (el asesor ve la guia de SUS pedidos).
        $this->app->bind(SugiereRecaudo::class, SugiereRecaudoDesdeCartera::class);
        $this->app->bind(AccesoGuiaPedido::class, AccesoGuiaDelAsesor::class);
        // «Cambiar envío»: cada quien en los pedidos que ve, y el cobro del envío con la guarda de Cartera.
        $this->app->bind(\ByLopez\Logistica\Contracts\AlcancePedidoLogistica::class, \ByLopez\VentasAsesor\Support\Logistica\AlcancePedidoDelAsesor::class);
        $this->app->bind(\ByLopez\Logistica\Contracts\CobroEnvioPedido::class, \ByLopez\VentasAsesor\Support\Logistica\CobroEnvioConCartera::class);
        // Mensajes al cliente (WhatsApp): el servicio real reemplaza al por defecto de Logistica (que no tiene mensajes).
        $this->app->bind(\ByLopez\Logistica\Contracts\MensajesPedidoCliente::class, \ByLopez\VentasAsesor\Services\Mensajes\MensajePedidoService::class);

        // Domicilios locales F1: municipio del pedido con el catalogo DIVIPOLA (coincidencia exacta) y pagos sin confirmar
        // desde Cartera (bloquean el despacho «pagado» hasta que Cartera los confirme o rechace). Solo lectura.
        $this->app->bind(ResuelveMunicipio::class, MunicipioDesdeCatalogo::class);
        $this->app->bind(\ByLopez\Logistica\Contracts\BuscaMunicipios::class, \ByLopez\VentasAsesor\Support\Logistica\MunicipiosDesdeCatalogo::class);
        $this->app->bind(PagosPendientesDeConfirmar::class, PagosPendientesDesdeCartera::class);
        // E1: foto del dinero del pedido (total y pagos activos) para «Entregar con pago en validacion». Solo lectura.
        $this->app->bind(\ByLopez\Logistica\Contracts\FotoFinancieraPedido::class, \ByLopez\VentasAsesor\Support\Logistica\FotoFinancieraDesdeCartera::class);
        // D10: anular una recepcion C5 no puede dejar credito consumido sin respaldo.
        $this->app->bind(\ByLopez\Logistica\Contracts\GuardaAnulacionRecepcion::class, \ByLopez\VentasAsesor\Support\Logistica\GuardaAnulacionRecepcionConCredito::class);

        // Cierre F1: el carrier de domicilio local lee el domiciliario elegido en la venta (el borrador dueno del carrito).
        $this->app->bind(DomiciliarioElegidoEnCarrito::class, DomiciliarioDesdeBorrador::class);

        $this->registrarGuardDeCorreosAlCliente();
    }

    /**
     * RT-04B1a (D-RT04-06). Los EventServiceProvider del core registran sus listeners
     * como [Clase, 'metodo'] y Laravel los instancia con container->make() en cada
     * disparo (Illuminate\Events\Dispatcher::createClassCallable). Enlazar la clase
     * del core a una subclase la sustituye sin añadir un segundo listener: con email
     * valido se ejecuta el cuerpo del core (parent::); sin destinatario se omite el
     * correo y se registra. Los listeners de Admin no se tocan: escriben al
     * administrador, no al cliente.
     */
    private function registrarGuardDeCorreosAlCliente(): void
    {
        $this->app->bind(ShopOrderListener::class, OrderConDestinatarioVerificado::class);
        $this->app->bind(ShopInvoiceListener::class, InvoiceConDestinatarioVerificado::class);
        $this->app->bind(ShopShipmentListener::class, ShipmentConDestinatarioVerificado::class);
        $this->app->bind(PickupShipmentListener::class, PickupShipmentConDestinatarioVerificado::class);
        $this->app->bind(ShopRefundListener::class, RefundConDestinatarioVerificado::class);
        $this->app->bind(ShopCustomerListener::class, CustomerConDestinatarioVerificado::class);
    }

    /**
     * Ingreso al panel sin el ciclo «500 → 401» (asesoras y roles sin permiso «dashboard»):
     * - /admin/dashboard lleva a la primera pantalla accesible en vez de 401 (alias `admin` de Bagisto extendido;
     *   se registra en booted porque UserServiceProvider arranca despues y pone su alias);
     * - token CSRF vencido en un formulario del panel → volver con aviso, no «500»;
     * - el login bloquea el doble envio y recarga la pagina vencida o restaurada con «atras».
     */
    private function ingresoSinErroresRepetidos(): void
    {
        $this->app->booted(function () {
            $this->app['router']->aliasMiddleware('admin', BouncerConInicioPorPermiso::class);
        });

        // Webkul enlaza el Handler con bind (instancia nueva en cada resolucion): por eso extend y no map sobre una instancia.
        $this->app->extend(ExceptionHandler::class, function ($handler) {
            if (method_exists($handler, 'map')) {
                $handler->map(
                    TokenMismatchException::class,
                    fn (TokenMismatchException $e) => PaginaPanelExpiradaException::aplica(request())
                        ? new PaginaPanelExpiradaException($e->getMessage(), 0, $e)
                        : $e
                );
            }

            return $handler;
        });

        Event::listen('bagisto.admin.layout.body.after', fn ($manager) => $manager->addTemplate('ventasasesor::admin.sesion.guardia-login'));
    }

    private function comandos(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                ReconciliarAtribucionesCommand::class,
                DiagnosticoCostosVentaCommand::class,
                ProgramarReglaComisionCommand::class,
                IndexarTelefonosClientesCommand::class,
                NormalizarSkuCommand::class,
                GeoImportarDivipolaCommand::class,
                EvaluarComisionesCommand::class,
                RolClienteFrecuenteCommand::class,
                VencerEdicionesPedidoCommand::class,
                \ByLopez\VentasAsesor\Console\Commands\AsignarCuentasRecaudoCommand::class,
                \ByLopez\VentasAsesor\Console\Commands\ImportarCuentasRecaudoCommand::class,
            ]);
        }
    }

    public function boot(): void
    {
        Route::middleware(['web', PreventRequestsDuringMaintenance::class])->group(__DIR__.'/../Http/routes.php');

        $this->ingresoSinErroresRepetidos();

        // Doc. 33: deny-by-default para el usuario de autoservicio en TODA ruta del panel (Bagisto deja rutas sin ACL).
        Event::listen(RouteMatched::class, function (RouteMatched $evento) {
            if (str_starts_with((string) $evento->route->getName(), 'admin.')) {
                $evento->route->middleware(RestringirUsuarioAutoservicio::class);
            }
        });

        // Tablas propias con prefijo bylopez_va_. Ninguna migracion toca el core.
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'ventasasesor');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'ventasasesor');

        // Factura PDF: misma vista de Bagisto (shop::customers.account.orders.pdf) con el pie de pagina configurado (sin tocar packages/Webkul).
        $this->callAfterResolving('view', fn ($view) => $view->prependNamespace('shop', __DIR__.'/../Resources/views/overrides/shop'));

        $this->comandos();

        // Menu «Administracion» (2026-11-22): solo el administrador autorizado lo ve. Bagisto filtra el menu por la clave de cada
        // entrada y a un rol `all` le concede todo, asi que, por peticion y ANTES de que el layout arme el menu (mismo enfoque
        // que Cargues), las entradas `administracion*` se quitan a cualquier otro usuario.
        \Illuminate\Support\Facades\View::composer('admin::components.layouts.index', function () {
            if (app(\ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor::class)->esAdministradorAutorizado(auth()->guard('admin')->user())) {
                return;
            }

            config()->set('menu.admin', array_values(array_filter(
                (array) config()->get('menu.admin', []),
                fn ($item) => ! str_starts_with((string) ($item['key'] ?? ''), 'administracion'),
            )));
        });

        // Editar pedido (doc 36): vence las ediciones sin guardar y devuelve su stock retenido.
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('ventas-asesor:ediciones:vencer')->everyTenMinutes()->withoutOverlapping(10);
        });

        $this->cuentasRecaudo();

        // Doc. 23 §10.2: reintentos de la bandeja de comisiones. Solo corre si el servidor ejecuta `schedule:run` (cron).
        if ((bool) config('ventasasesor.comisiones.reevaluacion.programar', true)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('ventas-asesor:comisiones:evaluar --bandeja')->everyFiveMinutes()->withoutOverlapping(30);
            });
        }
    }

    /**
     * Doc. 38: al crear una transferencia o adjuntarle el comprobante (YA confirmada la transaccion) se asigna su cuenta de recaudo.
     * Ganchos de modelo para no tocar los servicios de registro (RegistrarPago, Abono, mostrador): la asignacion es informativa y,
     * si falla, el pago queda igual.
     */
    private function cuentasRecaudo(): void
    {
        $programar = fn (int $pagoId) => \Illuminate\Support\Facades\DB::afterCommit(
            fn () => app(\ByLopez\VentasAsesor\Services\CuentasRecaudo\AsignadorCuentaRecaudo::class)->programar($pagoId)
        );

        \ByLopez\VentasAsesor\Models\Pago::created(fn ($pago) => $programar((int) $pago->id));

        \ByLopez\VentasAsesor\Models\PagoEvento::created(function ($evento) use ($programar) {
            if (($evento->tipo?->value ?? $evento->tipo) === \ByLopez\VentasAsesor\Enums\TipoEventoPago::EVIDENCIA_AGREGADA->value) {
                $programar((int) $evento->pago_id);
            }
        });

        if ((bool) config('ventasasesor.cuentas_recaudo.programar', true)) {
            $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
                $schedule->command('ventas-asesor:cuentas-recaudo:asignar')->everyTenMinutes()->withoutOverlapping(30);
            });
        }
    }
}
