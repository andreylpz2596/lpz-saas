<?php

use ByLopez\Logistica\DataObjects\SolicitudCambioEnvio;
use ByLopez\Logistica\DataObjects\SolicitudEventoEnvio;
use ByLopez\Logistica\Enums\FuenteEventoLogistico;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Guia;
use ByLopez\Logistica\Models\GuiaCorreccion;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Entregas\RegistrarEntregaService;
use ByLopez\Logistica\Services\Guias\CambiarEnvioService;
use ByLopez\VentasAsesor\Enums\CanalVenta;
use ByLopez\VentasAsesor\Enums\EstadoAtribucion;
use ByLopez\VentasAsesor\Enums\MecanismoCreacion;
use ByLopez\VentasAsesor\Enums\OrigenPropiedadComercial;
use ByLopez\VentasAsesor\Enums\TipoPropiedadComercial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';
require_once __DIR__.'/../helpersDomicilios.php';

uses(TestCase::class);

/*
| 2026-12-11 CAMBIAR ENVÍO tras despachar (pedido 471: decía domicilio local con Jeison y salió por Inter Rapidísimo). Reglas de
| Camilo: asesora (sus pedidos) y administrador; hasta que haya entrega; pasar a una transportadora nacional = «como los
| nacionales» (el domicilio sale del pedido y el cliente paga el flete al recibir). No toca prendas, inventario ni despacho.
| Datos sintéticos en la transacción de la prueba (base exclusiva de la rama).
*/

beforeEach(fn () => Storage::fake('private'));

