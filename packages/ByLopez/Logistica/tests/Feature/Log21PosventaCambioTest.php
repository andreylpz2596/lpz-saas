<?php

use ByLopez\Logistica\DataObjects\SolicitudPosventa;
use ByLopez\Logistica\Enums\EstadoPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Services\Posventa\CompletarCambioPosventaService;
use ByLopez\Logistica\Services\Posventa\PrevisualizarPosventaService;
use ByLopez\Logistica\Services\Posventa\RegistrarPosventaService;
use ByLopez\VentasAsesor\Enums\TipoOperacionPedido;
use ByLopez\VentasAsesor\Models\ComisionLinea;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../../../VentasAsesor/tests/helpersCom4.php';

uses(TestCase::class);

/*
| POSVENTA PV-2 · CAMBIO DE PRENDA con ventas reales (configurables, entrega en bodega, precio por grupo, pedido de cambio tipo `cambio`).
|
| Venta original: 6 u. a 10.000 = 60.000. El cliente devuelve 2 u. (20.000) y se lleva 2 u. de otra prenda a 13.000 (26.000):
|   diferencia COMERCIAL = +6.000. Lo que se COBRA es el saldo del pedido de cambio tras aplicar el credito REAL:
|   pagado 60.000 → credito 20.000 → cobra 6.000 · sin pago → credito 0 → el cambio queda debiendo 26.000 · pagado 50.000 → credito 10.000 → 16.000.
*/

if (! defined('PV_BODEGA')) {
    define('PV_BODEGA', ['logistica', 'logistica.posventa', 'logistica.posventa.ver', 'logistica.posventa.registrar']);
}

/**
 * @return array{e: array, p1: mixed, item: int, nuevo: mixed, variante2: mixed}
 */
function pvx_escenario(?float $pagado = null): array
{
    $e = com4_escenario('10', 1000);

    // Como en la operacion real, una transferencia nace con la factura PENDIENTE (la base de pruebas la deja pagada y Cartera
    // marcaria el pedido «requiere revision»: factura pagada sin evidencia de dinero).
    DB::table('core_config')->where('code', 'sales.payment_methods.moneytransfer.invoice_status')->update(['value' => 'pending']);
    Illuminate\Support\Facades\Cache::flush();

    $p1 = com4_vender($e, 6);

    if ($pagado !== null) {
        com4_pagar($p1, $pagado);
    }

    // F6: un pedido con saldo no sale en silencio. El fixture lo entrega con credito autorizado (decision de administracion).
    if ($pagado === null || $pagado < 60000.0) {
        app(ByLopez\Logistica\Services\Despachos\DisposicionCobroService::class)->registrar(f03b_admin('all'), (int) $p1->id, 'credito_autorizado', 'Fixture de posventa: credito autorizado');
    }

    com4_entregar($p1);   // entregar en bodega + validacion del administrador

    $nuevo = f03b_configurable(13000.0);
    $variante2 = $nuevo->variants()->first();
    f03b_stock($variante2, 50);
    com_costo($variante2, 6000.0);

    return ['e' => $e, 'p1' => $p1, 'item' => (int) DB::table('order_items')->where('order_id', $p1->id)->whereNull('parent_id')->value('id'), 'nuevo' => $nuevo, 'variante2' => $variante2];
}

function pvx_cambio(array $s, int $devuelve = 2, int $nuevas = 2, array $extra = []): Posventa
{
    return app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(...$extra + [
        'customerId' => (int) $s['p1']->customer_id, 'tipo' => Posventa::TIPO_CAMBIO, 'categoria' => 'cambio_comercial', 'canal' => Posventa::CANAL_MOSTRADOR,
        'lineas' => [$s['item'] => $devuelve], 'salidas' => [(int) $s['variante2']->id => $nuevas], 'motivo' => 'Cambia por otra prenda',
        'idempotencyKey' => 'pvx-'.Str::uuid(), 'recibirAhora' => true,
    ]))->posventa;
}

