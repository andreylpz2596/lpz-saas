<?php

namespace ByLopez\Logistica\Providers;

use ByLopez\Logistica\Console\SincronizarCuentasTransportadora;
use ByLopez\Logistica\Contracts\AccesoGuiaPedido;
use ByLopez\Logistica\Contracts\AjustaInventario;
use ByLopez\Logistica\Contracts\AlcancePedidoLogistica;
use ByLopez\Logistica\Contracts\BuscaMunicipios;
use ByLopez\Logistica\Contracts\CobroEnvioPedido;
use ByLopez\Logistica\Contracts\DomiciliarioDeVenta;
use ByLopez\Logistica\Contracts\DomiciliarioElegidoEnCarrito;
use ByLopez\Logistica\Contracts\FotoFinancieraPedido;
use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Contracts\GuardaAnulacionRecepcion;
use ByLopez\Logistica\Contracts\MensajesPedidoCliente;
use ByLopez\Logistica\Contracts\MueveInventarioTercero;
use ByLopez\Logistica\Contracts\PagosPendientesDeConfirmar;
use ByLopez\Logistica\Contracts\PedidoDeCambio;
use ByLopez\Logistica\Contracts\PosventaFinanciera;
use ByLopez\Logistica\Contracts\ReingresaInventario;
use ByLopez\Logistica\Contracts\ResuelveMunicipio;
use ByLopez\Logistica\Contracts\SugiereRecaudo;
use ByLopez\Logistica\Listeners\AsignarCodigoTransportadoraAlDespacho;
use ByLopez\Logistica\Listeners\BloquearCancelacionNativaConDespachos;
use ByLopez\Logistica\Listeners\MostrarEntregasEnPedido;
use ByLopez\Logistica\Services\Despachos\DomiciliarioDeVentaService;
use ByLopez\Logistica\Support\AccesoGuiaPorPermiso;
use ByLopez\Logistica\Support\AlcanceTodosLosPedidos;
use ByLopez\Logistica\Support\Cobro\CobroViaCartera;
use ByLopez\Logistica\Support\CobroEnvioBagisto;
use ByLopez\Logistica\Support\Inventario\AjusteViaCorteConfeccion;
use ByLopez\Logistica\Support\Inventario\IntercambioViaCorteConfeccion;
use ByLopez\Logistica\Support\Inventario\ReingresoViaCorteConfeccion;
use ByLopez\Logistica\Support\Posventa\PedidoDeCambioViaVentas;
use ByLopez\Logistica\Support\Posventa\PosventaViaVentasAsesor;
use ByLopez\Logistica\Support\RecaudoSugeridoBagisto;
use ByLopez\Logistica\Support\SinCatalogoMunicipios;
use ByLopez\Logistica\Support\SinDomiciliarioElegido;
use ByLopez\Logistica\Support\SinFotoFinanciera;
use ByLopez\Logistica\Support\SinGuardaAnulacionRecepcion;
use ByLopez\Logistica\Support\SinMensajesPedido;
use ByLopez\Logistica\Support\SinPagosPendientes;
use ByLopez\Logistica\Support\SinResolucionMunicipio;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Webkul\Core\Http\Middleware\PreventRequestsDuringMaintenance;

/**
 * Extensiones logisticas de ByLopez sobre Bagisto (D-45).
 *
 * - 03D: carriers de METODOS DE ENTREGA con los puntos de extension nativos `carriers` y `core` (nacen inactivos).
 * - LOG-01 (2026-10-08): ENTREGA CANONICA y RETORNO DE TRANSPORTADORA por envio y unidad, catalogo de
 *   transportadoras, ACL `logistica.*` y menu «Logistica». El despacho sigue siendo el Shipment de Bagisto; este
 *   paquete es el propietario de la entrega y VentasAsesor solo la lee (LOG-D-01). Sin cambios en Webkul.
 */
class LogisticaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/carriers.php', 'carriers');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/system.php', 'core');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/acl.php', 'acl');

        $this->mergeConfigFrom(dirname(__DIR__).'/Config/menu.php', 'menu.admin');

        // Implementaciones por defecto (solo Bagisto + permisos de Logistica). VentasAsesor las reemplaza en su register():
        // el recaudo sugerido desde Cartera y el acceso del asesor a las guias de SUS pedidos. Logistica no depende de el.
        $this->app->bind(SugiereRecaudo::class, RecaudoSugeridoBagisto::class);
        $this->app->bind(AccesoGuiaPedido::class, AccesoGuiaPorPermiso::class);
        // «Cambiar envío»: sin VentasAsesor, todo pedido y solo las guardas de Bagisto sobre el cobro del envío.
        $this->app->bind(AlcancePedidoLogistica::class, AlcanceTodosLosPedidos::class);
        $this->app->bind(CobroEnvioPedido::class, CobroEnvioBagisto::class);
        // Mensajes al cliente (WhatsApp): sin VentasAsesor no hay mensajes; VentasAsesor enlaza el servicio real.
        $this->app->bind(MensajesPedidoCliente::class, SinMensajesPedido::class);

        // Domicilios locales F1: condicion de envio por codigo de metodo; municipio del pedido y pagos sin confirmar por
        // contrato (sin VentasAsesor: no se resuelve municipio y no hay pagos sin revisar).
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/condiciones_envio.php', 'logistica.condiciones_envio');
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/cuentas.php', 'logistica.cuentas');
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/conciliacion_99.php', 'logistica.conciliacion_99');
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/seguimiento.php', 'logistica.seguimiento');
        $this->app->bind(ResuelveMunicipio::class, SinResolucionMunicipio::class);
        // Zonas locales y tarifas: catalogo de municipios para habilitar destinos (VentasAsesor, dueno del catalogo, lo reemplaza).
        $this->app->bind(BuscaMunicipios::class, SinCatalogoMunicipios::class);
        $this->app->bind(PagosPendientesDeConfirmar::class, SinPagosPendientes::class);
        $this->app->bind(FotoFinancieraPedido::class, SinFotoFinanciera::class);
        // D10: anular una recepcion C5 no puede dejar credito consumido sin respaldo (VentasAsesor la reemplaza).
        $this->app->bind(GuardaAnulacionRecepcion::class, SinGuardaAnulacionRecepcion::class);

        // Cierre F1 (D1): Logistica OFRECE a la venta el domiciliario elegible y guarda la eleccion con el pedido.
        $this->app->bind(DomiciliarioDeVenta::class, DomiciliarioDeVentaService::class);
        $this->app->bind(DomiciliarioElegidoEnCarrito::class, SinDomiciliarioElegido::class);

        // Regularizacion de stock para despachar: unica puerta al inventario (delega en el ajuste manual de CorteConfeccion).
        $this->app->bind(AjustaInventario::class, AjusteViaCorteConfeccion::class);

        // Reingreso de las unidades APTAS de una devolucion recibida: misma frontera, entrada auditada e idempotente.
        $this->app->bind(ReingresaInventario::class, ReingresoViaCorteConfeccion::class);

        // Cobro contra entrega: unica puerta a Cartera (registrar + confirmar por la via oficial; jamas forzar una factura).
        $this->app->bind(GestionaCobroPedido::class, CobroViaCartera::class);

        // Posventa (devoluciones y cambios despues de la entrega): plazo y revision fiscal configurables; Cartera, credito y
        // comisiones por contrato (el adaptador no reimplementa ninguna formula).
        $this->mergeConfigFrom(dirname(__DIR__).'/Config/posventa.php', 'logistica.posventa');
        $this->app->bind(PosventaFinanciera::class, PosventaViaVentasAsesor::class);
        $this->app->bind(PedidoDeCambio::class, PedidoDeCambioViaVentas::class);

        // Intercambio de prendas con terceros: entra/sale por el libro de inventario de CorteConfeccion (tipo intercambio_tercero).
        $this->app->bind(MueveInventarioTercero::class, IntercambioViaCorteConfeccion::class);
    }

    public function boot(): void
    {
        $this->loadTranslationsFrom(dirname(__DIR__).'/Resources/lang', 'logistica');

        $this->loadMigrationsFrom(dirname(__DIR__).'/Database/Migrations');

        $this->loadViewsFrom(dirname(__DIR__).'/Resources/views', 'logistica');

        Route::middleware(['web', PreventRequestsDuringMaintenance::class])->group(dirname(__DIR__).'/Http/routes.php');

        // Bloque 11: codigo estable de transportadora en despachos nuevos (sin tocar el formulario de Bagisto).
        Event::listen(AsignarCodigoTransportadoraAlDespacho::EVENTO, AsignarCodigoTransportadoraAlDespacho::class.'@handle');

        // La cancelacion nativa no puede reintegrar al stock fisico lo ya despachado: se corta antes de cambiar nada.
        Event::listen(BloquearCancelacionNativaConDespachos::EVENTO, BloquearCancelacionNativaConDespachos::class.'@handle');

        // Bloque 17: boton «Entregas» en la vista nativa del pedido.
        Event::listen(MostrarEntregasEnPedido::EVENTO, MostrarEntregasEnPedido::class.'@handle');

        // Cuentas corrientes de transportadoras: conciliacion explicita con los envios existentes (simula por defecto).
        if ($this->app->runningInConsole()) {
            $this->commands([SincronizarCuentasTransportadora::class]);
        }

        // Scroll bloqueado en iPhone tras cerrar drawers/modales: libera el body cuando no hay ninguna capa abierta.
        Event::listen('bagisto.admin.layout.head.after', fn ($manager) => $manager->addTemplate('logistica::admin.guardia-scroll'));

        // Ajustes moviles compartidos (iPhone/Safari) de las pantallas ByLopez: campos de 16 px, casillas y cierre tactiles,
        // contenedor sin trampa de scroll y modales/drawers que no arrastran el fondo. Solo en rutas ByLopez.
        Event::listen('bagisto.admin.layout.head.after', fn ($manager) => $manager->addTemplate('logistica::admin.responsive-movil'));
    }
}