/** Pedido de domicilio local (total 116.000 = 100.000 + domicilio 16.000) con factura pendiente, despachado con Jeison (GI). */
function ce_local(array $c, float $domicilio = 16000.0): array
{
    log6_municipio('11001');
    $e = log2_pedido(2, ['envio' => 'domicilio_local', 'total' => 100000 + $domicilio]);
    DB::table('orders')->where('id', $e['pedido']->id)->update([
        'shipping_title' => 'Domicilio local - Domicilio local',
        'shipping_amount' => $domicilio, 'base_shipping_amount' => $domicilio,
        'shipping_amount_incl_tax' => $domicilio, 'base_shipping_amount_incl_tax' => $domicilio,
    ]);
    $factura = DB::table('invoices')->insertGetId([
        'order_id' => $e['pedido']->id, 'state' => 'pending', 'total_qty' => 2,
        'grand_total' => 100000 + $domicilio, 'base_grand_total' => 100000 + $domicilio,
        'shipping_amount' => $domicilio, 'base_shipping_amount' => $domicilio,
        'shipping_amount_incl_tax' => $domicilio, 'base_shipping_amount_incl_tax' => $domicilio,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $guia = log6_despachar($e, $c['jeison'], ['numeroGuia' => '', 'origenGuia' => '', 'recaudoEsperado' => (string) (100000 + $domicilio)]);

    return $e + ['guia' => $guia, 'factura' => $factura];
}

function ce_s(Guia $g, array $o = []): SolicitudCambioEnvio
{
    return new SolicitudCambioEnvio(...$o + [
        'guiaId' => (int) $g->id, 'transportadora' => 'INTER_RAPIDISIMO', 'numeroGuia' => null, 'guiaPendiente' => true,
        'valorFlete' => null, 'cobroCliente' => null, 'motivo' => 'Salió por Inter Rapidísimo',
    ]);
}

function ce_asesora(bool $corregir = true)
{
    return f03b_admin('custom', array_merge(
        ['ventas_asesor', 'ventas_asesor.operar_como_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_own'],
        $corregir ? ['logistica', 'logistica.guias', 'logistica.guias.ver', 'logistica.guias.corregir'] : [],
    ));
}

function ce_atribuir(int $orderId, $asesor): void
{
    DB::table('bylopez_va_order_attributions')->insert([
        'order_id' => $orderId, 'advisor_id' => $asesor->id, 'advisor_name_snapshot' => $asesor->name,
        'commercial_owner_type' => TipoPropiedadComercial::ASESOR->value, 'commercial_owner_source' => OrigenPropiedadComercial::AUTO_ASESOR->value,
        'sales_channel' => CanalVenta::WHATSAPP->value, 'creation_source' => MecanismoCreacion::VENTAS_ASESOR->value,
        'attribution_status' => EstadoAtribucion::COMPLETA->value, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('CE-1 domicilio local con Jeison → Inter con guía pendiente: como los nacionales (domicilio fuera del pedido y de la factura), recaudo ajustado, historial', function () {
    $c = log6_catalogo();
    $e = ce_local($c);
    $id = (int) $e['pedido']->id;
    $inventario = (int) DB::table('product_inventories')->where('product_id', $e['item']->product_id)->sum('qty');

    expect($e['guia']->esInterna())->toBeTrue()->and((float) $e['guia']->recaudo_esperado)->toBe(116000.0)
        ->and(DB::table('bylopez_lg_transportadoras')->where('codigo', 'INTER_RAPIDISIMO')->value('tipo'))->toBe('transportadora');

    $r = app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($e['guia']));
    $g = $e['guia']->fresh();
    $pedido = DB::table('orders')->find($id);
    $factura = DB::table('invoices')->find($e['factura']);
    $hist = GuiaCorreccion::query()->where('guia_id', $g->id)->sole();

    expect($r['cambio_tipo'])->toBeTrue()
        ->and($r['total_anterior'])->toBe(116000.0)
        ->and($r['total_nuevo'])->toBe(100000.0)
        // Pedido y factura: sin domicilio, método nacional.
        ->and($pedido->shipping_method)->toBe('envio_nacional')
        ->and((float) $pedido->base_shipping_amount)->toBe(0.0)
        ->and((float) $pedido->base_grand_total)->toBe(100000.0)
        ->and((float) $pedido->grand_total)->toBe(100000.0)
        ->and((float) $factura->base_grand_total)->toBe(100000.0)
        ->and((float) $factura->base_shipping_amount)->toBe(0.0)
        // Guía: Inter, pendiente, sin GI, el cliente paga el flete al recibir; recaudo baja lo mismo que el total.
        ->and($g->transportadora_codigo)->toBe('INTER_RAPIDISIMO')
        ->and($g->esPendiente())->toBeTrue()
        ->and($g->numero_guia)->toBeNull()
        ->and($g->consecutivo_interno)->toBeNull()
        ->and($g->origen_guia->value)->toBe('directa_transportadora')
        ->and($g->flete_pagador->value)->toBe('cliente_al_recibir')
        ->and($g->condicion_envio)->toBe('por_pagar')
        ->and((bool) $g->liquida_cuenta_corriente)->toBeFalse()
        ->and((float) $g->recaudo_esperado)->toBe(100000.0)
        // Shipment: solo el texto de la guía.
        ->and(DB::table('shipments')->where('id', $g->shipment_id)->value('carrier_code'))->toBe('INTER_RAPIDISIMO')
        ->and((string) DB::table('shipments')->where('id', $g->shipment_id)->value('track_number'))->toBe('')
        // Historial con el antes y el después.
        ->and($hist->tipo)->toBe('cambio_envio')
        ->and($hist->transportadora_anterior)->toBe($c['jeison']->codigo)
        ->and($hist->numero_anterior)->toStartWith('GI-')
        ->and($hist->numero_nuevo)->toBeNull()
        ->and($hist->detalle['antes']['cobro_cliente'] ?? null)->toEqual(16000)
        ->and($hist->motivo)->toBe('Salió por Inter Rapidísimo')
        // Prendas, cantidades, inventario y despacho intactos; Jeison sin movimientos de cuenta de este envío.
        ->and((int) DB::table('order_items')->where('order_id', $id)->sum('qty_shipped'))->toBe(2)
        ->and((int) DB::table('product_inventories')->where('product_id', $e['item']->product_id)->sum('qty'))->toBe($inventario)
        ->and(DB::table('shipments')->where('order_id', $id)->count())->toBe(1)
        ->and(DB::table('bylopez_lg_cuenta_movimientos')->where('shipment_id', $g->shipment_id)->where('transportadora_id', $c['jeison']->id)->whereNull('revierte_id')->whereNotExists(fn ($q) => $q->from('bylopez_lg_cuenta_movimientos as r')->whereColumn('r.revierte_id', 'bylopez_lg_cuenta_movimientos.id'))->count())->toBe(0);

    // Luego llega la guía de Inter: «Agregar guía» de siempre (el flete lo escribe quien la agrega si salió sin flete).
    expect($g->valor_flete)->toBeNull();
});

test('CE-2 Jeison no fue → Brian: misma clase, se conserva la GI, el total no cambia y el flete toma la tarifa de Brian', function () {
    $c = log6_catalogo();
    $e = ce_local($c);
    $gi = $e['guia']->numero_guia;

    $r = app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($e['guia'], ['transportadora' => $c['brian']->codigo, 'guiaPendiente' => false, 'motivo' => 'Jeison no pasó']));
    $g = $e['guia']->fresh();

    expect($r['cambio_tipo'])->toBeFalse()
        ->and($r['total_nuevo'])->toBe(116000.0)
        ->and($g->transportadora_codigo)->toBe($c['brian']->codigo)
        ->and($g->numero_guia)->toBe($gi)
        ->and($g->esInterna())->toBeTrue()
        ->and((float) $g->valor_flete)->toBe(12000.0)
        ->and((float) $g->recaudo_esperado)->toBe(116000.0)
        ->and(DB::table('orders')->where('id', $e['pedido']->id)->value('shipping_method'))->toBe('domicilio_local');

    // Repetir exactamente lo mismo no es un cambio.
    expect(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($g, ['transportadora' => $c['brian']->codigo, 'guiaPendiente' => false]))))->toBe(Invalida::CAMBIO_ENVIO_SIN_CAMBIOS);
});

test('CE-3 nacional (Inter con número) → domiciliario: exige el domicilio que paga el cliente; genera GI nueva y suma el domicilio', function () {
    $c = log6_catalogo();
    log6_municipio('11001');
    $e = log2_pedido(1, ['envio' => 'envio_nacional', 'total' => 100000]);
    $guia = app(DespachoService::class)->despachar(log2_bodega(), log2_s($e, ['recaudoEsperado' => '100000']))->guia;
    $s = fn (array $o = []) => ce_s($guia, $o + ['transportadora' => $c['jeison']->codigo, 'guiaPendiente' => false, 'motivo' => 'Lo lleva Jeison']);

    expect(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), $s())))->toBe(Invalida::DATOS_INVALIDOS)
        ->and($guia->fresh()->transportadora_codigo)->toBe('INTER_RAPIDISIMO');

    $r = app(CambiarEnvioService::class)->cambiar(ce_admin(), $s(['cobroCliente' => '12.000']));
    $g = $guia->fresh();

    expect($r['total_nuevo'])->toBe(112000.0)
        ->and(DB::table('orders')->where('id', $e['pedido']->id)->value('shipping_method'))->toBe('domicilio_local')
        ->and((float) DB::table('orders')->where('id', $e['pedido']->id)->value('base_shipping_amount'))->toBe(12000.0)
        ->and($g->numero_guia)->toStartWith('GI-')
        ->and($g->esInterna())->toBeTrue()
        ->and($g->flete_pagador->value)->toBe('bylopez')
        ->and((float) $g->valor_flete)->toBe(10000.0)
        ->and((float) $g->recaudo_esperado)->toBe(112000.0);
});

