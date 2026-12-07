<?php

use ByLopez\Logistica\DataObjects\ConfirmacionPagoEnValidacion;
use ByLopez\Logistica\DataObjects\SolicitudRecogida;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\DisposicionCobro;
use ByLopez\Logistica\Services\Despachos\CobroMostradorService;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Despachos\DisposicionCobroService;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\ConfirmarPagoService;
use ByLopez\VentasAsesor\Services\Cartera\RechazarPagoService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use ByLopez\VentasAsesor\Services\Comisiones\ElegibilidadComisionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';
require_once __DIR__.'/../../../VentasAsesor/tests/helpersPagB.php';

uses(TestCase::class);

/*
| E1 (2026-12-07) «Entregar con pago en validacion». Cartera REAL (fecha de corte de prueba), datos sinteticos, base exclusiva de la
| rama (transaccion de la prueba). Pedido de 100.000 (4 unidades); los esperados se calculan a mano.
|
| Regla: si lo confirmado + lo reportado sin revisar cubren el pedido (saldo 0 y algo sin revisar), Bodega puede entregar o despachar
| con UNA accion, aceptando su responsabilidad. La decision queda con la foto financiera y el resultado; el pago sigue sin revisar,
| no hay credito, ni comision, ni dinero nuevo. Con saldo real sin cubrir, la opcion no existe (se registra el dinero o se autoriza
| credito como siempre).
*/

beforeEach(function () {
    pagb_corte('2000-01-01');
    $this->admin = f03b_admin('all');
});

function e1_pedido(array $o = []): array
{
    return log2_pedido(4, $o + ['envio' => 'pickup', 'pago' => 'moneytransfer', 'total' => 100000.0]);
}

/** Pago reportado (queda sin revisar: el registrador de la prueba no lo confirma). */
function e1_pago($test, array $e, string $monto): int
{
    return app(RegistrarPagoService::class)->registrar($test->admin, (int) $e['pedido']->id, [
        'monto' => $monto, 'medio_cobro' => 'efectivo', 'fecha_pago' => now()->toDateString(),
    ], 'e1-pago-'.Str::uuid())->pagoId;
}

function e1_confirmar($test, array $e, int $pagoId): void
{
    if (! DB::table('invoices')->where('order_id', $e['pedido']->id)->exists()) {
        pagb_factura($e['pedido']);
    }

    app(ConfirmarPagoService::class)->confirmar($test->admin, $pagoId);
}

/** Lo que la persona VE en el drawer (las mismas cifras que entrega el servidor). */
function e1_vista(array $e, bool $acepta = true, array $cambia = []): ConfirmacionPagoEnValidacion
{
    $s = app(DisposicionCobroService::class)->situacion((int) $e['pedido']->id);

    return new ConfirmacionPagoEnValidacion($acepta, ...$cambia + [
        'vistoVerificado' => $s['pago']['verificado'], 'vistoSinRevisar' => $s['pago']['sin_revisar'], 'vistoSaldo' => $s['pago']['saldo'],
    ]);
}

function e1_entregar(array $e, ?ConfirmacionPagoEnValidacion $c, $actor = null, ?string $clave = null, array $unidades = [])
{
    return app(DespachoService::class)->entregarEnBodega($actor ?? log2_bodega(), new SolicitudRecogida(
        (int) $e['pedido']->id, $clave ?? 'bod-'.Str::uuid(), $unidades, 'Cliente en mostrador', $c,
    ));
}

function e1_saldo(int $orderId): array
{
    $s = app(CarteraConsultaService::class)->saldosDePedidos([$orderId])[$orderId];

    return ['saldo' => round((float) $s->saldo, 2), 'sin_revisar' => round((float) $s->sinRevisar, 2), 'verificado' => round((float) $s->verificado, 2)];
}

