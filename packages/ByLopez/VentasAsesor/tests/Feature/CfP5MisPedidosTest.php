<?php

use ByLopez\VentasAsesor\Services\Clientes\ClienteAccesoService;
use ByLopez\VentasAsesor\Support\Autoservicio\RolClienteFrecuente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Webkul\Customer\Models\CustomerAddress;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

require_once __DIR__.'/../helpersFase03f.php';
require_once __DIR__.'/../helpersGeo.php';

uses(TestCase::class);

/* P5 (doc. 33 §13): «Mis pedidos» solo de su cliente, con datos comerciales y nada interno. Base exclusiva. */

beforeEach(function () {
    Mail::fake();
    f03f_configurarBase();
    geo_cargar();
    Role::query()->where('name', RolClienteFrecuente::NOMBRE)->delete();

    $this->gestor = f03b_admin('custom', [ClienteAccesoService::PERMISO]);
    $this->configurable = f03b_configurable(10000.0);
    $this->v = $this->configurable->variants()->get()->first();
    foreach ($this->configurable->variants()->get() as $v) {
        f03b_stock($v, 50);
    }

    $nuevo = function (string $n) {
        $c = f03b_cliente(f03b_grupo('G'), ['first_name' => $n, 'last_name' => 'Pedidos', 'email' => strtolower($n).'.'.uniqid().'@example.test']);
        CustomerAddress::factory()->create(['customer_id' => $c->id, 'address_type' => 'customer', 'default_address' => 1, 'first_name' => $n, 'last_name' => 'Pedidos', 'phone' => '3001234567', 'address' => 'Calle 1']);

        return [$c, Admin::query()->find(app(ClienteAccesoService::class)->crearUsuario($c->id, $this->gestor)['usuario']['id'])];
    };
    [$this->clienteA, $this->userA] = $nuevo('Ana');
    [$this->clienteB, $this->userB] = $nuevo('Beto');
});

function cf5_pedido($t, $user): int
{
    $id = $t->actingAs($user, 'admin')->postJson(route('admin.autoservicio.iniciar_con_tallas'), [
        'referencia' => (string) Illuminate\Support\Str::uuid(), 'producto_id' => $t->configurable->id, 'cantidades' => [$t->v->id => 2],
    ])->assertOk()->json('borrador.id');
    $total = $t->actingAs($user, 'admin')->postJson(route('admin.autoservicio.preparar', ['borrador' => $id]))->json('total_esperado');

    return $t->actingAs($user, 'admin')->postJson(route('admin.autoservicio.confirmar', ['borrador' => $id]), ['total_esperado' => $total])->assertOk()->json('order_id');
}

test('P5 cada cliente ve solo sus pedidos; el de otro es un 404 indistinguible del inexistente', function () {
    $deA = cf5_pedido($this, $this->userA);
    $deB = cf5_pedido($this, $this->userB);

    $listaA = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.data'))->assertOk()->json('data');
    expect(collect($listaA)->pluck('id')->all())->toBe([$deA]);

    $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $deA]))->assertOk();
    $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $deB]))->assertNotFound();
    $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => 987654321]))->assertNotFound();
});

test('P5 el detalle trae prendas, estado comercial, despacho y pago pendiente sin datos internos', function () {
    $id = cf5_pedido($this, $this->userA);
    $r = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $id]))->assertOk();
    $p = $r->json();

    expect($p['estado_pago'])->toBe('Pendiente')
        ->and($p['entrega'])->toBe('Recogida en tienda')
        ->and($p['prendas'])->toHaveCount(1)
        ->and($p['prendas'][0]['cantidad'])->toBe(2)
        ->and($p['unidades'])->toBe(2);

    // 2026-12-08: el saldo del pedido SI se muestra (es su estado de cuenta); lo interno sigue fuera.
    foreach (['advisor', 'propietario', 'comision', 'costo', 'margen', 'commercial_owner', 'created_by', 'custodia', 'requiere_revision'] as $interno) {
        expect(strtolower($r->getContent()))->not->toContain($interno);
    }
});