test('CE-4 límite: pedido cancelado o recaudo liquidado bloquean (sin escribir nada)', function () {
    $c = log6_catalogo();

    $cancelado = ce_local($c);
    DB::table('orders')->where('id', $cancelado['pedido']->id)->update(['status' => 'canceled']);
    expect(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($cancelado['guia']))))->toBe(Invalida::ENVIO_NO_CAMBIABLE);

    $entregado = ce_local($c);
    $servicio = app(CambiarEnvioService::class);
    expect($servicio->bloqueo($entregado['guia']))->toBeNull();

    DB::table('bylopez_lg_guias')->where('id', $entregado['guia']->id)->update(['recaudo_estado' => 'liquidado']);
    expect($servicio->bloqueo($entregado['guia']->fresh()))->toBe('liquidado')
        ->and(log2_error(fn () => $servicio->cambiar(ce_admin(), ce_s($entregado['guia']->fresh()))))->toBe(Invalida::ENVIO_NO_CAMBIABLE)
        ->and(GuiaCorreccion::query()->whereIn('guia_id', [$cancelado['guia']->id, $entregado['guia']->id])->count())->toBe(0)
        ->and(DB::table('orders')->where('id', $entregado['pedido']->id)->value('shipping_method'))->toBe('domicilio_local');
});

