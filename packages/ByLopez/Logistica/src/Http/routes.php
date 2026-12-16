<?php

use ByLopez\Logistica\Http\Controllers\Admin\Conciliacion99Controller;
use ByLopez\Logistica\Http\Controllers\Admin\CuentasTransportadoraController;
use ByLopez\Logistica\Http\Controllers\Admin\DespachosController;
use ByLopez\Logistica\Http\Controllers\Admin\EntregasController;
use ByLopez\Logistica\Http\Controllers\Admin\EntregasDrawerController;
use ByLopez\Logistica\Http\Controllers\Admin\GuiasController;
use ByLopez\Logistica\Http\Controllers\Admin\IncidenciasStockController;
use ByLopez\Logistica\Http\Controllers\Admin\IntercambiosController;
use ByLopez\Logistica\Http\Controllers\Admin\MensajesPedidoController;
use ByLopez\Logistica\Http\Controllers\Admin\PosventaController;
use ByLopez\Logistica\Http\Controllers\Admin\TransportadorasController;
use ByLopez\Logistica\Http\Controllers\Admin\ZonasLocalesController;
use Illuminate\Support\Facades\Route;
use Webkul\Core\Http\Middleware\NoCacheMiddleware;

/*
 * Rutas del panel de Logistica. Cada una esta mapeada a una clave ACL en Config/acl.php (el Bouncer de Bagisto deja
 * entrar) y su servicio vuelve a validar el permiso (la autorizacion real).
 */
