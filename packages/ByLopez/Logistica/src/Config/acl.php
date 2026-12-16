<?php

/*
 * ACL de ByLopez\Logistica (LOG-01 + Despacho V1). Mismas reglas de Bagisto 2.4.9 que VentasAsesor (ver su Config/acl.php):
 *
 * 1. Permisos PLANOS: una clave padre no concede sus hijas.
 * 2. Si varias entradas listan la misma ruta, la autoriza la ULTIMA. Por eso `logistica.despachos` va despues de las
 *    claves que usan la bandeja de despachos como ruta de relleno, y la raiz `logistica` va al final.
 * 3. Toda clave apunta primero a una ruta GET sin parametros (redirect tras el login).
 *
 * Roles:
 *  - BODEGA (#4): logistica, .despachos, .despachos.despachar, .entregas, .entregas.registrar, .guias, .guias.ver,
 *    .guias.archivo. Sin permisos comerciales: no ve margen, costos, comision ni utilidad.
 *  - ADMIN / SUPERVISION: ademas .entregas.anular y .transportadoras(.manage). Un rol `all` lo tiene todo.
 *  - ASESOR VENTAS: ninguna `logistica.*`. Ve la guia de SUS pedidos por una ruta de Ventas Asesor (AccesoGuiaPedido).
 * Los servicios validan siempre; ocultar un boton no autoriza nada.
 *
 * Las claves reservadas `ventas_asesor.logistica(.view/.manage)` de VentasAsesor quedan SIN USO.
 */
$bandeja = 'admin.logistica.entregas.index';
$despachos = 'admin.logistica.despachos.index';
$catalogo = 'admin.logistica.transportadoras.index';
$cuentas = 'admin.logistica.cuentas.index';
$c99 = 'admin.logistica.conciliacion99.index';
$posventa = 'admin.logistica.posventa.index';