function e1_conteos(int $orderId): array
{
    return [
        'envios' => DB::table('shipments')->where('order_id', $orderId)->count(),
        'entregas' => DB::table('bylopez_lg_entregas')->where('order_id', $orderId)->count(),
        'decisiones' => DB::table('bylopez_lg_disposiciones_cobro')->where('order_id', $orderId)->count(),
        'pagos' => DB::table('bylopez_va_aplicaciones_pago')->where('order_id', $orderId)->count(),
    ];
}

test('E1-1 pago totalmente confirmado: entrega normal, sin decision ni confirmacion', function () {
    $e = e1_pedido();
    e1_confirmar($this, $e, e1_pago($this, $e, '100000'));
    $s = app(DisposicionCobroService::class)->situacion((int) $e['pedido']->id);

    expect($s['requiere'])->toBeFalse()->and($s['escenario'])->toBe('pagado');

    $r = e1_entregar($e, null);
    expect($r->entrega)->not->toBeNull()->and(e1_conteos((int) $e['pedido']->id)['decisiones'])->toBe(0);
});

test('E1-2 pago completo reportado: una accion entrega bajo responsabilidad, con la foto financiera; el pago sigue sin revisar', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    $pago = e1_pago($this, $e, '100000');
    $s = app(DisposicionCobroService::class)->situacion($id, log2_bodega());

    expect($s['escenario'])->toBe('pago_en_validacion')
        ->and($s['pago'])->toBe(['verificado' => 0.0, 'sin_revisar' => 100000.0, 'saldo' => 0.0])
        ->and($s['permisos']['pago_en_validacion'])->toBeTrue()
        // Sin la accion nueva sigue como hoy: no sale sin decision.
        ->and(log2_error(fn () => e1_entregar($e, null)))->toBe(Invalida::DISPOSICION_COBRO_REQUERIDA)
        // Sin aceptar la responsabilidad, tampoco.
        ->and(log2_error(fn () => e1_entregar($e, e1_vista($e, false))))->toBe(Invalida::RESPONSABILIDAD_REQUERIDA)
        ->and(e1_conteos($id))->toBe(['envios' => 0, 'entregas' => 0, 'decisiones' => 0, 'pagos' => 1]);

    $bodega = log2_bodega();
    $r = e1_entregar($e, e1_vista($e), $bodega);
    $d = DisposicionCobro::query()->where('order_id', $id)->sole();
    $rol = DB::table('roles')->where('id', $bodega->role_id)->value('name');

    expect($d->tipo->value)->toBe('pago_en_validacion')
        ->and($d->actor_admin_id)->toBe((int) $bodega->id)
        ->and($d->rol_id)->toBe((int) $bodega->role_id)->and($d->rol_snapshot)->toBe($rol)
        ->and((float) $d->total_referencia)->toBe(100000.0)
        ->and((float) $d->verificado_referencia)->toBe(0.0)
        ->and((float) $d->sin_revisar_referencia)->toBe(100000.0)
        ->and((float) $d->saldo_referencia)->toBe(0.0)
        // JSON: 100000.0 se guarda como 100000 (mismo valor).
        ->and($d->pagos_referencia)->toEqual([['pago_id' => $pago, 'monto' => 100000, 'medio' => 'efectivo', 'estado' => 'sin_revisar']])
        ->and($d->responsabilidad_aceptada)->toBeTrue()
        ->and($d->shipment_id)->toBe($r->shipmentId)
        ->and($d->entrega_id)->toBe((int) $r->entrega->id)
        ->and(e1_conteos($id))->toBe(['envios' => 1, 'entregas' => 1, 'decisiones' => 1, 'pagos' => 1])
        // Cartera intacta: el pago sigue sin revisar y el saldo no cambia; no hay credito ni dinero nuevo.
        ->and(DB::table('bylopez_va_pagos')->where('id', $pago)->value('estado'))->toBe('sin_revisar')
        ->and(e1_saldo($id))->toBe(['saldo' => 0.0, 'sin_revisar' => 100000.0, 'verificado' => 0.0])
        ->and(DisposicionCobro::query()->where('order_id', $id)->where('tipo', 'credito_autorizado')->exists())->toBeFalse()
        // La decision es inmutable.
        ->and(log2_error(fn () => $d->update(['motivo' => 'x'])))->toBe(Invalida::REGISTRO_INMUTABLE);
});