test('P5 estado de cuenta: saldo por pedido, lo que se verifica, total que debe, filtros con conteo y medios de pago', function () {
    require_once __DIR__.'/../helpersPagB.php';
    pagb_corte(now()->subDays(10)->toDateString());
    app()->forgetInstance(ByLopez\VentasAsesor\Support\Cartera\FechaCorteCartera::class);
    app()->forgetInstance(ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService::class);

    $conAbono = pagb_pedido($this->clienteA, 100000.0);
    pagb_aplicar(pagb_pago($this->clienteA, ['monto' => 40000, 'estado' => 'confirmado']), $conAbono, 40000.0);
    $verificando = pagb_pedido($this->clienteA, 50000.0);
    pagb_aplicar(pagb_pago($this->clienteA, ['monto' => 20000, 'estado' => 'sin_revisar']), $verificando, 20000.0);
    $pagado = pagb_pedido($this->clienteA, 30000.0);
    pagb_aplicar(pagb_pago($this->clienteA, ['monto' => 30000, 'estado' => 'confirmado']), $pagado, 30000.0);
    pagb_pedido($this->clienteB, 99000.0); // de otro cliente: no suma

    $ruta = route('admin.autoservicio.pedidos.data');
    $r = $this->actingAs($this->userA, 'admin')->getJson($ruta)->assertOk()->json();

    expect($r['cuenta']['con_cartera'])->toBeTrue()
        ->and((float) $r['cuenta']['deuda'])->toBe(90000.0)
        ->and($r['cuenta']['pedidos_con_saldo'])->toBe(2)
        ->and((float) $r['cuenta']['por_verificar'])->toBe(20000.0)
        ->and($r['conteos'])->toMatchArray(['todos' => 3, 'con_saldo' => 2, 'pagados' => 1]);

    $porId = collect($r['data'])->keyBy('id');
    expect((float) $porId[$conAbono->id]['saldo'])->toBe(60000.0)
        ->and((float) $porId[$conAbono->id]['abonado'])->toBe(40000.0)
        ->and((float) $porId[$verificando->id]['saldo'])->toBe(30000.0)
        ->and((float) $porId[$verificando->id]['por_verificar'])->toBe(20000.0)
        ->and((float) $porId[$pagado->id]['saldo'])->toBe(0.0);

    $conSaldo = $this->actingAs($this->userA, 'admin')->getJson($ruta.'?filtro=con_saldo')->json();
    expect($conSaldo['total'])->toBe(2)->and(collect($conSaldo['data'])->pluck('id')->sort()->values()->all())->toBe(collect([$conAbono->id, $verificando->id])->sort()->values()->all());
    expect($this->actingAs($this->userA, 'admin')->getJson($ruta.'?filtro=pagados')->json('data.0.id'))->toBe($pagado->id);
    expect($this->actingAs($this->userA, 'admin')->getJson($ruta.'?filtro=raro')->json('filtro'))->toBe('todos');

    $d = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $verificando->id]))->assertOk()->json();
    expect((float) $d['saldo'])->toBe(30000.0)->and((float) $d['por_verificar'])->toBe(20000.0);
});

test('P5 sin Cartera activa no hay cifras de saldo ni tarjeta de deuda', function () {
    require_once __DIR__.'/../helpersPagB.php';
    pagb_corte(null);
    app()->forgetInstance(ByLopez\VentasAsesor\Support\Cartera\FechaCorteCartera::class);
    app()->forgetInstance(ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService::class);
    pagb_pedido($this->clienteA, 50000.0);

    $r = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.data'))->assertOk()->json();
    expect($r['cuenta']['con_cartera'])->toBeFalse()->and((float) $r['cuenta']['deuda'])->toBe(0.0)
        ->and($r['cuenta']['medios_pago'])->toBe([])->and($r['data'][0]['saldo'])->toBeNull();
});

test('P5 el estado de pago sale de recaudos confirmados: sin pagos queda Pendiente', function () {
    $id = cf5_pedido($this, $this->userA);
    $r = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.data'))->json('data.0');

    expect($r['estado_pago'])->toBe('Pendiente')->and(DB::table('bylopez_va_pagos')->where('customer_id', $this->clienteA->id)->count())->toBe(0);
});

test('P5 un usuario de autoservicio no abre el listado de pedidos de asesores ni el de otro cliente por URL directa', function () {
    $deB = cf5_pedido($this, $this->userB);

    foreach ([route('admin.ventas_asesor.pedidos.index'), route('admin.ventas_asesor.pedidos.index').'?pedido='.$deB, route('admin.sales.orders.view', ['id' => $deB])] as $url) {
        expect($this->actingAs($this->userA, 'admin')->get($url)->getStatusCode())->toBeIn([401, 403, 302, 404]);
    }
});

test('P5 la pantalla Mis pedidos carga para el cliente y no para un usuario sin vinculo', function () {
    $this->actingAs($this->userA, 'admin')->get(route('admin.autoservicio.pedidos.index'))->assertOk()->assertSee('Mis pedidos');

    DB::table('bylopez_va_clientes_acceso')->where('admin_id', $this->userA->id)->update(['estado' => 'desvinculado']);
    $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.data'))->assertStatus(403);
});

test('P5 el listado trae el tipo de entrega, se busca por numero y el detalle trae subtotal, envio y destino', function () {
    $id = cf5_pedido($this, $this->userA);
    $numero = DB::table('orders')->where('id', $id)->value('increment_id');
    $ruta = route('admin.autoservicio.pedidos.data');

    $fila = $this->actingAs($this->userA, 'admin')->getJson($ruta)->assertOk()->json('data.0');
    expect($fila['tipo_entrega'])->toBe('Recogida en tienda');

    expect($this->actingAs($this->userA, 'admin')->getJson($ruta.'?q='.urlencode(substr($numero, 0, 6)))->json('total'))->toBe(1)
        ->and($this->actingAs($this->userA, 'admin')->getJson($ruta.'?q=ZZZ-NO-EXISTE')->json('total'))->toBe(0)
        ->and($this->actingAs($this->userA, 'admin')->getJson($ruta.'?q=%25')->json('total'))->toBe(1);

    // El de otro cliente no sale ni buscando su numero exacto.
    $deB = cf5_pedido($this, $this->userB);
    $numeroB = DB::table('orders')->where('id', $deB)->value('increment_id');
    expect($this->actingAs($this->userA, 'admin')->getJson($ruta.'?q='.urlencode($numeroB))->json('total'))->toBe(0);

    $d = $this->actingAs($this->userA, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $id]))->assertOk()->json();
    expect($d['subtotal'])->toBeGreaterThan(0)->and((float) $d['envio'])->toBe(0.0)->and($d['destino'])->toBeNull()->and($d['metodo_envio'])->toBeNull();
});
