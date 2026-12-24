<?php

use ByLopez\VentasAsesor\Models\PedidoEdicion;
use ByLopez\VentasAsesor\Services\Clientes\ClienteAccesoService;
use ByLopez\VentasAsesor\Services\Edicion\PoliticaEdicionPedido;
use ByLopez\VentasAsesor\Services\Venta\NuevaVentaService;
use ByLopez\VentasAsesor\Support\Autoservicio\RolClienteFrecuente;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;
use Webkul\Customer\Models\CustomerAddress;
use Webkul\Sales\Models\Order;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

require_once __DIR__.'/../helpersFase03f.php';
require_once __DIR__.'/../helpersGeo.php';
require_once __DIR__.'/../helpersD10.php';

uses(TestCase::class);

/* Editar pedido (doc 36) desde la cuenta del CLIENTE FRECUENTE (autoservicio) y los botones/enlaces del admin. Base exclusiva. */

beforeEach(function () {
    Mail::fake();
    f03f_configurarBase();
    geo_cargar();
    Role::query()->where('name', RolClienteFrecuente::NOMBRE)->delete();

    $this->gestor = f03b_admin('custom', [ClienteAccesoService::PERMISO]);
    $this->cliente = f03b_cliente(f03b_grupo('G'), ['first_name' => 'Ana', 'last_name' => 'Compra', 'email' => 'c.'.uniqid().'@example.test']);
    CustomerAddress::factory()->create([
        'customer_id' => $this->cliente->id, 'address_type' => 'customer', 'default_address' => 1,
        'first_name' => 'Ana', 'last_name' => 'Compra', 'phone' => '3001234567', 'address' => 'Calle 1 # 2-3',
    ]);
    $this->user = Admin::query()->find(app(ClienteAccesoService::class)->crearUsuario($this->cliente->id, $this->gestor)['usuario']['id']);

    $this->configurable = f03b_configurable(10000.0);
    [$this->a, $this->b] = $this->configurable->variants()->get()->values()->all();
    f03b_stock($this->a, 10);
    f03b_stock($this->b, 10);
});

/** El cliente compra 2 unidades de la variante A por su pantalla (recogida + transferencia, como en produccion). */
function edc_pedido($t): Order
{
    $id = $t->actingAs($t->user, 'admin')->postJson(route('admin.autoservicio.iniciar_con_tallas'), [
        'referencia' => (string) Str::uuid(), 'producto_id' => $t->configurable->id, 'cantidades' => [$t->a->id => 2],
    ])->assertOk()->json('borrador.id');
    $total = $t->actingAs($t->user, 'admin')->postJson(route('admin.autoservicio.preparar', ['borrador' => $id]))->json('total_esperado');
    $r = f03f_sinCommitPrematuro(fn () => $t->actingAs($t->user, 'admin')->postJson(route('admin.autoservicio.confirmar', ['borrador' => $id]), ['total_esperado' => $total])->assertOk()->json());

    return Order::query()->findOrFail($r['order_id']);
}

