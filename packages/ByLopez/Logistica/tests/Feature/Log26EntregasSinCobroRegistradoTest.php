<?php

use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Contracts\PagosPendientesDeConfirmar;
use ByLopez\Logistica\DataObjects\SolicitudEventoEnvio;
use ByLopez\Logistica\Enums\FuenteEventoLogistico as Fuente;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException;
use ByLopez\Logistica\Models\Transportadora;
use ByLopez\Logistica\Services\Cuentas\AjusteCuentaService;
use ByLopez\Logistica\Services\Cuentas\CobroReportadoService;
use ByLopez\Logistica\Services\Cuentas\ConsultaCuentasService;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Entregas\RegistrarEntregaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';
require_once __DIR__.'/../helpersDomicilios.php';

uses(TestCase::class);

/*
| Entregas validadas sin cobro registrado (2026-12-23). En produccion la cuenta de un domiciliario solo mostraba los servicios porque
| el dinero que recibio no estaba ligado a las guias. Aqui se prueba el AVISO de lectura: aparece mientras falte el cobro (listado,
| indicadores y drawer), baja al registrar el cobro (total o parcial) y no aparece donde no corresponde (guia sin entregar, guia
| legada, otra transportadora). El aviso no escribe nada ni toca Cartera. Solo lpz_saas_testing.
*/

const L26_ADMIN = ['logistica', 'logistica.cuentas', 'logistica.cuentas.liquidar', 'logistica.entregas', 'logistica.entregas.registrar'];

/** Cartera activa y recaudo-desde-cobro activo (guias C6). */
function l26_inicio(): array
{
    config(['logistica.cuentas.recaudo_desde_cobro_desde' => '2000-01-01']);
    pagb_corte('2000-01-01');
    app()->instance(PagosPendientesDeConfirmar::class, new class implements PagosPendientesDeConfirmar
    {
        public function estado(int $orderId): array
        {
            return ['sin_revisar' => 0, 'saldo' => null];
        }
    });
    log6_municipio('11001');

    return log6_catalogo();
}

/** Pedido contra entrega de `$total` despachado con Jeison; entregado completo si `$entregar`. */
function l26_pedido(array $c, float $total, bool $entregar = true): array
{
    $e = log2_pedido(1, ['envio' => 'domicilio_local', 'pago' => 'cashondelivery', 'total' => $total, 'stock' => 30]);
    pagb_factura($e['pedido'], 'pending', $total);
    $guia = app(DespachoService::class)->despachar(log2_bodega(), log2_s(['pedido' => $e['pedido']], [
        'transportadora' => $c['jeison']->codigo, 'fletePagador' => '', 'unidades' => [$e['item']->id => 1],
    ]))->guia;

    if ($entregar) {
        $items = DB::table('shipment_items')->where('shipment_id', $guia->shipment_id)->whereNotNull('order_item_id')->where('qty', '>', 0)->pluck('qty', 'id')->map(fn ($q) => (int) $q)->all();
        app(RegistrarEntregaService::class)->registrar(f03b_admin('custom', L26_ADMIN), new SolicitudEventoEnvio(
            shipmentId: (int) $guia->shipment_id, orderId: (int) $guia->order_id, fecha: now()->toDateString(), items: $items,
            fuente: Fuente::SUPERVISOR_MANUAL, idempotencyKey: 'l26-ent-'.Str::uuid(),
        ));
    }

    return ['pedido' => $e['pedido'], 'guia' => $guia];
}

function l26_cobrar(array $p, string $monto): void
{
    app(GestionaCobroPedido::class)->cobrar(
        f03b_admin('all'), (int) $p['pedido']->id, $monto, 'contraentrega_recaudo', null, now()->toDateString(), 'l26-cobro-'.Str::uuid(), (int) $p['guia']->id,
    );
}

/** Aviso como lo ve un administrador con acceso a Cartera (el que decide si el pedido todavia se puede cobrar). */
function l26_aviso(Transportadora $t): array
{
    return app(CobroReportadoService::class)->guiasSinCobro($t, f03b_admin('all'));
}