function pvx_completar(int $posventaId, ?array $cobro = null, bool $entregar = false, $actor = null): Posventa
{
    $actor ??= f03b_admin('all');

    return f03f_sinCommitPrematuro(fn () => app(CompletarCambioPosventaService::class)->completar($actor, $posventaId, $cobro, $entregar))->posventa;
}

function pvx_saldo(int $orderId): object
{
    return app(CarteraConsultaService::class)->saldosDePedidos([$orderId])[$orderId];
}

test('PV-21 CAMBIO con excedente, pedido PAGADO (60.000): credito real 20.000 + cobro de 6.000 en el acto + entrega; el pedido de cambio no comisiona', function () {
    $s = pvx_escenario(60000.0);
    $stockOriginal = (int) DB::table('product_inventories')->where('product_id', $s['e']['variante']->id)->sum('qty');
    $stockNuevo = (int) DB::table('product_inventories')->where('product_id', $s['variante2']->id)->sum('qty');

    $p = pvx_cambio($s);

    expect($p->estado)->toBe(EstadoPosventa::RECIBIDA)
        ->and((int) DB::table('product_inventories')->where('product_id', $s['e']['variante']->id)->sum('qty'))->toBe($stockOriginal + 2)
        ->and((int) DB::table('product_inventories')->where('product_id', $s['variante2']->id)->sum('qty'))->toBe($stockNuevo)   // lo nuevo NO sale hasta completar
        ->and(app(CreditoClienteService::class)->dePedido((int) $s['p1']->id)['disponible'])->toBe(20000.0);

    $p = pvx_completar($p->id, ['medio' => 'efectivo', 'monto' => '6000', 'referencia' => null], entregar: true);
    $c = $p->financiero['cambio'];
    $cambio = DB::table('orders')->where('id', $p->order_cambio_id)->first();
    $saldoCambio = pvx_saldo((int) $p->order_cambio_id);
    $credito = app(CreditoClienteService::class)->dePedido((int) $s['p1']->id);

    expect($p->estado)->toBe(EstadoPosventa::COMPLETADA)
        ->and((float) $cambio->base_grand_total)->toBe(26000.0)
        ->and(DB::table('bylopez_va_clasificaciones_pedido')->where('order_id', $cambio->id)->value('tipo_operacion'))->toBe('cambio')
        ->and((float) $c['total_cambio'])->toBe(26000.0)->and((float) $c['credito_aplicado'])->toBe(20000.0)->and((float) $c['cobrado_en_el_acto'])->toBe(6000.0)
        ->and((float) $c['saldo_pendiente'])->toBe(0.0)->and((float) $c['diferencia_comercial'])->toBe(6000.0)->and($c['entregado'])->toBeTrue()
        ->and($saldoCambio->saldo)->toBe(0.0)
        // El credito aplicado es compensacion, NO dinero nuevo: el dinero real del cambio es solo el cobro de 6.000.
        ->and($saldoCambio->creditoAplicado)->toBe(20000.0)
        ->and($credito['aplicado'])->toBe(20000.0)->and($credito['disponible'])->toBe(0.0)
        // La prenda nueva SI salio de bodega por el despacho nativo.
        ->and((int) DB::table('product_inventories')->where('product_id', $s['variante2']->id)->sum('qty'))->toBe($stockNuevo - 2)
        // El cambio no comisiona por si mismo.
        ->and(ComisionLinea::query()->where('order_id', $cambio->id)->count())->toBe(0);
});