test('ED-08 el cliente frecuente edita su pedido: la talla cambia, el motivo es opcional y el pedido original queda reemplazado', function () {
    $original = edc_pedido($this);
    $this->withoutVite();

    // El detalle le dice que puede editar (y todavia no hay enlaces).
    $d = $this->actingAs($this->user, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $original->id]))->assertOk()->json('edicion');
    expect($d['puede'])->toBeTrue()->and($d['reemplaza'])->toBeNull()->and($d['reemplazado_por'])->toBeNull();

    // Otro cliente frecuente no puede ni verlo ni editarlo (404, igual que un pedido inexistente).
    $otro = f03b_cliente(f03b_grupo('O'), ['email' => 'o.'.uniqid().'@example.test']);
    $userOtro = Admin::query()->find(app(ClienteAccesoService::class)->crearUsuario($otro->id, $this->gestor)['usuario']['id']);
    $this->actingAs($userOtro, 'admin')->postJson(route('admin.autoservicio.pedidos.editar.iniciar', ['pedido' => $original->id]))->assertStatus(404);

    // Empieza: la pantalla de AUTOSERVICIO (la misma de Nueva venta) con el borrador ya armado.
    $r = $this->actingAs($this->user, 'admin')->postJson(route('admin.autoservicio.pedidos.editar.iniciar', ['pedido' => $original->id]))->assertOk()->json();
    expect($r['url'])->toContain('autoservicio')->toContain('editar='.$r['borrador_id']);
    $this->actingAs($this->user, 'admin')->get($r['url'])->assertOk()->assertSee('data-edicion-id', false);

    $estado = $this->actingAs($this->user, 'admin')->getJson(route('admin.autoservicio.estado', ['borrador' => $r['borrador_id']]))->assertOk()->json();
    expect($estado['edicion']['pedido']['id'])->toBe((int) $original->id)
        ->and($estado['edicion']['motivo_obligatorio'])->toBeFalse()
        ->and($estado['edicion']['tipo'])->toBe('cliente')
        ->and($estado['edicion']['comparacion']['hay_cambios'])->toBeFalse();

    // Cambia: de la variante A (2) a la variante B (2). Sin motivo (opcional para el cliente).
    app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->a->id => 0, $this->b->id => 2], $this->user);
    $total = $this->actingAs($this->user, 'admin')->getJson(route('admin.autoservicio.estado', ['borrador' => $r['borrador_id']]))->json('total_esperado');
    $ok = f03f_sinCommitPrematuro(fn () => $this->actingAs($this->user, 'admin')->postJson(route('admin.autoservicio.confirmar', ['borrador' => $r['borrador_id']]), ['total_esperado' => $total])->assertOk()->json());

    expect($ok['edicion']['reemplaza_id'])->toBe((int) $original->id)
        ->and($ok['edicion']['reemplaza'])->toBe((string) $original->increment_id)
        ->and($ok['order_id'])->not->toBe((int) $original->id)
        ->and(DB::table('orders')->where('id', $original->id)->value('status'))->toBe('canceled')
        ->and((int) DB::table('orders')->where('id', $ok['order_id'])->value('customer_id'))->toBe((int) $this->cliente->id)
        // El corregido sigue siendo del cliente en la atribucion de EMPRESA (ecommerce), como cualquier pedido de autoservicio.
        ->and(\ByLopez\VentasAsesor\Models\AtribucionPedido::query()->where('order_id', $ok['order_id'])->firstOrFail()->commercial_owner_type->value)->toBe('company')
        ->and((int) DB::table('product_ordered_inventories')->where('product_id', $this->a->id)->sum('qty'))->toBe(0)
        ->and((int) DB::table('product_ordered_inventories')->where('product_id', $this->b->id)->sum('qty'))->toBe(2)
        ->and(PedidoEdicion::query()->where('original_order_id', $original->id)->value('estado'))->toBe('completada');

    // Los dos pedidos se enlazan y el original ya no se puede editar.
    $dOriginal = $this->actingAs($this->user, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $original->id]))->json('edicion');
    $dNuevo = $this->actingAs($this->user, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $ok['order_id']]))->json('edicion');
    expect($dOriginal['puede'])->toBeFalse()->and($dOriginal['reemplazado_por']['numero'])->toBe((string) $ok['numero'])
        ->and($dNuevo['reemplaza']['numero'])->toBe((string) $original->increment_id);
});