test('CE-5 cobro: factura pagada o pagos mayores al total nuevo impiden QUITAR el domicilio; cambiar dentro de la misma clase sí se permite', function () {
    $c = log6_catalogo();

    $pagada = ce_local($c);
    DB::table('invoices')->where('id', $pagada['factura'])->update(['state' => 'paid']);
    expect(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($pagada['guia']))))->toBe(Invalida::COBRO_ENVIO_PEDIDO_PAGADO);
    app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($pagada['guia'], ['transportadora' => $c['brian']->codigo, 'guiaPendiente' => false]));
    expect($pagada['guia']->fresh()->transportadora_codigo)->toBe($c['brian']->codigo);

    $abonada = ce_local($c);
    DB::table('order_transactions')->insert([
        'transaction_id' => 'ce5-'.uniqid(), 'status' => 'paid', 'type' => 'cashondelivery', 'payment_method' => 'cashondelivery',
        'amount' => 110000, 'invoice_id' => $abonada['factura'], 'order_id' => $abonada['pedido']->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    expect(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($abonada['guia']))))->toBe(Invalida::COBRO_ENVIO_SUPERA_PAGADO)
        ->and((float) DB::table('orders')->where('id', $abonada['pedido']->id)->value('base_grand_total'))->toBe(116000.0)
        ->and($abonada['guia']->fresh()->transportadora_codigo)->toBe($c['jeison']->codigo);
});

test('CE-6 con varias guías no cambia el tipo (el cobro es del pedido entero); motivo obligatorio', function () {
    $c = log6_catalogo();
    log6_municipio('11001');
    $e = log2_pedido(2, ['envio' => 'domicilio_local', 'total' => 116000]);
    DB::table('orders')->where('id', $e['pedido']->id)->update(['shipping_amount' => 16000, 'base_shipping_amount' => 16000]);
    $una = log6_despachar($e, $c['jeison'], ['unidades' => [$e['item']->id => 1], 'numeroGuia' => '', 'origenGuia' => '']);
    log6_despachar($e, $c['jeison'], ['unidades' => [$e['item']->id => 1], 'numeroGuia' => '', 'origenGuia' => '']);

    expect(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($una))))->toBe(Invalida::ENVIO_TIPO_CON_VARIAS_GUIAS)
        ->and(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($una, ['transportadora' => $c['brian']->codigo, 'guiaPendiente' => false, 'motivo' => '  ']))))->toBe(Invalida::MOTIVO_REQUERIDO);

    app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($una, ['transportadora' => $c['brian']->codigo, 'guiaPendiente' => false]));
    expect($una->fresh()->transportadora_codigo)->toBe($c['brian']->codigo);
});

test('CE-7 asesora: en SUS pedidos con permiso de corregir guías (ruta GET/POST); ajeno o sin permiso → 403; el detalle muestra el botón', function () {
    $c = log6_catalogo();
    $asesora = ce_asesora();
    $otra = ce_asesora();
    $propio = ce_local($c);
    $ajeno = ce_local($c);
    ce_atribuir((int) $propio['pedido']->id, $asesora);
    ce_atribuir((int) $ajeno['pedido']->id, $otra);

    $ruta = fn (array $e) => route('admin.ventas_asesor.pedidos.guia.cambiar_envio', ['pedido' => $e['pedido']->id, 'guia' => $e['guia']->id]);
    $datos = ['transportadora' => 'INTER_RAPIDISIMO', 'guia_pendiente' => '1', 'motivo' => 'Salió por Inter'];

    $ctx = $this->actingAs($asesora, 'admin')->getJson($ruta($propio))->assertOk()->json();
    expect($ctx['bloqueo'])->toBeNull()
        ->and($ctx['actual']['metodo'])->toBe('domicilio_local')
        ->and((float) $ctx['actual']['total'])->toBe(116000.0)
        ->and(collect($ctx['transportadoras'])->firstWhere('codigo', 'INTER_RAPIDISIMO')['metodo'])->toBe('envio_nacional')
        ->and(collect($ctx['transportadoras'])->firstWhere('codigo', $c['brian']->codigo)['metodo'])->toBe('domicilio_local');

    $this->actingAs($asesora, 'admin')->postJson($ruta($ajeno), $datos)->assertStatus(403)->assertJson(['codigo' => Invalida::SIN_PERMISO]);
    $this->actingAs(ce_asesora(false), 'admin')->getJson($ruta($propio))->assertStatus(403);

    $html = $this->actingAs($asesora, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $propio['pedido']->id]))->assertOk()->getContent();
    expect($html)->toContain('data-cambiar-envio')->toContain('data-url="'.$ruta($propio).'"')->toContain('id="v-logistica-cambiar-envio-template"');

    $this->actingAs($asesora, 'admin')->postJson($ruta($propio), $datos)
        ->assertOk()->assertJson(['ok' => true, 'cambio_tipo' => true]);

    expect($propio['guia']->fresh()->transportadora_codigo)->toBe('INTER_RAPIDISIMO')
        ->and($ajeno['guia']->fresh()->transportadora_codigo)->toBe($c['jeison']->codigo)
        ->and(GuiaCorreccion::query()->where('guia_id', $propio['guia']->id)->value('actor_admin_id'))->toBe((int) $asesora->id);
});