test('PV-22 CAMBIO con pedido SIN PAGAR: no hay credito ficticio; quedan 40.000 en el original y 26.000 en el cambio (total pendiente 66.000 vs 60.000 originales)', function () {
    $s = pvx_escenario(null);
    $p = pvx_cambio($s);

    expect(app(CreditoClienteService::class)->dePedido((int) $s['p1']->id)['disponible'])->toBe(0.0)
        ->and(pvx_saldo((int) $s['p1']->id)->saldo)->toBe(40000.0);

    $p = pvx_completar($p->id, null, entregar: true);
    $c = $p->financiero['cambio'];

    expect((float) $c['credito_aplicado'])->toBe(0.0)
        ->and((float) $c['saldo_pendiente'])->toBe(26000.0)
        ->and($c['entregado'])->toBeFalse()                     // con saldo y sin cobro no sale solo: las reglas de cobro de Despachos mandan
        ->and(pvx_saldo((int) $p->order_cambio_id)->saldo)->toBe(26000.0)
        ->and(pvx_saldo((int) $s['p1']->id)->saldo + pvx_saldo((int) $p->order_cambio_id)->saldo)->toBe(66000.0)
        ->and(DB::table('bylopez_va_creditos_cliente_movimientos')->count())->toBe(0);
});

test('PV-23 CAMBIO con pago PARCIAL (50.000): el credito es solo el exceso real (10.000); el cambio queda con 16.000', function () {
    $s = pvx_escenario(50000.0);
    $p = pvx_cambio($s);

    expect(app(CreditoClienteService::class)->dePedido((int) $s['p1']->id)['disponible'])->toBe(10000.0)
        ->and(pvx_saldo((int) $s['p1']->id)->saldo)->toBe(0.0);

    $p = pvx_completar($p->id);
    $c = $p->financiero['cambio'];

    expect((float) $c['credito_aplicado'])->toBe(10000.0)
        ->and((float) $c['saldo_pendiente'])->toBe(16000.0)
        ->and(pvx_saldo((int) $p->order_cambio_id)->saldo)->toBe(16000.0);
});

test('PV-24 cambio por una prenda de MENOR valor: el credito sobrante queda como saldo a favor real, sin duplicarse', function () {
    $s = pvx_escenario(60000.0);
    $barata = f03b_configurable(4000.0);
    $v = $barata->variants()->first();
    f03b_stock($v, 50);
    com_costo($v, 2000.0);

    $p = app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $s['p1']->customer_id, tipo: Posventa::TIPO_CAMBIO, categoria: 'cambio_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [$s['item'] => 2], salidas: [(int) $v->id => 2], motivo: 'Cambia por una mas barata', idempotencyKey: 'pvx-'.Str::uuid(), recibirAhora: true,
    ))->posventa;

    $p = pvx_completar($p->id, null, entregar: true);
    $credito = app(CreditoClienteService::class)->dePedido((int) $s['p1']->id);

    // Devolvio 20.000, se llevo 8.000: usa 8.000 de credito y quedan 12.000 a favor (no se pierde, no se duplica).
    expect((float) $p->financiero['cambio']['total_cambio'])->toBe(8000.0)
        ->and((float) $p->financiero['cambio']['credito_aplicado'])->toBe(8000.0)
        ->and($credito['generado'])->toBe(20000.0)->and($credito['usado'])->toBe(8000.0)->and($credito['disponible'])->toBe(12000.0)
        ->and(pvx_saldo((int) $p->order_cambio_id)->saldo)->toBe(0.0)
        ->and((float) $p->financiero['cambio']['diferencia_comercial'])->toBe(-12000.0);
});