test('E1-3 pago parcial confirmado: saldo real sin cubrir → la opcion no existe y no se abre credito', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    e1_confirmar($this, $e, e1_pago($this, $e, '60000'));
    $s = app(DisposicionCobroService::class)->situacion($id);

    expect($s['escenario'])->toBe('falta_dinero')->and($s['pago']['saldo'])->toBe(40000.0)
        ->and(log2_error(fn () => e1_entregar($e, e1_vista($e))))->toBe(Invalida::PAGO_EN_VALIDACION_NO_APLICA)
        ->and(e1_conteos($id)['envios'])->toBe(0)->and(e1_conteos($id)['decisiones'])->toBe(0)
        ->and(e1_saldo($id)['saldo'])->toBe(40000.0);
});

test('E1-4 pago parcial sin revisar: el reportado se descuenta UNA vez y el resto sigue sin cubrir → no aplica', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    e1_pago($this, $e, '30000');

    expect(e1_saldo($id))->toBe(['saldo' => 70000.0, 'sin_revisar' => 30000.0, 'verificado' => 0.0])
        ->and(app(DisposicionCobroService::class)->situacion($id)['escenario'])->toBe('falta_dinero')
        ->and(log2_error(fn () => e1_entregar($e, e1_vista($e))))->toBe(Invalida::PAGO_EN_VALIDACION_NO_APLICA)
        ->and(e1_saldo($id))->toBe(['saldo' => 70000.0, 'sin_revisar' => 30000.0, 'verificado' => 0.0]);
});

test('E1-5 sin ningun pago: sigue bloqueado y no se crea credito automatico', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;

    expect(log2_error(fn () => e1_entregar($e, null)))->toBe(Invalida::DISPOSICION_COBRO_REQUERIDA)
        ->and(log2_error(fn () => e1_entregar($e, e1_vista($e))))->toBe(Invalida::PAGO_EN_VALIDACION_NO_APLICA)
        ->and(e1_conteos($id))->toBe(['envios' => 0, 'entregas' => 0, 'decisiones' => 0, 'pagos' => 0]);
});

test('E1-6 sin permiso: asesora y quien solo despacha no entregan; por HTTP 403 y nada escrito', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    e1_pago($this, $e, '100000');
    $soloDespacha = f03b_admin('custom', ['logistica', 'logistica.despachos', 'logistica.despachos.despachar']);

    expect(log2_error(fn () => e1_entregar($e, e1_vista($e), log2_asesor())))->toBe(Invalida::SIN_PERMISO)
        ->and(log2_error(fn () => e1_entregar($e, e1_vista($e), $soloDespacha)))->toBe(Invalida::SIN_PERMISO);

    $v = e1_vista($e);
    $this->actingAs(log2_asesor(), 'admin')->postJson(route('admin.logistica.despachos.entregar_bodega', ['pedido' => $id]), [
        'idempotency_key' => 'bod-'.Str::uuid(), 'pago_en_validacion' => 1, 'acepta_responsabilidad' => 1,
        'visto_verificado' => $v->vistoVerificado, 'visto_sin_revisar' => $v->vistoSinRevisar, 'visto_saldo' => $v->vistoSaldo,
    ])->assertStatus(401); // sin acceso a Logistica: la ruta ni siquiera llega al servicio

    expect(e1_conteos($id))->toBe(['envios' => 0, 'entregas' => 0, 'decisiones' => 0, 'pagos' => 1]);
});