test('ED-09 el cliente con un pago verificado no edita solo: se le pide escribir; cancelar la edicion deja todo como estaba', function () {
    pagb_corte('2000-01-01');
    $original = edc_pedido($this);
    $admin = d10_admin();

    // Cancelar a mitad de camino: el pedido y su reserva quedan intactos.
    $r = $this->actingAs($this->user, 'admin')->postJson(route('admin.autoservicio.pedidos.editar.iniciar', ['pedido' => $original->id]))->assertOk()->json();
    $this->actingAs($this->user, 'admin')->postJson(route('admin.autoservicio.ediciones.cancelar', ['edicion' => $r['edicion_id']]))->assertOk();
    expect((int) DB::table('product_ordered_inventories')->where('product_id', $this->a->id)->sum('qty'))->toBe(2)
        ->and(DB::table('orders')->where('id', $original->id)->value('status'))->not->toBe('canceled')
        ->and(PedidoEdicion::query()->find($r['edicion_id'])->estado)->toBe('cancelada');

    // Un pedido suyo hecho por una asesora (contra entrega, factura pendiente) con un pago verificado: 403 con «Escríbenos…» y el detalle lo explica.
    $asesor = f03b_admin('custom', ['ventas_asesor', 'ventas_asesor.operar_como_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.create']);
    $borrador = f03f_borradorListo($this->cliente->id, $asesor, [[$this->configurable, $this->b, 1]], 'envio_nacional');
    $conPago = Order::query()->findOrFail(f03f_sinCommitPrematuro(fn () => app(\ByLopez\VentasAsesor\Services\Venta\ConfirmarVentaService::class)->confirmar($borrador->id, $asesor, f03f_total($borrador)))->orderId);
    d10_pagar($admin, $conPago->id, '4000');
    $x = $this->actingAs($this->user, 'admin')->postJson(route('admin.autoservicio.pedidos.editar.iniciar', ['pedido' => $conPago->id]))->assertStatus(403)->json();
    expect($x['mensaje'])->toContain('Escríbenos');
    $d = $this->actingAs($this->user, 'admin')->getJson(route('admin.autoservicio.pedidos.show', ['pedido' => $conPago->id]))->json('edicion');
    expect($d['puede'])->toBeFalse()->and($d['mensaje'])->toContain('Escríbenos');
});

test('ED-10 botones y enlaces del admin: Editar pedido para quien puede, aviso si otra persona edita, enlaces entre original y corregido', function () {
    $this->withoutVite();
    $permisos = ['ventas_asesor', 'ventas_asesor.operar_como_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.create', \ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor::PERMISO_PEDIDOS_VER_PROPIOS];
    $asesor = f03b_admin('custom', $permisos);
    $coordinador = f03b_admin('custom', array_merge($permisos, [\ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor::PERMISO_PEDIDOS_VER_TODOS]));
    $sinPermiso = f03b_admin('custom', ['ventas_asesor', 'ventas_asesor.pedidos']);
    $borrador = f03f_borradorListo($this->cliente->id, $asesor, [[$this->configurable, $this->a, 1]], 'envio_nacional');
    $original = Order::query()->findOrFail(f03f_sinCommitPrematuro(fn () => app(\ByLopez\VentasAsesor\Services\Venta\ConfirmarVentaService::class)->confirmar($borrador->id, $asesor, f03f_total($borrador)))->orderId);

    $boton = fn ($actor, $o) => (function () use ($actor, $o) {
        $this->actingAs($actor, 'admin');

        return view('ventasasesor::admin.pedidos.boton-editar', ['pedido' => $o])->render();
    })->call($this);

    expect($boton($asesor, $original))->toContain('data-editar-pedido="'.$original->id.'"')->toContain('Editar pedido')
        ->and($boton($sinPermiso, $original))->not->toContain('data-editar-pedido');

    // El asesor empieza: ahora ve «Continuar edición»; el coordinador ve el aviso (otra persona edita), no el boton.
    $r = app(\ByLopez\VentasAsesor\Services\Edicion\EditarPedidoService::class)->iniciar($asesor, $original->id);
    expect($boton($asesor, $original))->toContain('Continuar edición')
        ->and($boton($coordinador, $original))->toContain('data-pedido-en-edicion')->not->toContain('data-editar-pedido');

    // Guarda: el original y el corregido se enlazan; el original ya no ofrece editar.
    app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->b->id => 1], $asesor);
    $total = app(NuevaVentaService::class)->estado($r['borrador_id'])->totalEsperado;
    $res = f03f_sinCommitPrematuro(fn () => app(\ByLopez\VentasAsesor\Services\Edicion\ReemplazarPedidoService::class)->guardar($asesor, $r['borrador_id'], $total, 'Cambio de talla pedido por el cliente'));
    $enlace = fn ($o) => view('ventasasesor::admin.pedidos.enlace-edicion', ['pedido' => $o])->render();

    expect($enlace($original))->toContain('data-enlace-edicion')->toContain('#'.$res['nuevo']['numero'])
        ->and($enlace(Order::query()->find($res['nuevo']['id'])))->toContain('#'.$original->increment_id)
        ->and($boton($asesor, $original))->not->toContain('data-editar-pedido')
        ->and(app(PoliticaEdicionPedido::class)->vinculos((int) $original->id)['reemplazado_por']['id'])->toBe((int) $res['nuevo']['id']);
});