test('PV-25 la vista previa separa INVENTARIO y FINANZAS, coincide con el resultado real y no escribe nada', function () {
    $s = pvx_escenario(50000.0);
    $stock = (int) DB::table('product_inventories')->where('product_id', $s['e']['variante']->id)->sum('qty');

    $v = app(PrevisualizarPosventaService::class)->previsualizar(
        f03b_admin('custom', PV_BODEGA), (int) $s['p1']->customer_id, [$s['item'] => 2], [(int) $s['variante2']->id => 2], 'cambio_comercial',
    );
    $f = $v['financiero'];

    expect($v['inventario']['entra'][0]['cantidad'])->toBe(2)
        ->and($v['inventario']['sale'][0]['cantidad'])->toBe(2)->and($v['inventario']['sale'][0]['stock_suficiente'])->toBeTrue()
        ->and($f['valor_historico_devuelto'])->toBe(20000.0)
        ->and($f['credito_real_generado'])->toBe(10000.0)
        ->and($f['valor_prendas_nuevas'])->toBe(26000.0)
        ->and($f['credito_aplicable'])->toBe(10000.0)
        ->and($f['saldo_pendiente_cambio'])->toBe(16000.0)
        ->and($f['diferencia_comercial'])->toBe(6000.0)
        ->and($f['pedidos_origen'][0]['saldo_antes'])->toBe(10000.0)       // 60.000 − 50.000 pagados
        ->and($f['pedidos_origen'][0]['saldo_despues'])->toBe(0.0)         // el nuevo valor neto (40.000) ya esta cubierto
        ->and($f['pedidos_origen'][0]['pagos_confirmados'])->toBe(50000.0)
        ->and($f['pedidos_origen'][0]['total_operativo_despues'])->toBe(40000.0)
        // No escribio nada.
        ->and(DB::table('bylopez_lg_posventas')->where('customer_id', $s['p1']->customer_id)->count())->toBe(0)
        ->and((int) DB::table('product_inventories')->where('product_id', $s['e']['variante']->id)->sum('qty'))->toBe($stock);

    // El resultado real coincide con la vista previa.
    $p = pvx_completar(pvx_cambio($s)->id);

    expect((float) $p->financiero['cambio']['credito_aplicado'])->toBe($f['credito_aplicable'])
        ->and((float) $p->financiero['cambio']['saldo_pendiente'])->toBe($f['saldo_pendiente_cambio']);
});

test('PV-26 sin stock vendible de la prenda nueva NO hay cambio (D-PV-14): ni la devolucion ni nada queda registrado', function () {
    $s = pvx_escenario(null);
    $stock = (int) DB::table('product_inventories')->where('product_id', $s['e']['variante']->id)->sum('qty');

    $error = null;

    try {
        pvx_cambio($s, 2, 51);   // hay 50
    } catch (Invalida $x) {
        $error = $x;
    }

    expect($error?->codigo)->toBe(Invalida::POSVENTA_SIN_STOCK)
        ->and($error->detalles['disponible'])->toBe(50)
        ->and(DB::table('bylopez_lg_posventas')->where('customer_id', $s['p1']->customer_id)->count())->toBe(0)
        ->and((int) DB::table('product_inventories')->where('product_id', $s['e']['variante']->id)->sum('qty'))->toBe($stock);
});

test('PV-27 completar es idempotente: repetirlo no crea otro pedido ni aplica el credito dos veces', function () {
    $s = pvx_escenario(60000.0);
    $p = pvx_cambio($s);

    $a = pvx_completar($p->id);
    $b = pvx_completar($p->id);

    expect($b->order_cambio_id)->toBe($a->order_cambio_id)
        ->and(DB::table('orders')->where('id', '>', $s['p1']->id)->where('customer_id', $s['p1']->customer_id)->count())->toBe(1)
        ->and(DB::table('bylopez_va_creditos_cliente_movimientos')->where('tipo', 'aplicacion')->count())->toBe(1)
        ->and(app(CreditoClienteService::class)->dePedido((int) $s['p1']->id)['usado'])->toBe(20000.0);
});

test('PV-28 quien solo tiene permisos de Bodega NO completa el cambio (no se eleva ningun privilegio) y la posventa queda RECIBIDA, recuperable', function () {
    $s = pvx_escenario(60000.0);
    $p = pvx_cambio($s);

    $fallo = null;

    try {
        pvx_completar($p->id, null, false, f03b_admin('custom', PV_BODEGA));
    } catch (Throwable $e) {
        $fallo = $e;
    }

    expect($fallo)->not->toBeNull()
        ->and(Posventa::query()->findOrFail($p->id)->estado)->toBe(EstadoPosventa::RECIBIDA)
        ->and(Posventa::query()->findOrFail($p->id)->order_cambio_id)->toBeNull()
        ->and(DB::table('bylopez_va_creditos_cliente_movimientos')->count())->toBe(0);

    // Quien si tiene los permisos de ventas lo reanuda y termina.
    $listo = pvx_completar($p->id);

    expect($listo->estado)->toBe(EstadoPosventa::COMPLETADA)->and($listo->order_cambio_id)->not->toBeNull();
});