test('E1-7 HTTP: Bodega entrega con pago en validacion por la ruta; doble clic (misma clave) no duplica', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    e1_pago($this, $e, '100000');
    $bodega = log2_bodega();
    $v = e1_vista($e);
    $cuerpo = [
        'idempotency_key' => 'bod-'.Str::uuid(), 'quien_retira' => 'Cliente', 'pago_en_validacion' => 1, 'acepta_responsabilidad' => 1,
        'visto_verificado' => $v->vistoVerificado, 'visto_sin_revisar' => $v->vistoSinRevisar, 'visto_saldo' => $v->vistoSaldo,
    ];
    $url = route('admin.logistica.despachos.entregar_bodega', ['pedido' => $id]);

    // Sin aceptar: 422 con el codigo, nada escrito.
    $this->actingAs($bodega, 'admin')->postJson($url, ['acepta_responsabilidad' => 0, 'idempotency_key' => 'bod-'.Str::uuid()] + $cuerpo)
        ->assertStatus(422)->assertJsonPath('codigo', 'responsabilidad_requerida');
    expect(e1_conteos($id))->toBe(['envios' => 0, 'entregas' => 0, 'decisiones' => 0, 'pagos' => 1]);

    // Foto vieja por HTTP: 409 con las cifras actuales.
    $this->actingAs($bodega, 'admin')->postJson($url, ['visto_sin_revisar' => 1, 'idempotency_key' => 'bod-'.Str::uuid()] + $cuerpo)
        ->assertStatus(409)->assertJsonPath('codigo', 'situacion_pago_cambio');

    $uno = $this->actingAs($bodega, 'admin')->postJson($url, $cuerpo)->assertOk()->json();
    $dos = $this->actingAs($bodega, 'admin')->postJson($url, $cuerpo)->assertOk()->json();

    expect($uno['envio_id'])->toBe($dos['envio_id'])->and($dos['ya_existia'])->toBeTrue()
        ->and(e1_conteos($id))->toBe(['envios' => 1, 'entregas' => 1, 'decisiones' => 1, 'pagos' => 1]);
});

test('E1-8 foto vieja: si el pago se confirma o se rechaza antes de entregar, no entrega y devuelve la situacion actual', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    $pago = e1_pago($this, $e, '100000');
    $vieja = e1_vista($e);

    // Rechazado entre lo que vio y lo que envia.
    app(RechazarPagoService::class)->rechazar($this->admin, $pago, 'no_encontrado', 'No llego a la cuenta');

    try {
        e1_entregar($e, $vieja);
        $codigo = null;
    } catch (Invalida $ex) {
        $codigo = $ex->codigo;
        $detalles = $ex->detalles;
    }

    expect($codigo)->toBe(Invalida::SITUACION_PAGO_CAMBIO)
        ->and($detalles['actual'])->toBe(['verificado' => 0.0, 'sin_revisar' => 0.0, 'saldo' => 100000.0])
        ->and(e1_conteos($id)['envios'])->toBe(0)->and(e1_conteos($id)['decisiones'])->toBe(0);

    // Confirmado entre lo que vio y lo que envia: tampoco con la foto vieja (ya no hace falta la accion: entrega normal).
    $otro = e1_pedido();
    $p2 = e1_pago($this, $otro, '100000');
    $vista = e1_vista($otro);
    e1_confirmar($this, $otro, $p2);

    expect(log2_error(fn () => e1_entregar($otro, $vista)))->toBe(Invalida::SITUACION_PAGO_CAMBIO)
        ->and(e1_entregar($otro, null)->entrega)->not->toBeNull();
});

test('E1-9 la entrega no habilita comision: sigue habiendo pago sin revisar', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    e1_pago($this, $e, '100000');
    e1_entregar($e, e1_vista($e));

    $elegibilidad = app(ElegibilidadComisionService::class)->dePedido($id);

    expect($elegibilidad['habilitable'])->toBeFalse()
        ->and(DB::table('bylopez_va_pagos as p')->join('bylopez_va_aplicaciones_pago as a', 'a.pago_id', '=', 'p.id')
            ->where('a.order_id', $id)->where('p.estado', 'confirmado')->exists())->toBeFalse();
});