function ce_admin()
{
    return f03b_admin('all');
}

test('CE-8 hasta que haya entrega: con la entrega registrada ya no se cambia (ni la ventana lo ofrece)', function () {
    $c = log6_catalogo();
    $e = ce_local($c);
    $items = DB::table('shipment_items')->where('shipment_id', $e['guia']->shipment_id)->whereNotNull('order_item_id')->where('qty', '>', 0)
        ->pluck('qty', 'id')->map(fn ($q) => (int) $q)->all();

    app(RegistrarEntregaService::class)->registrar(ce_admin(), new SolicitudEventoEnvio(
        shipmentId: (int) $e['guia']->shipment_id, orderId: (int) $e['pedido']->id, fecha: now()->toDateString(), items: $items,
        fuente: FuenteEventoLogistico::SUPERVISOR_MANUAL, idempotencyKey: 'ce8-'.uniqid(),
    ));

    $ctx = app(CambiarEnvioService::class)->contexto(ce_admin(), (int) $e['guia']->id);

    expect(app(CambiarEnvioService::class)->bloqueo($e['guia']->fresh()))->toBe('entregado')
        ->and($ctx['bloqueo'])->toContain(trans('logistica::app.cambiar-envio.causas.entregado'))
        ->and(log2_error(fn () => app(CambiarEnvioService::class)->cambiar(ce_admin(), ce_s($e['guia']->fresh()))))->toBe(Invalida::ENVIO_NO_CAMBIABLE)
        ->and($e['guia']->fresh()->transportadora_codigo)->toBe($c['jeison']->codigo);
});

test('CE-9 puerta de Logística (cajón «Envío del pedido»): mismo servicio, permiso de corregir guías, el cajón ofrece el botón y la ventana', function () {
    $c = log6_catalogo();
    $e = ce_local($c);
    $ruta = route('admin.logistica.guias.cambiar_envio', ['guia' => $e['guia']->id]);
    $ctxRuta = route('admin.logistica.guias.cambiar_envio.contexto', ['guia' => $e['guia']->id]);

    $this->actingAs(ce_asesora(false), 'admin')->getJson($ctxRuta)->assertStatus(401);

    $ctx = $this->actingAs(ce_admin(), 'admin')->getJson($ctxRuta)->assertOk()->json();
    expect($ctx['bloqueo'])->toBeNull()
        ->and(collect($ctx['transportadoras'])->firstWhere('codigo', 'INTER_RAPIDISIMO')['metodo'])->toBe('envio_nacional');

    $html = $this->actingAs(ce_admin(), 'admin')->get(route('admin.logistica.despachos.index', ['estado' => 'todos']))->assertOk()->getContent();
    expect($html)->toContain('url-cambiar-envio="'.route('admin.logistica.guias.cambiar_envio', ['guia' => '__ID__']).'"')
        ->and(substr_count($html, 'id="v-logistica-cambiar-envio-template"'))->toBe(1)
        ->and(substr_count($html, '<v-logistica-cambiar-envio'))->toBe(1);

    // Sin motivo no cambia nada; con motivo cambia y deja el historial a nombre de quien lo hizo.
    $this->actingAs(ce_admin(), 'admin')->postJson($ruta, ['transportadora' => 'INTER_RAPIDISIMO', 'guia_pendiente' => '1'])->assertStatus(422);
    expect($e['guia']->fresh()->transportadora_codigo)->toBe($c['jeison']->codigo);

    $this->actingAs(ce_admin(), 'admin')->postJson($ruta, ['transportadora' => 'INTER_RAPIDISIMO', 'guia_pendiente' => '1', 'motivo' => 'Salió por Inter'])
        ->assertOk()->assertJson(['ok' => true, 'cambio_tipo' => true]);

    expect($e['guia']->fresh()->transportadora_codigo)->toBe('INTER_RAPIDISIMO')
        ->and(GuiaCorreccion::query()->where('guia_id', $e['guia']->id)->exists())->toBeTrue();
});