test('PV-29 el tipo `cambio` solo lo crea una posventa: no se ofrece en Nueva venta y por texto se rechaza', function () {
    $e = com4_escenario('10', 1000);
    $borrador = f03f_borradorListo((int) $e['cliente']->id, $e['asesor'], [[$e['configurable'], $e['variante'], 1]]);

    expect(array_map(fn ($t) => $t->value, TipoOperacionPedido::seleccionables()))->not->toContain('cambio')
        ->and(TipoOperacionPedido::CAMBIO->comisionable())->toBeFalse()
        ->and(f03f_error(fn () => app(ByLopez\VentasAsesor\Services\Venta\ConfirmarVentaService::class)
            ->confirmar($borrador->id, f03b_admin('all'), f03f_total($borrador), null, 'cambio')))->not->toBeNull();
});

test('PV-35 LIMITE CONOCIDO (decision D-PV-15 pendiente): al devolver una prenda de un pedido de CAMBIO pagado con credito, solo el dinero real genera credito nuevo; el credito ya consumido NO se regenera', function () {
    $s = pvx_escenario(60000.0);
    $p = pvx_completar(pvx_cambio($s)->id, ['medio' => 'efectivo', 'monto' => '6000', 'referencia' => null], entregar: true);
    $cambioId = (int) $p->order_cambio_id;
    $itemCambio = (int) DB::table('order_items')->where('order_id', $cambioId)->whereNull('parent_id')->value('id');

    // El cambio costo 26.000: 20.000 con credito (compensacion) + 6.000 en efectivo. El cliente devuelve 1 de las 2 unidades (13.000).
    $segunda = app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $s['p1']->customer_id, tipo: Posventa::TIPO_DEVOLUCION, categoria: 'devolucion_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [$itemCambio => 1], motivo: 'Devuelve una prenda del cambio', idempotencyKey: 'pvx-'.Str::uuid(), recibirAhora: true,
    ))->posventa;

    $credito = app(CreditoClienteService::class)->dePedido($cambioId);

    // Devuelto 13.000. Por el pago (26.000 verificados) el credito economico seria 13.000, pero solo hay 6.000 de dinero REAL recibido en ese
    // pedido: los 20.000 restantes ya eran credito (compensacion, no dinero). D10 no inventa dinero: genera 6.000. Que pasa con los 7.000
    // restantes (reintegrar el credito original, o dejarlos) es una politica que decide el negocio; hoy NO se regeneran.
    expect((float) $segunda->financiero['valor_devuelto'])->toBe(13000.0)
        ->and($credito['economico'])->toBe(13000.0)
        ->and($credito['recibido'])->toBe(6000.0)
        ->and($credito['generado'])->toBe(6000.0)
        ->and($credito['disponible'])->toBe(6000.0);
});