/** Pago en Cartera del pedido SIN ligarlo a la guia (como el efectivo que se registra directo en el pedido). */
function l26_pago_sin_guia(array $p, string $monto): void
{
    app(GestionaCobroPedido::class)->cobrar(
        f03b_admin('all'), (int) $p['pedido']->id, $monto, 'efectivo', null, now()->toDateString(), 'l26-singuia-'.Str::uuid(), null,
    );
}

test('SC-01 una entrega validada sin cobro ligado a la guia aparece como «sin cobro» con lo que falta; al cobrar completo desaparece', function () {
    $c = l26_inicio();
    $p = l26_pedido($c, 59000.0);

    $a = l26_aviso($c['jeison']);

    expect($a['n'])->toBe(1)
        ->and($a['valor'])->toBe(59000.0)
        ->and($a['guias'][0]['id'])->toBe((int) $p['guia']->id)
        ->and($a['guias'][0]['esperado'])->toBe(59000.0)
        ->and($a['guias'][0]['cobrado'])->toBe(0.0)
        ->and($a['guias'][0]['faltante'])->toBe(59000.0);

    l26_cobrar($p, '59000');

    $despues = l26_aviso($c['jeison']);

    expect($despues['n'])->toBe(0)->and($despues['valor'])->toBe(0.0)->and($despues['guias'])->toBe([])->and($despues['sin_ligar']['n'])->toBe(0);
});

test('SC-02 cobro parcial: sigue en el aviso solo por lo que falta; varias guias se suman', function () {
    $c = l26_inicio();
    $p1 = l26_pedido($c, 59000.0);
    $p2 = l26_pedido($c, 40000.0);

    l26_cobrar($p1, '20000');
    $a = l26_aviso($c['jeison']);
    $porGuia = collect($a['guias'])->keyBy('id');

    expect($a['n'])->toBe(2)
        ->and($a['valor'])->toBe(79000.0)
        ->and($porGuia[(int) $p1['guia']->id]['faltante'])->toBe(39000.0)
        ->and($porGuia[(int) $p2['guia']->id]['faltante'])->toBe(40000.0);
});

test('SC-03 no avisa lo que no corresponde: guia sin entregar, guia legada (sin recaudo desde cobro) y otra transportadora', function () {
    $c = l26_inicio();
    l26_pedido($c, 30000.0, false);

    expect(l26_aviso($c['jeison'])['n'])->toBe(0);

    $entregada = l26_pedido($c, 45000.0);

    expect(l26_aviso($c['jeison'])['n'])->toBe(1);

    // Sin fecha de corte todas las guias son legadas: el recaudo nace de lo esperado, no del cobro, y no hay nada «sin cobro» que avisar.
    config(['logistica.cuentas.recaudo_desde_cobro_desde' => null]);

    expect(l26_aviso($c['jeison'])['n'])->toBe(0);

    config(['logistica.cuentas.recaudo_desde_cobro_desde' => '2000-01-01']);

    expect(l26_aviso($c['picap'])['n'])->toBe(0)
        ->and(l26_aviso($c['jeison'])['guias'][0]['id'])->toBe((int) $entregada['guia']->id);
});

test('SC-04 el aviso es solo lectura: no crea pagos ni movimientos', function () {
    $c = l26_inicio();
    l26_pedido($c, 59000.0);

    $antes = [DB::table('bylopez_va_pagos')->count(), DB::table('bylopez_lg_cuenta_movimientos')->where('concepto', 'recaudo')->count()];

    l26_aviso($c['jeison']);
    app(ConsultaCuentasService::class)->listado();
    app(ConsultaCuentasService::class)->contexto(f03b_admin('all'), (int) $c['jeison']->id);

    expect([DB::table('bylopez_va_pagos')->count(), DB::table('bylopez_lg_cuenta_movimientos')->where('concepto', 'recaudo')->count()])->toBe($antes);
});