return [
    [
        'key' => 'logistica.entregas.registrar',
        'name' => 'logistica::app.acl.registrar',
        'route' => [
            $bandeja,
            'admin.logistica.entregas.crear',
            'admin.logistica.entregas.store',
            'admin.logistica.retornos.crear',
            'admin.logistica.retornos.store',
            'admin.logistica.entregas.drawer.entregar',
            'admin.logistica.entregas.drawer.devolver',
        ],
        'sort' => 1,
    ], [
        // Recibir fisicamente una devolucion en bodega (reingresa las unidades aptas al inventario de la bodega del despacho).
        'key' => 'logistica.entregas.recibir_devolucion',
        'name' => 'logistica::app.acl.recibir_devolucion',
        'route' => [$bandeja, 'admin.logistica.entregas.recepcion.store'],
        'sort' => 2,
    ], [
        // Validar la entrega (hito administrativo) y registrar el cobro contra entrega por Cartera desde el drawer.
        'key' => 'logistica.entregas.validar',
        'name' => 'logistica::app.acl.validar',
        'route' => [$bandeja, 'admin.logistica.entregas.drawer.validar', 'admin.logistica.entregas.drawer.anular_validacion', 'admin.logistica.entregas.drawer.cobrar'],
        'sort' => 2,
    ], [
        'key' => 'logistica.entregas.anular',
        'name' => 'logistica::app.acl.anular',
        'route' => [$bandeja, 'admin.logistica.entregas.anular', 'admin.logistica.retornos.anular', 'admin.logistica.entregas.drawer.anular_entrega', 'admin.logistica.entregas.drawer.anular_devolucion', 'admin.logistica.entregas.drawer.anular_recepcion'],
        'sort' => 2,
    ], [
        'key' => 'logistica.entregas',
        'name' => 'logistica::app.acl.entregas',
        'route' => [$bandeja, 'admin.logistica.entregas.drawer.contexto', 'admin.logistica.entregas.mensajes.opciones', 'admin.logistica.entregas.mensajes.mensaje'],
        'sort' => 2,
    ], [
        // Registrar guia y despachar / completar un despacho / entregar en bodega (POST). Valida de nuevo el servicio.
        'key' => 'logistica.despachos.despachar',
        'name' => 'logistica::app.acl.despachar',
        // F6: la ruta de la decision de cobro va aqui (cobrar al entregar = quien despacha); el credito lo revalida el servicio.
        'route' => [$despachos, 'admin.logistica.despachos.despachar', 'admin.logistica.despachos.entregar_bodega', 'admin.logistica.despachos.disposicion_cobro'],
        'sort' => 1,
    ], [
        // F6: despachar SIN cobro un pedido con saldo pendiente (credito). Autoridad administrativa: ningun rol la trae por defecto.
        'key' => 'logistica.despachos.autorizar_credito',
        'name' => 'logistica::app.acl.autorizar-credito',
        'route' => $despachos,
        'sort' => 2,
    ], [
        // Cancelar lo pendiente de despacho (reserva liberada, historial con motivo). Ningun rol la trae por defecto.
        'key' => 'logistica.despachos.cancelar_pendiente',
        'name' => 'logistica::app.acl.cancelar-pendiente',
        'route' => [$despachos, 'admin.logistica.despachos.cancelar_pendiente'],
        'sort' => 3,
    ], [
        'key' => 'logistica.guias.archivo',
        'name' => 'logistica::app.acl.guia-archivo',
        'route' => [$despachos, 'admin.logistica.guias.archivo.guardar'],
        'sort' => 2,
    ], [
        'key' => 'logistica.guias.corregir',
        'name' => 'logistica::app.acl.guia-corregir',
        'route' => [$despachos, 'admin.logistica.guias.corregir', 'admin.logistica.guias.cambiar_envio.contexto', 'admin.logistica.guias.cambiar_envio'],
        'sort' => 3,
    ], [
        'key' => 'logistica.guias.ver',
        'name' => 'logistica::app.acl.guia-ver',
        'route' => [$despachos, 'admin.logistica.guias.archivo'],
        'sort' => 1,
    ], [
        'key' => 'logistica.guias',
        'name' => 'logistica::app.acl.guias',
        'route' => $despachos,
        'sort' => 3,
    ], [
        // BODEGA: pedir autorizacion de stock con el conteo fisico. Nunca corrige inventario.
        'key' => 'logistica.stock.solicitar',
        'name' => 'logistica::app.acl.stock-solicitar',
        'route' => [$despachos, 'admin.logistica.stock.solicitar'],
        'sort' => 1,
    ], [
        // ADMINISTRADOR: regularizar (subir al conteo fisico) o rechazar; tambien en una sola operacion.
        'key' => 'logistica.stock.regularizar',
        'name' => 'logistica::app.acl.stock-regularizar',
        'route' => [$despachos, 'admin.logistica.stock.directa', 'admin.logistica.incidencias.regularizar', 'admin.logistica.incidencias.rechazar'],
        'sort' => 2,
    ], [
        // Ver incidencias (pestaña de Despachos) y su detalle de revision.
        'key' => 'logistica.stock',
        'name' => 'logistica::app.acl.stock',
        'route' => [$despachos, 'admin.logistica.incidencias.detalle'],
        'sort' => 4,
    ], [
        // Va DESPUES de las que usan la bandeja como relleno: es la que autoriza `despachos` y su contexto.
        'key' => 'logistica.despachos',
        'name' => 'logistica::app.acl.despachos',
        // E4: «Agregar guia» la usa quien ve Despachos (el servicio exige despachar, ver guias o la propiedad del pedido).
        'route' => [$despachos, 'admin.logistica.despachos.contexto', 'admin.logistica.despachos.mensajes.opciones', 'admin.logistica.despachos.mensajes.mensaje', 'admin.logistica.guias.agregar'],
        'sort' => 1,
    ], [
        // ADMIN: cerrar una liquidacion de cuenta corriente (queda a nombre de quien la confirma).
        'key' => 'logistica.cuentas.liquidar',
        'name' => 'logistica::app.acl.cuentas-liquidar',
        'route' => [$cuentas, 'admin.logistica.cuentas.liquidar'],
        'sort' => 1,
    ], [
        // ADMIN: ajustes, costos de devolucion y resolver envios «Requiere revision». Nunca editar un saldo.
        'key' => 'logistica.cuentas.ajustar',
        'name' => 'logistica::app.acl.cuentas-ajustar',
        'route' => [$cuentas, 'admin.logistica.cuentas.ajustar', 'admin.logistica.cuentas.revision'],
        'sort' => 2,
    ], [
        // Conciliación 99 Envíos · ADMIN: aprobar cobros, recepción bancaria/reverso, distribuir retiros, cortes y tolerancias. Los servicios
        // exigen ADEMÁS el rol administrador (Cargues doc 21 §9): un rol con esta clave pero sin ser administrador no escribe nada.
        'key' => 'logistica.cuentas.conciliacion_99.aprobar',
        'name' => 'logistica::app.acl.conciliacion-99-aprobar',
        'route' => [$c99, 'admin.logistica.conciliacion99.lote', 'admin.logistica.conciliacion99.aprobar', 'admin.logistica.conciliacion99.descartar',
            'admin.logistica.conciliacion99.reabrir', 'admin.logistica.conciliacion99.reclasificar', 'admin.logistica.conciliacion99.recepcion',
            'admin.logistica.conciliacion99.reverso', 'admin.logistica.conciliacion99.distribuir', 'admin.logistica.conciliacion99.cortes.crear',
            'admin.logistica.conciliacion99.cortes.recalcular', 'admin.logistica.conciliacion99.cortes.estado', 'admin.logistica.conciliacion99.tolerancia',
            'admin.logistica.conciliacion99.distribucion.reversar', 'admin.logistica.conciliacion99.justificar', 'admin.logistica.conciliacion99.justificacion.reversar',
            'admin.logistica.conciliacion99.vincular', 'admin.logistica.conciliacion99.desvincular'],
        'sort' => 4,
    ], [
        // Conciliación 99 Envíos · consulta (panel, guías, movimientos, retiros, cortes y comprobantes). Va después de su hija.
        'key' => 'logistica.cuentas.conciliacion_99',
        'name' => 'logistica::app.acl.conciliacion-99',
        'route' => [$c99, 'admin.logistica.conciliacion99.comprobante'],
        'sort' => 3,
    ], [
        // Va DESPUES de sus hijas (que usan el listado como relleno): ver cuentas, movimientos, cuadre e historico (BODEGA y ADMIN).
        'key' => 'logistica.cuentas',
        'name' => 'logistica::app.acl.cuentas',
        'route' => [$cuentas, 'admin.logistica.cuentas.contexto', 'admin.logistica.cuentas.liquidacion'],
        'sort' => 5,
    ], [
        'key' => 'logistica.transportadoras.manage',
        'name' => 'logistica::app.acl.gestionar',
        'route' => [$catalogo, 'admin.logistica.transportadoras.store', 'admin.logistica.transportadoras.estado', 'admin.logistica.transportadoras.capacidades', 'admin.logistica.tarifas.store', 'admin.logistica.zonas_locales.guardar', 'admin.logistica.zonas_locales.ciudades.agregar', 'admin.logistica.zonas_locales.ciudades.quitar', 'admin.logistica.zonas_locales.tarifas.store'],
        'sort' => 1,
    ], [
        'key' => 'logistica.zonas_locales',
        'name' => 'logistica::app.acl.zonas_locales',
        'route' => ['admin.logistica.zonas_locales.index', 'admin.logistica.zonas_locales.estado', 'admin.logistica.zonas_locales.municipios'],
        'sort' => 5,
    ], [
        'key' => 'logistica.transportadoras',
        'name' => 'logistica::app.acl.transportadoras',
        'route' => $catalogo,
        'sort' => 4,
    ], [
        // Posventa · BODEGA y ADMIN: registrar y recibir devoluciones y cambios dentro de las reglas, y completar el cambio.
        'key' => 'logistica.posventa.registrar',
        'name' => 'logistica::app.acl.posventa-registrar',
        'route' => [$posventa, 'admin.logistica.posventa.clientes', 'admin.logistica.posventa.devolvibles', 'admin.logistica.posventa.variantes', 'admin.logistica.posventa.previsualizar', 'admin.logistica.posventa.guardar', 'admin.logistica.posventa.recibir', 'admin.logistica.posventa.completar'],
        'sort' => 2,
    ], [
        // Posventa · ADMIN: aprobar o rechazar una excepcion (fuera de plazo, garantia, retracto, error de despacho) y regularizar lo fiscal.
        'key' => 'logistica.posventa.aprobar',
        'name' => 'logistica::app.acl.posventa-aprobar',
        'route' => [$posventa, 'admin.logistica.posventa.aprobar', 'admin.logistica.posventa.rechazar', 'admin.logistica.posventa.fiscal'],
        'sort' => 3,
    ], [
        // Posventa · ADMIN: anular con motivo, solo si nada consumio su efecto (tambien anula intercambios con terceros).
        'key' => 'logistica.posventa.anular',
        'name' => 'logistica::app.acl.posventa-anular',
        'route' => [$posventa, 'admin.logistica.posventa.anular', 'admin.logistica.posventa.intercambios.anular'],
        'sort' => 4,
    ], [
        // Posventa · BODEGA y ADMIN: intercambiar prendas con otro negocio (sale/entra de inventario de una vez).
        'key' => 'logistica.posventa.intercambiar',
        'name' => 'logistica::app.acl.posventa-intercambiar',
        'route' => ['admin.logistica.posventa.intercambios.variantes', 'admin.logistica.posventa.intercambios.guardar'],
        'sort' => 5,
    ], [
        // Va DESPUES de sus hijas (que usan el listado como relleno): ver la bandeja de posventa y su detalle.
        'key' => 'logistica.posventa',
        'name' => 'logistica::app.acl.posventa',
        'route' => [$posventa, 'admin.logistica.posventa.detalle', 'admin.logistica.posventa.intercambios.index'],
        'sort' => 1,
    ], [
        'key' => 'logistica',
        'name' => 'logistica::app.acl.logistica',
        'route' => $bandeja,
        'sort' => 12,
    ],
];