Route::group(['middleware' => ['admin', NoCacheMiddleware::class], 'prefix' => config('app.admin_url').'/logistica'], function () {
    // Despachos: bandeja de trabajo + el contexto y las dos operaciones del modal «Despachar» (el MISMO modal lo usa
    // el Administrador desde el listado de Pedidos).
    Route::get('despachos', [DespachosController::class, 'index'])->name('admin.logistica.despachos.index');

    Route::prefix('despachos/pedidos/{pedido}')->whereNumber('pedido')->group(function () {
        Route::get('contexto', [DespachosController::class, 'contexto'])->name('admin.logistica.despachos.contexto');
        // Mensajes al cliente (WhatsApp, solo lectura): las reglas viven en el contrato MensajesPedidoCliente.
        Route::get('mensajes', [MensajesPedidoController::class, 'opciones'])->name('admin.logistica.despachos.mensajes.opciones');
        Route::get('mensajes/{clave}', [MensajesPedidoController::class, 'mensaje'])->where('clave', '[a-z0-9\-]+')->name('admin.logistica.despachos.mensajes.mensaje');
        Route::post('despachar', [DespachosController::class, 'despachar'])->name('admin.logistica.despachos.despachar');
        Route::post('entregar-en-bodega', [DespachosController::class, 'entregarEnBodega'])->name('admin.logistica.despachos.entregar_bodega');
        // E1: efectivo recibido en el mostrador antes de entregar (registro en Cartera; la entrega va aparte, con su propia clave).
        Route::post('efectivo-mostrador', [DespachosController::class, 'registrarEfectivo'])->name('admin.logistica.despachos.efectivo_mostrador');
        // F6: decision de cobro de un pedido que no es contra entrega con dinero sin confirmar.
        Route::post('disposicion-cobro', [DespachosController::class, 'disposicionCobro'])->name('admin.logistica.despachos.disposicion_cobro');

        // Cancelar lo pendiente de despacho (permiso propio; el servicio vuelve a validarlo bajo el bloqueo del pedido).
        Route::post('cancelar-pendiente', [DespachosController::class, 'cancelarPendiente'])->name('admin.logistica.despachos.cancelar_pendiente');

        // Stock insuficiente: BODEGA solicita autorizacion; el Administrador regulariza en una sola operacion.
        Route::post('stock/solicitar', [IncidenciasStockController::class, 'solicitar'])->name('admin.logistica.stock.solicitar');
        Route::post('stock/regularizar', [IncidenciasStockController::class, 'regularizarDirecto'])->name('admin.logistica.stock.directa');
    });

    // Incidencias de stock: revision (JSON) y resolucion por el Administrador.
    Route::prefix('despachos/incidencias/{incidencia}')->whereNumber('incidencia')->group(function () {
        Route::get('/', [IncidenciasStockController::class, 'detalle'])->name('admin.logistica.incidencias.detalle');
        Route::post('regularizar', [IncidenciasStockController::class, 'regularizar'])->name('admin.logistica.incidencias.regularizar');
        Route::post('rechazar', [IncidenciasStockController::class, 'rechazar'])->name('admin.logistica.incidencias.rechazar');
    });

    // PDF de la guia: ver / descargar (autorizado en el servicio) y adjuntar o reemplazar.
    Route::get('guias/{guia}/archivo/{modo}', [GuiasController::class, 'archivo'])
        ->whereNumber('guia')->where('modo', 'ver|descargar')->name('admin.logistica.guias.archivo');
    Route::post('guias/{guia}/archivo', [GuiasController::class, 'guardarArchivo'])
        ->whereNumber('guia')->name('admin.logistica.guias.archivo.guardar');

    // Corregir guia: accion explicita y auditada (motivo obligatorio). No toca el Shipment ni el inventario.
    Route::post('guias/{guia}/corregir', [GuiasController::class, 'corregir'])
        ->whereNumber('guia')->name('admin.logistica.guias.corregir');

    // «Cambiar envio» desde el cajon de Logistica: misma ventana y mismo servicio que la puerta de Ventas Asesor (GET = contexto, POST = guardar).
    Route::get('guias/{guia}/cambiar-envio', [GuiasController::class, 'contextoCambioEnvio'])
        ->whereNumber('guia')->name('admin.logistica.guias.cambiar_envio.contexto');
    Route::post('guias/{guia}/cambiar-envio', [GuiasController::class, 'cambiarEnvio'])
        ->whereNumber('guia')->name('admin.logistica.guias.cambiar_envio');

    // E4: agregar la guia que remitio la transportadora (envio que salio con la guia pendiente). Autoriza el servicio.
    Route::post('guias/{guia}/agregar', [GuiasController::class, 'agregar'])
        ->whereNumber('guia')->name('admin.logistica.guias.agregar');

    // Bandeja de entregas y, con ?envio=ID, el detalle del envio (historial de entregas y retornos).
    Route::get('entregas', [EntregasController::class, 'index'])->name('admin.logistica.entregas.index');

    // Mensajes al cliente desde la bandeja de Entregas (mismo controlador y contrato que Despachos; ACL propia de Entregas).
    Route::prefix('entregas/pedidos/{pedido}')->whereNumber('pedido')->group(function () {
        Route::get('mensajes', [MensajesPedidoController::class, 'opciones'])->name('admin.logistica.entregas.mensajes.opciones');
        Route::get('mensajes/{clave}', [MensajesPedidoController::class, 'mensaje'])->where('clave', '[a-z0-9\-]+')->name('admin.logistica.entregas.mensajes.mensaje');
    });

    Route::prefix('entregas/envios/{envio}')->whereNumber('envio')->group(function () {
        Route::get('entregar', [EntregasController::class, 'crearEntrega'])->name('admin.logistica.entregas.crear');
        Route::post('entregar', [EntregasController::class, 'guardarEntrega'])->name('admin.logistica.entregas.store');
        Route::get('retorno', [EntregasController::class, 'crearRetorno'])->name('admin.logistica.retornos.crear');
        Route::post('retorno', [EntregasController::class, 'guardarRetorno'])->name('admin.logistica.retornos.store');

        // Drawer unico de Entregas (JSON): mismas autoridades de servicio que las paginas clasicas, que siguen como respaldo.
        Route::get('contexto', [EntregasDrawerController::class, 'contexto'])->name('admin.logistica.entregas.drawer.contexto');
        Route::post('drawer/entregar', [EntregasDrawerController::class, 'entregar'])->name('admin.logistica.entregas.drawer.entregar');
        Route::post('drawer/devolver', [EntregasDrawerController::class, 'devolver'])->name('admin.logistica.entregas.drawer.devolver');
    });

    // Recepcion fisica de una devolucion en bodega (reingresa las aptas) y anulaciones desde el drawer.
    Route::post('entregas/devoluciones/{retorno}/recibir', [EntregasDrawerController::class, 'recibir'])->whereNumber('retorno')->name('admin.logistica.entregas.recepcion.store');
    Route::post('entregas/drawer/entregas/{entrega}/anular', [EntregasDrawerController::class, 'anularEntrega'])->whereNumber('entrega')->name('admin.logistica.entregas.drawer.anular_entrega');
    Route::post('entregas/drawer/devoluciones/{retorno}/anular', [EntregasDrawerController::class, 'anularDevolucion'])->whereNumber('retorno')->name('admin.logistica.entregas.drawer.anular_devolucion');
    Route::post('entregas/envios/{envio}/validar', [EntregasDrawerController::class, 'validar'])->whereNumber('envio')->name('admin.logistica.entregas.drawer.validar');
    Route::post('entregas/envios/{envio}/cobrar', [EntregasDrawerController::class, 'cobrar'])->whereNumber('envio')->name('admin.logistica.entregas.drawer.cobrar');
    Route::post('entregas/drawer/validaciones/{validacion}/anular', [EntregasDrawerController::class, 'anularValidacion'])->whereNumber('validacion')->name('admin.logistica.entregas.drawer.anular_validacion');
    Route::post('entregas/drawer/recepciones/{recepcion}/anular', [EntregasDrawerController::class, 'anularRecepcion'])->whereNumber('recepcion')->name('admin.logistica.entregas.drawer.anular_recepcion');

    Route::post('entregas/{entrega}/anular', [EntregasController::class, 'anularEntrega'])->whereNumber('entrega')->name('admin.logistica.entregas.anular');
    Route::post('retornos/{retorno}/anular', [EntregasController::class, 'anularRetorno'])->whereNumber('retorno')->name('admin.logistica.retornos.anular');

    Route::get('transportadoras', [TransportadorasController::class, 'index'])->name('admin.logistica.transportadoras.index');
    Route::post('transportadoras', [TransportadorasController::class, 'store'])->name('admin.logistica.transportadoras.store');
    Route::post('transportadoras/{transportadora}/estado', [TransportadorasController::class, 'estado'])
        ->whereNumber('transportadora')
        ->name('admin.logistica.transportadoras.estado');
    Route::post('transportadoras/{transportadora}/capacidades', [TransportadorasController::class, 'capacidades'])
        ->whereNumber('transportadora')
        ->name('admin.logistica.transportadoras.capacidades');
    Route::post('tarifas', [TransportadorasController::class, 'tarifa'])->name('admin.logistica.tarifas.store');

    // Cuentas corrientes de transportadoras: listado + drawer (contexto JSON, liquidar, ajustar, resolver revision, historico).
    Route::get('cuentas', [CuentasTransportadoraController::class, 'index'])->name('admin.logistica.cuentas.index');

    Route::prefix('cuentas/{transportadora}')->whereNumber('transportadora')->group(function () {
        Route::get('contexto', [CuentasTransportadoraController::class, 'contexto'])->name('admin.logistica.cuentas.contexto');
        Route::post('liquidar', [CuentasTransportadoraController::class, 'liquidar'])->name('admin.logistica.cuentas.liquidar');
        Route::post('propuesta', [CuentasTransportadoraController::class, 'propuesta'])->name('admin.logistica.cuentas.propuesta');
        Route::post('cobro-reportado', [CuentasTransportadoraController::class, 'cobro'])->name('admin.logistica.cuentas.cobro');
        Route::post('ajustes', [CuentasTransportadoraController::class, 'ajustar'])->name('admin.logistica.cuentas.ajustar');
        Route::post('envios/{envio}/revision', [CuentasTransportadoraController::class, 'revision'])->whereNumber('envio')->name('admin.logistica.cuentas.revision');
    });

    // Conciliación 99 Envíos (Cargues doc 21 §7): página de 6 pestañas + acciones del administrador (los servicios lo revalidan).
    Route::prefix('cuentas/99envios')->group(function () {
        Route::get('', [Conciliacion99Controller::class, 'index'])->name('admin.logistica.conciliacion99.index');
        Route::get('retiros/{retiro}/comprobante', [Conciliacion99Controller::class, 'comprobante'])->whereNumber('retiro')->name('admin.logistica.conciliacion99.comprobante');
        Route::post('propuestas/lote', [Conciliacion99Controller::class, 'aprobarLote'])->name('admin.logistica.conciliacion99.lote');
        Route::post('propuestas/{cartera}/aprobar', [Conciliacion99Controller::class, 'aprobar'])->whereNumber('cartera')->name('admin.logistica.conciliacion99.aprobar');
        Route::post('propuestas/{cartera}/descartar', [Conciliacion99Controller::class, 'descartar'])->whereNumber('cartera')->name('admin.logistica.conciliacion99.descartar');
        Route::post('propuestas/{cartera}/reabrir', [Conciliacion99Controller::class, 'reabrir'])->whereNumber('cartera')->name('admin.logistica.conciliacion99.reabrir');
        Route::post('reclasificar', [Conciliacion99Controller::class, 'reclasificar'])->name('admin.logistica.conciliacion99.reclasificar');
        Route::post('retiros/{retiro}/recepcion', [Conciliacion99Controller::class, 'recepcion'])->whereNumber('retiro')->name('admin.logistica.conciliacion99.recepcion');
        Route::post('retiros/{retiro}/reverso', [Conciliacion99Controller::class, 'reverso'])->whereNumber('retiro')->name('admin.logistica.conciliacion99.reverso');
        Route::post('retiros/{retiro}/distribuir', [Conciliacion99Controller::class, 'distribuir'])->whereNumber('retiro')->name('admin.logistica.conciliacion99.distribuir');
        Route::post('retiros/{retiro}/distribuciones/{distribucion}/reversar', [Conciliacion99Controller::class, 'reversarDistribucion'])->whereNumber(['retiro', 'distribucion'])->name('admin.logistica.conciliacion99.distribucion.reversar');
        Route::post('propuestas/{cartera}/justificar', [Conciliacion99Controller::class, 'justificar'])->whereNumber('cartera')->name('admin.logistica.conciliacion99.justificar');
        Route::post('propuestas/{cartera}/justificaciones/{diferencia}/reversar', [Conciliacion99Controller::class, 'reversarJustificacion'])->whereNumber(['cartera', 'diferencia'])->name('admin.logistica.conciliacion99.justificacion.reversar');
        Route::post('propuestas/{cartera}/vincular', [Conciliacion99Controller::class, 'vincular'])->whereNumber('cartera')->name('admin.logistica.conciliacion99.vincular');
        Route::post('propuestas/{cartera}/desvincular', [Conciliacion99Controller::class, 'desvincular'])->whereNumber('cartera')->name('admin.logistica.conciliacion99.desvincular');
        Route::post('cortes', [Conciliacion99Controller::class, 'crearCorte'])->name('admin.logistica.conciliacion99.cortes.crear');
        Route::post('cortes/{corte}/recalcular', [Conciliacion99Controller::class, 'recalcularCorte'])->whereNumber('corte')->name('admin.logistica.conciliacion99.cortes.recalcular');
        Route::post('cortes/{corte}/estado', [Conciliacion99Controller::class, 'estadoCorte'])->whereNumber('corte')->name('admin.logistica.conciliacion99.cortes.estado');
        Route::post('tolerancias', [Conciliacion99Controller::class, 'tolerancia'])->name('admin.logistica.conciliacion99.tolerancia');
    });

    Route::get('cuentas/liquidaciones/{liquidacion}', [CuentasTransportadoraController::class, 'liquidacion'])
        ->whereNumber('liquidacion')->name('admin.logistica.cuentas.liquidacion');

    Route::get('zonas-locales', [ZonasLocalesController::class, 'index'])->name('admin.logistica.zonas_locales.index');
    Route::post('zonas-locales/{origen}', [ZonasLocalesController::class, 'guardar'])->whereNumber('origen')->name('admin.logistica.zonas_locales.guardar');
    // Pantalla unificada «Zonas locales y tarifas» (JSON): estado, buscador de municipios, ciudades por bodega y tarifas.
    Route::get('zonas-locales/estado', [ZonasLocalesController::class, 'estado'])->name('admin.logistica.zonas_locales.estado');
    Route::get('zonas-locales/municipios', [ZonasLocalesController::class, 'municipios'])->name('admin.logistica.zonas_locales.municipios');
    Route::post('zonas-locales/{origen}/ciudades', [ZonasLocalesController::class, 'agregarCiudad'])->whereNumber('origen')->name('admin.logistica.zonas_locales.ciudades.agregar');
    Route::post('zonas-locales/{origen}/ciudades/{zona}/quitar', [ZonasLocalesController::class, 'quitarCiudad'])->whereNumber(['origen', 'zona'])->name('admin.logistica.zonas_locales.ciudades.quitar');
    Route::post('zonas-locales/{origen}/tarifas', [ZonasLocalesController::class, 'crearTarifa'])->whereNumber('origen')->name('admin.logistica.zonas_locales.tarifas.store');

    // Posventa: devoluciones y cambios DESPUES de la entrega (no es el Retorno de transportadora). Asistente de 4 pasos en un drawer.
    Route::get('posventa', [PosventaController::class, 'index'])->name('admin.logistica.posventa.index');
    Route::get('posventa/intercambios', [IntercambiosController::class, 'index'])->name('admin.logistica.posventa.intercambios.index');
    Route::get('posventa/intercambios/variantes', [IntercambiosController::class, 'variantes'])->name('admin.logistica.posventa.intercambios.variantes');
    Route::post('posventa/intercambios', [IntercambiosController::class, 'guardar'])->name('admin.logistica.posventa.intercambios.guardar');
    Route::post('posventa/intercambios/{intercambio}/anular', [IntercambiosController::class, 'anular'])->whereNumber('intercambio')->name('admin.logistica.posventa.intercambios.anular');
    Route::get('posventa/clientes', [PosventaController::class, 'clientes'])->name('admin.logistica.posventa.clientes');
    Route::get('posventa/clientes/{cliente}/devolvibles', [PosventaController::class, 'devolvibles'])->whereNumber('cliente')->name('admin.logistica.posventa.devolvibles');
    Route::get('posventa/clientes/{cliente}/variantes', [PosventaController::class, 'variantes'])->whereNumber('cliente')->name('admin.logistica.posventa.variantes');
    Route::post('posventa/previsualizar', [PosventaController::class, 'previsualizar'])->name('admin.logistica.posventa.previsualizar');
    Route::post('posventa', [PosventaController::class, 'guardar'])->name('admin.logistica.posventa.guardar');
    Route::get('posventa/{posventa}', [PosventaController::class, 'detalle'])->whereNumber('posventa')->name('admin.logistica.posventa.detalle');
    Route::post('posventa/{posventa}/recibir', [PosventaController::class, 'recibir'])->whereNumber('posventa')->name('admin.logistica.posventa.recibir');
    Route::post('posventa/{posventa}/completar', [PosventaController::class, 'completar'])->whereNumber('posventa')->name('admin.logistica.posventa.completar');
    Route::post('posventa/{posventa}/aprobar', [PosventaController::class, 'aprobar'])->whereNumber('posventa')->name('admin.logistica.posventa.aprobar');
    Route::post('posventa/{posventa}/rechazar', [PosventaController::class, 'rechazar'])->whereNumber('posventa')->name('admin.logistica.posventa.rechazar');
    Route::post('posventa/{posventa}/anular', [PosventaController::class, 'anular'])->whereNumber('posventa')->name('admin.logistica.posventa.anular');
    Route::post('posventa/{posventa}/fiscal', [PosventaController::class, 'fiscal'])->whereNumber('posventa')->name('admin.logistica.posventa.fiscal');
});