test('SC-05 listado y contexto del drawer traen el aviso; los indicadores suman todas las cuentas', function () {
    $c = l26_inicio();
    $p = l26_pedido($c, 59000.0);
    l26_pedido($c, 41000.0);

    $listado = app(ConsultaCuentasService::class)->listado();
    $fila = collect($listado['cuentas'])->firstWhere('id', (int) $c['jeison']->id);
    $ctx = app(ConsultaCuentasService::class)->contexto(f03b_admin('all'), (int) $c['jeison']->id);

    expect($fila['sin_cobro'])->toBe(['n' => 2, 'valor' => 100000.0])
        ->and($listado['kpis']['sin_cobro'])->toBe(2)
        ->and($listado['kpis']['sin_cobro_valor'])->toBe(100000.0)
        ->and($ctx['sin_cobro']['n'])->toBe(2)
        ->and($ctx['sin_cobro']['valor'])->toBe(100000.0);

    l26_cobrar($p, '59000');

    $ctx = app(ConsultaCuentasService::class)->contexto(f03b_admin('all'), (int) $c['jeison']->id);

    expect($ctx['sin_cobro']['n'])->toBe(1)
        ->and($ctx['sin_cobro']['valor'])->toBe(41000.0);
});

test('SC-06 HTTP: el listado muestra el aviso y la etiqueta de la fila; sin entregas sin cobro no hay aviso', function () {
    $c = l26_inicio();
    $admin = f03b_admin('all');

    $limpio = $this->actingAs($admin, 'admin')->get(route('admin.logistica.cuentas.index'))->assertOk()->getContent();

    expect($limpio)->not->toContain('data-aviso="sin-cobro"')->and($limpio)->not->toContain('data-pill-sin-cobro=');

    l26_pedido($c, 59000.0);

    $html = $this->actingAs($admin, 'admin')->get(route('admin.logistica.cuentas.index'))->assertOk()->getContent();
    $json = $this->actingAs($admin, 'admin')->getJson(route('admin.logistica.cuentas.contexto', $c['jeison']->id))->assertOk()->json('contexto');

    expect($html)->toContain('data-aviso="sin-cobro"')
        ->and($html)->toContain('1 entrega(s) validadas sin cobro registrado, por $ 59.000')
        ->and($html)->toContain('data-pill-sin-cobro="1"')
        ->and($html)->toContain('1 sin cobro registrado ($ 59.000)')
        ->and($json['sin_cobro']['n'])->toBe(1)
        ->and($json['sin_cobro']['guias'][0]['faltante'])->toEqual(59000)
        ->and($json['guias_cobro'])->toHaveCount(1);
});

test('SC-07 un pedido ya pagado en Cartera SIN ligar a la guia no se ofrece para «cobrar»: va aparte («sin ligar») y no cuenta en los indicadores', function () {
    $c = l26_inicio();
    $porCobrar = l26_pedido($c, 59000.0);
    $pagado = l26_pedido($c, 41000.0);

    l26_pago_sin_guia($pagado, '41000');

    $a = l26_aviso($c['jeison']);

    // Accionable: solo el que todavia tiene saldo. Informativo: el pagado en Cartera cuyo pago no esta ligado a la guia.
    expect($a['n'])->toBe(1)
        ->and($a['valor'])->toBe(59000.0)
        ->and($a['guias'][0]['id'])->toBe((int) $porCobrar['guia']->id)
        ->and($a['sin_ligar']['n'])->toBe(1)
        ->and($a['sin_ligar']['valor'])->toBe(41000.0)
        ->and($a['sin_ligar']['guias'][0]['id'])->toBe((int) $pagado['guia']->id);

    // Los indicadores y la fila del listado cuentan solo lo accionable (lo que de verdad falta registrar).
    $listado = app(ConsultaCuentasService::class)->listado(f03b_admin('all'));
    $fila = collect($listado['cuentas'])->firstWhere('id', (int) $c['jeison']->id);

    expect($fila['sin_cobro'])->toBe(['n' => 1, 'valor' => 59000.0])
        ->and($listado['kpis']['sin_cobro'])->toBe(1);

    // Y registrar el cobro de la guia ya pagada NO es un camino: Cartera lo rechaza (no hay saldo).
    expect(fn () => l26_cobrar($pagado, '41000'))->toThrow(OperacionLogisticaInvalidaException::class);
});