test('E1-10 despachos parciales: cada salida exige su propia confirmacion y deja su propia foto', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    e1_pago($this, $e, '100000');
    $item = (int) $e['item']->id;

    $r1 = e1_entregar($e, e1_vista($e), null, null, [$item => 2]);

    // La decision de la primera salida no vale para la segunda.
    expect(log2_error(fn () => e1_entregar($e, null, null, null, [$item => 2])))->toBe(Invalida::DISPOSICION_COBRO_REQUERIDA);

    $r2 = e1_entregar($e, e1_vista($e), null, null, [$item => 2]);

    expect($r1->shipmentId)->not->toBe($r2->shipmentId)
        ->and(DB::table('shipment_items')->whereIn('shipment_id', [$r1->shipmentId, $r2->shipmentId])->sum('qty'))->toEqual(4)
        ->and(DisposicionCobro::query()->where('order_id', $id)->pluck('shipment_id')->all())->toBe([$r1->shipmentId, $r2->shipmentId]);
});

test('E1-11 despacho por transportadora con pago en revision: sale con recaudo 0 bajo responsabilidad; escribir recaudo lo bloquea', function () {
    $e = e1_pedido(['envio' => 'envio_nacional']);
    $id = (int) $e['pedido']->id;
    e1_pago($this, $e, '100000');
    $servicio = app(DespachoService::class);

    expect(log2_error(fn () => $servicio->despachar(log2_bodega(), log2_s($e))))->toBe(Invalida::DISPOSICION_COBRO_REQUERIDA)
        // Regla de la modalidad: con un pago en validacion la transportadora no cobra (valor incierto).
        ->and(log2_error(fn () => $servicio->despachar(log2_bodega(), log2_s($e, ['recaudoEsperado' => '1000', 'motivoRecaudo' => 'cobrar algo', 'pagoEnValidacion' => e1_vista($e)]))))
        ->toBe(Invalida::PAGO_PENDIENTE_CONFIRMAR);

    $guia = $servicio->despachar(log2_bodega(), log2_s($e, ['pagoEnValidacion' => e1_vista($e)]))->guia;
    $d = DisposicionCobro::query()->where('order_id', $id)->sole();

    expect((float) $guia->recaudo_esperado)->toBe(0.0)
        ->and($guia->disposicion_cobro_id)->toBe($d->id)
        ->and($d->tipo->value)->toBe('pago_en_validacion')->and($d->shipment_id)->toBe((int) $guia->shipment_id)->and($d->entrega_id)->toBeNull();

    // Contra entrega: la accion no aplica (cobra quien entrega; el pago en validacion sigue bloqueando como hoy).
    $ce = e1_pedido(['envio' => 'envio_nacional', 'pago' => 'cashondelivery']);
    e1_pago($this, $ce, '100000');
    expect(log2_error(fn () => $servicio->despachar(log2_bodega(), log2_s($ce, ['pagoEnValidacion' => e1_vista($ce)]))))->toBe(Invalida::PAGO_EN_VALIDACION_NO_APLICA);
});

function e1_cajero()
{
    return f03b_admin('custom', array_merge(LOG2_PERMISOS_BODEGA, ['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_all']));
}