test('PV-36 un cambio con prendas de DOS pedidos de origen y DOS prendas nuevas: el credito sale pedido por pedido (id ascendente), sin pasar del total del cambio', function () {
    $s = pvx_escenario(60000.0);                                  // P1: 6 u. pagadas y entregadas
    $p2 = com4_vender($s['e'], 4);
    com4_pagar($p2);                                              // P2: 4 u. (40.000) pagadas
    com4_entregar($p2);
    $item2 = (int) DB::table('order_items')->where('order_id', $p2->id)->whereNull('parent_id')->value('id');

    $barata = f03b_configurable(4000.0);
    $v3 = $barata->variants()->first();
    f03b_stock($v3, 50);
    com_costo($v3, 2000.0);

    // Devuelve 1 u. de cada pedido (10.000 + 10.000) y se lleva una de 13.000 y una de 4.000 (17.000).
    $p = app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $s['p1']->customer_id, tipo: Posventa::TIPO_CAMBIO, categoria: 'cambio_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [$s['item'] => 1, $item2 => 1], salidas: [(int) $s['variante2']->id => 1, (int) $v3->id => 1],
        motivo: 'Cambia dos prendas de dos pedidos', idempotencyKey: 'pvx-'.Str::uuid(), recibirAhora: true,
    ))->posventa;

    $p = pvx_completar($p->id, null, entregar: true);
    $c = $p->financiero['cambio'];
    $aplicaciones = DB::table('bylopez_va_creditos_cliente_movimientos')->where('tipo', 'aplicacion')->where('order_destino_id', $p->order_cambio_id)->orderBy('order_origen_id')->get(['order_origen_id', 'monto']);

    expect((float) $p->financiero['valor_devuelto'])->toBe(20000.0)
        ->and((float) $c['total_cambio'])->toBe(17000.0)
        ->and((float) $c['credito_aplicado'])->toBe(17000.0)
        ->and((float) $c['saldo_pendiente'])->toBe(0.0)
        ->and($c['entregado'])->toBeTrue()
        ->and(DB::table('order_items')->where('order_id', $p->order_cambio_id)->whereNull('parent_id')->count())->toBe(2)
        // 10.000 del pedido mas antiguo y solo 7.000 del siguiente: nunca mas que el total del cambio.
        ->and($aplicaciones->count())->toBe(2)
        ->and((int) $aplicaciones[0]->order_origen_id)->toBe((int) $s['p1']->id)->and((float) $aplicaciones[0]->monto)->toBe(10000.0)
        ->and((int) $aplicaciones[1]->order_origen_id)->toBe((int) $p2->id)->and((float) $aplicaciones[1]->monto)->toBe(7000.0)
        // Lo que sobra queda a favor en su pedido, sin duplicarse ni perderse.
        ->and(app(CreditoClienteService::class)->dePedido((int) $s['p1']->id)['disponible'])->toBe(0.0)
        ->and(app(CreditoClienteService::class)->dePedido((int) $p2->id)['disponible'])->toBe(3000.0);
});

test('PV-37 una posventa cuyo credito YA se aplico al cambio no se puede anular; nada se deshace a medias', function () {
    $s = pvx_escenario(60000.0);

    // Dos prendas defectuosas (no reingresan stock vendible) por una de 13.000: genera credito real de 20.000 y se aplica 13.000.
    $p = app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $s['p1']->customer_id, tipo: Posventa::TIPO_CAMBIO, categoria: 'cambio_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [$s['item'] => 2], salidas: [(int) $s['variante2']->id => 1], motivo: 'Defectuosas por una nueva', idempotencyKey: 'pvx-'.Str::uuid(),
        recibirAhora: true, recepcion: [$s['item'] => ['aptas' => 0, 'novedad' => 2, 'motivo_codigo' => 'mancha']],
    ))->posventa;
    $p = pvx_completar($p->id);

    $error = null;

    try {
        app(ByLopez\Logistica\Services\Posventa\DecidirPosventaService::class)->anular(f03b_admin('custom', [...PV_BODEGA, 'logistica.posventa.anular']), (int) $p->id, 'Se arrepintio');
    } catch (Invalida $x) {
        $error = $x;
    }

    expect($error?->codigo)->toBe(Invalida::POSVENTA_NO_ANULABLE)
        ->and($error->detalles['motivo'])->toBe('credito_consumido')
        ->and(Posventa::query()->findOrFail($p->id)->estado)->toBe(EstadoPosventa::COMPLETADA)
        ->and(app(CreditoClienteService::class)->dePedido((int) $s['p1']->id)['usado'])->toBe(13000.0);
});
