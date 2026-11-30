<?php

use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\MorososService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/../helpersCupo.php';

uses(TestCase::class);

/*
| Pantalla de control de clientes con saldo pendiente («morosos»). Derivada de Cartera (misma fuente que Cartera del cliente), con el
| alcance view_own / view_all y la hoja propia cartera.morosos. Solo lpz_saas_testing o la base exclusiva de la rama.
*/

beforeEach(function () {
    ['admin' => $this->admin, 'cliente' => $this->cliente] = cupo_base(bloqueo: false);
    $this->todos = [AutorizacionVentasAsesor::PERMISO_MODULO, 'ventas_asesor.cartera', AutorizacionVentasAsesor::PERMISO_CARTERA_VER_TODA, AutorizacionVentasAsesor::PERMISO_CARTERA_MOROSOS];
    $this->url = route('admin.ventas_asesor.cartera.morosos', ['q' => (string) $this->cliente->id]);
    $this->fila = fn (array $filtros = []) => collect(app(MorososService::class)->listar($this->admin, $filtros + ['q' => (string) $this->cliente->id])['filas']->items())->firstWhere('customer_id', (int) $this->cliente->id);
});

test('MOR-01 la deuda del cliente suma sus pedidos con saldo y coincide con Cartera del cliente; un pedido pagado no cuenta', function () {
    $a = cupo_pedido($this->cliente, 900000);
    $b = cupo_pedido($this->cliente, 450000);
    $pagado = cupo_pedido($this->cliente, 300000);
    cupo_pagar($this->admin, $b->id, '50000');
    cupo_pagar($this->admin, $pagado->id, '300000');

    $fila = ($this->fila)();
    $cartera = app(CarteraConsultaService::class)->carteraDelCliente((int) $this->cliente->id, $this->admin);

    expect($fila['saldo'])->toBe(1300000.0)->and($fila['pedidos'])->toBe(2)
        ->and($fila['saldo'])->toBe($cartera->carteraTotal)
        ->and($fila['ultimo_pago'])->not->toBeNull();
});

test('MOR-02 la antiguedad cuenta desde el pedido mas antiguo con saldo y el filtro «mas de N dias» recorta la lista', function () {
    $viejo = cupo_pedido($this->cliente, 100000);
    cupo_pedido($this->cliente, 200000);
    DB::table('orders')->where('id', $viejo->id)->update(['created_at' => now()->subDays(40)]);

    expect(($this->fila)()['dias'])->toBe(40)
        ->and(($this->fila)(['dias' => 30]))->not->toBeNull()
        ->and(($this->fila)(['dias' => 60]))->toBeNull()
        ->and(($this->fila)(['q' => 'zzz-no-existe']))->toBeNull();

    $resumen = app(MorososService::class)->listar($this->admin, []);

    expect($resumen['clientes_mas_30'])->toBeGreaterThanOrEqual(1)->and($resumen['saldo_mas_30'])->toBeGreaterThanOrEqual(300000.0);
});

test('MOR-03 un pedido cancelado no genera deuda; un pago SIN REVISAR ya descuenta (igual que Cartera)', function () {
    $cancelado = cupo_pedido($this->cliente, 500000, ['status' => 'canceled']);
    $pedido = cupo_pedido($this->cliente, 400000);
    cupo_pagar($this->admin, $pedido->id, '100000', confirmar: false);

    expect(($this->fila)()['saldo'])->toBe(300000.0)->and(($this->fila)()['pedidos'])->toBe(1);
});

test('MOR-04 HTTP: el administrador ve la pantalla con el cliente; sin la hoja la ruta queda cerrada (401); BODEGA `all` sin la hoja tampoco', function () {
    cupo_pedido($this->cliente, 250000);

    $this->actingAs($this->admin, 'admin')->get($this->url)->assertOk()
        ->assertSee('data-morosos', false)->assertSee('data-moroso="'.$this->cliente->id.'"', false)->assertSee('$ 250.000', false);

    $sinHoja = f03b_admin('custom', array_diff($this->todos, [AutorizacionVentasAsesor::PERMISO_CARTERA_MOROSOS]));
    $this->actingAs($sinHoja, 'admin')->get($this->url)->assertUnauthorized();

    $conHoja = f03b_admin('custom', $this->todos);
    $this->actingAs($conHoja, 'admin')->get($this->url)->assertOk()->assertSee('data-moroso="'.$this->cliente->id.'"', false);
});

test('MOR-05 view_own: el asesor ve solo los clientes de SUS pedidos y solo la deuda de esos pedidos', function () {
    $asesor = f03b_admin('custom', [AutorizacionVentasAsesor::PERMISO_MODULO, 'ventas_asesor.cartera', AutorizacionVentasAsesor::PERMISO_CARTERA_VER_PROPIA, AutorizacionVentasAsesor::PERMISO_CARTERA_MOROSOS]);
    $suyo = cupo_pedido($this->cliente, 120000);
    $ajeno = cupo_pedido($this->cliente, 800000);
    $otroCliente = pagb_cliente();
    $deOtro = cupo_pedido($otroCliente, 999000);
    pagb_atribuir($suyo, $asesor);

    $lista = app(MorososService::class)->listar($asesor, [])['filas']->items();

    expect(collect($lista)->pluck('customer_id')->all())->toBe([(int) $this->cliente->id])
        ->and($lista[0]['saldo'])->toBe(120000.0);

    $this->actingAs($asesor, 'admin')->get($this->url)->assertOk()->assertSee('data-morosos-propios', false)
        ->assertSee('data-moroso="'.$this->cliente->id.'"', false)->assertDontSee('data-moroso="'.$otroCliente->id.'"', false);
});

test('MOR-07 Cartera del cliente: «Registrar pago» por pedido solo en pedidos con saldo y solo con la hoja cartera.registrar', function () {
    $conSaldo = cupo_pedido($this->cliente, 300000);
    $pagado = cupo_pedido($this->cliente, 100000);
    cupo_pagar($this->admin, $pagado->id, '100000');
    $url = route('admin.ventas_asesor.cartera.index', ['cliente' => $this->cliente->id]);

    $this->actingAs($this->admin, 'admin')->get($url)->assertOk()
        ->assertSee('data-cobrar-pedido="'.$conSaldo->id.'"', false)
        ->assertSee('data-cupo-cobrar="'.$conSaldo->id.'"', false)
        ->assertDontSee('data-cupo-cobrar="'.$pagado->id.'"', false)
        ->assertDontSee('data-cobrar-pedido="'.$pagado->id.'"', false)
        ->assertSee('v-pago-pedido-cartera', false)
        ->assertSee(route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $conSaldo->id]), false);

    $sinRegistrar = f03b_admin('custom', [AutorizacionVentasAsesor::PERMISO_MODULO, 'ventas_asesor.cartera', AutorizacionVentasAsesor::PERMISO_CARTERA_VER_TODA]);
    $this->actingAs($sinRegistrar, 'admin')->get($url)->assertOk()->assertDontSee('data-cobrar-pedido=', false);
});

test('MOR-06 Cartera inactiva: no hay lista (falla cerrado) y la pantalla lo dice', function () {
    cupo_pedido($this->cliente, 250000);
    pagb_corte(null);

    expect(app(MorososService::class)->listar($this->admin, []))->toBeNull();

    $this->actingAs($this->admin, 'admin')->get($this->url)->assertOk()->assertSee('data-cartera-inactiva', false)->assertDontSee('data-moroso="'.$this->cliente->id.'"', false);
});