test('E1-12 efectivo en mostrador: exige el permiso de Cartera; registra solo lo recibido, sin duplicar, y deja continuar', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    e1_pago($this, $e, '30000');
    $mostrador = app(CobroMostradorService::class);

    // Bodega sin permiso de registrar en Cartera: rechazado, sin pago.
    expect(log2_error(fn () => $mostrador->registrarEfectivo(log2_bodega(), $id, '70000', 'efe-'.Str::uuid())))->toBe(Invalida::COBRO_RECHAZADO)
        ->and(e1_conteos($id)['pagos'])->toBe(1);

    $cajero = e1_cajero();
    $clave = 'efe-'.Str::uuid();

    // Mas que el saldo: Cartera lo rechaza.
    expect(log2_error(fn () => $mostrador->registrarEfectivo($cajero, $id, '70001', 'efe-'.Str::uuid())))->toBe(Invalida::COBRO_RECHAZADO);

    $uno = $mostrador->registrarEfectivo($cajero, $id, '70000', $clave);
    $dos = $mostrador->registrarEfectivo($cajero, $id, '70000', $clave);

    expect($uno['pago_id'])->toBe($dos['pago_id'])->and($dos['duplicado'])->toBeTrue()
        ->and($uno['estado'])->toBe('sin_revisar')
        ->and(e1_conteos($id)['pagos'])->toBe(2)
        ->and(e1_saldo($id))->toBe(['saldo' => 0.0, 'sin_revisar' => 100000.0, 'verificado' => 0.0])
        ->and(app(DisposicionCobroService::class)->situacion($id)['escenario'])->toBe('pago_en_validacion');

    // Solo en recogida.
    $nacional = e1_pedido(['envio' => 'envio_nacional']);
    expect(log2_error(fn () => $mostrador->registrarEfectivo($cajero, (int) $nacional['pedido']->id, '1000', 'efe-'.Str::uuid())))->toBe(Invalida::NO_ES_RECOGIDA);
});

test('E1-13 la entrega falla despues de cobrar: el reintento no duplica el pago y entrega', function () {
    $e = e1_pedido(['stock' => 0]);
    $id = (int) $e['pedido']->id;
    $cajero = e1_cajero();
    $clave = 'efe-'.Str::uuid();
    app(CobroMostradorService::class)->registrarEfectivo($cajero, $id, '100000', $clave);
    DB::table('product_inventories')->where('product_id', $e['item']->product_id)->update(['qty' => 0]);

    // Sin stock: la entrega falla; el efectivo ya esta registrado (dinero real recibido).
    expect(log2_error(fn () => e1_entregar($e, e1_vista($e), $cajero)))->not->toBeNull()
        ->and(e1_conteos($id))->toBe(['envios' => 0, 'entregas' => 0, 'decisiones' => 0, 'pagos' => 1]);

    DB::table('product_inventories')->where('product_id', $e['item']->product_id)->update(['qty' => 20]);
    $repetido = app(CobroMostradorService::class)->registrarEfectivo($cajero, $id, '100000', $clave);
    $r = e1_entregar($e, e1_vista($e), $cajero);

    expect($repetido['duplicado'])->toBeTrue()->and($r->entrega)->not->toBeNull()
        ->and(e1_conteos($id))->toBe(['envios' => 1, 'entregas' => 1, 'decisiones' => 1, 'pagos' => 1]);
});

test('E1-14 rechazo despues de entregar: el pago queda rechazado, el saldo vuelve, el despacho y el stock no se tocan', function () {
    $e = e1_pedido();
    $id = (int) $e['pedido']->id;
    $pago = e1_pago($this, $e, '100000');
    $r = e1_entregar($e, e1_vista($e));
    $stock = (int) DB::table('product_inventories')->where('product_id', $e['item']->product_id)->sum('qty');

    app(RechazarPagoService::class)->rechazar($this->admin, $pago, 'no_encontrado', 'No llego a la cuenta');

    expect(DB::table('bylopez_va_pagos')->where('id', $pago)->value('estado'))->toBe('rechazado')
        ->and(e1_saldo($id))->toBe(['saldo' => 100000.0, 'sin_revisar' => 0.0, 'verificado' => 0.0])
        ->and(DB::table('shipments')->where('id', $r->shipmentId)->exists())->toBeTrue()
        ->and((int) DB::table('order_items')->where('id', $e['item']->id)->value('qty_shipped'))->toBe(4)
        ->and((int) DB::table('product_inventories')->where('product_id', $e['item']->product_id)->sum('qty'))->toBe($stock)
        ->and(DisposicionCobro::query()->where('order_id', $id)->sole()->actor_name_snapshot)->not->toBeEmpty();
});