test('SC-08 anotar un ajuste a favor de ByLopez en la guia «sin ligar» la da por decidida; uno a favor del transportador no decide nada', function () {
    $c = l26_inicio();
    $p = l26_pedido($c, 41000.0);
    l26_pago_sin_guia($p, '41000');

    expect(l26_aviso($c['jeison'])['sin_ligar']['n'])->toBe(1);

    $ajuste = app(AjusteCuentaService::class)->registrarAjuste(f03b_admin('custom', ['logistica', 'logistica.cuentas', 'logistica.cuentas.ajustar']), (int) $c['jeison']->id, [
        'tipo' => 'a_favor_bylopez', 'concepto' => 'ajuste', 'valor' => '41000', 'motivo' => 'Efectivo recibido por el domiciliario', 'guia_id' => (int) $p['guia']->id,
        'idempotency_key' => 'l26-aj-'.Str::uuid(),
    ]);

    expect((float) $ajuste->importe)->toBe(41000.0)
        ->and((int) $ajuste->guia_id)->toBe((int) $p['guia']->id)
        ->and(l26_aviso($c['jeison'])['sin_ligar']['n'])->toBe(0)
        ->and(l26_aviso($c['jeison'])['n'])->toBe(0);

    // Un ajuste a favor DEL TRANSPORTADOR en esa guia no decide nada del recaudo: la guia sigue sin ligar.
    $otra = l26_pedido($c, 30000.0);
    l26_pago_sin_guia($otra, '30000');
    app(AjusteCuentaService::class)->registrarAjuste(f03b_admin('custom', ['logistica', 'logistica.cuentas', 'logistica.cuentas.ajustar']), (int) $c['jeison']->id, [
        'tipo' => 'a_favor_transportador', 'concepto' => 'ajuste', 'valor' => '1000', 'motivo' => 'Otro concepto', 'guia_id' => (int) $otra['guia']->id,
        'idempotency_key' => 'l26-aj-'.Str::uuid(),
    ]);

    expect(l26_aviso($c['jeison'])['sin_ligar']['n'])->toBe(1);
});

test('SC-09 el drawer de Entregas ofrece cobrar tras validar: la validacion devuelve el contexto con el cobro disponible y el cobro queda ligado a la guia', function () {
    $c = l26_inicio();
    $p = l26_pedido($c, 59000.0);
    $admin = f03b_admin('all');

    $validar = $this->actingAs($admin, 'admin')->postJson(route('admin.logistica.entregas.drawer.validar', $p['guia']->shipment_id), ['idempotency_key' => 'l26-val-'.Str::uuid()])->assertOk()->json();
    $cobro = $validar['contexto']['cierre']['cobro'];

    // El navegador pasa solo al paso «cobrar» si el contexto de la validacion trae el cobro disponible con el saldo completo.
    expect($validar['contexto']['validada'])->not->toBeNull()
        ->and($cobro['disponible'])->toBeTrue()
        ->and((float) $cobro['saldo'])->toBe(59000.0)
        ->and(collect($cobro['medios'])->pluck('codigo')->all())->toContain('contraentrega_recaudo');

    $r = $this->actingAs($admin, 'admin')->postJson(route('admin.logistica.entregas.drawer.cobrar', $p['guia']->shipment_id), [
        'monto' => '59000', 'medio_cobro' => 'contraentrega_recaudo', 'referencia' => '', 'fecha_pago' => now()->toDateString(), 'idempotency_key' => 'l26-cob-'.Str::uuid(),
    ])->assertOk()->json();

    expect($r['contexto']['cierre']['cobro']['disponible'])->toBeFalse()
        ->and((int) DB::table('bylopez_va_pagos')->where('guia_id', $p['guia']->id)->value('id'))->toBeGreaterThan(0)
        ->and((float) DB::table('bylopez_lg_cuenta_movimientos')->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->value('importe'))->toBe(59000.0)
        ->and(l26_aviso($c['jeison'])['n'])->toBe(0);
});
