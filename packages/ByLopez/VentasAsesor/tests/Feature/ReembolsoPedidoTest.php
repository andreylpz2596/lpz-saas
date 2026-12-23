<?php

use ByLopez\VentasAsesor\Enums\CanalVenta;
use ByLopez\VentasAsesor\Enums\EstadoAtribucion;
use ByLopez\VentasAsesor\Enums\MecanismoCreacion;
use ByLopez\VentasAsesor\Enums\OrigenPropiedadComercial;
use ByLopez\VentasAsesor\Enums\TipoPropiedadComercial;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor as Autz;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Webkul\User\Models\Admin;

require_once __DIR__.'/../helpersFase03b.php';
require_once __DIR__.'/../helpersRt04b1a.php';

uses(TestCase::class);

beforeEach(fn () => Mail::fake());

/*
| Boton «Reembolso» en Mis ventas / Pedidos: solo el administrador autorizado; replica el reembolso nativo de Bagisto
| (mismo RefundRepository): crea el Refund, devuelve la prenda al inventario y CIERRA el pedido.
*/

function rpd_admin(): Admin
{
    $admin = f03b_admin('all');
    config(['ventasasesor.credito.rol_administrador_id' => (int) $admin->role_id]);

    return $admin;
}

function rpd_pedido(Admin $asesor): array
{
    $e = rt04b1a_pedido();
    $pedido = $e['pedido'];
    // Un solo item de 1 unidad: reembolsarlo TODO debe cerrar el pedido.
    DB::table('order_items')->where('id', $e['item']->id)->update(['qty_ordered' => 1]);
    DB::table('orders')->where('id', $pedido->id)->update(['status' => 'processing']);

    DB::table('bylopez_va_order_attributions')->insert([
        'order_id' => $pedido->id, 'advisor_id' => $asesor->id, 'advisor_name_snapshot' => $asesor->name,
        'commercial_owner_type' => TipoPropiedadComercial::ASESOR->value, 'commercial_owner_source' => OrigenPropiedadComercial::AUTO_ASESOR->value,
        'sales_channel' => CanalVenta::WHATSAPP->value, 'creation_source' => MecanismoCreacion::VENTAS_ASESOR->value,
        'attribution_status' => EstadoAtribucion::COMPLETA->value, 'created_at' => now(), 'updated_at' => now(),
    ]);

    rt04b1a_facturar($pedido->fresh(), $e['item']->fresh());

    return ['pedido' => $pedido->fresh(), 'item' => $e['item']->fresh()];
}

test('RP-01 el administrador ve el boton en el listado y en el detalle; la pagina de reembolso abre', function () {
    $admin = rpd_admin();
    $p = rpd_pedido($admin);

    $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index'))->assertOk()->assertSee('data-reembolso="'.$p['pedido']->id.'"', false);
    $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $p['pedido']->id]))->assertOk()->assertSee('data-reembolso="'.$p['pedido']->id.'"', false);
    $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.reembolso.create', $p['pedido']->id))->assertOk()->assertSee('data-reembolso-aviso', false);
});

test('RP-02 quien NO es el administrador autorizado no ve el boton ni entra a ninguna ruta (asesor, y un rol all que no es el administrador)', function () {
    $admin = rpd_admin();
    $asesor = f03b_admin('custom', [Autz::PERMISO_MODULO, 'ventas_asesor.pedidos', Autz::PERMISO_PEDIDOS_VER_PROPIOS]);
    $otroAll = f03b_admin('all');
    $p = rpd_pedido($asesor);
    $id = $p['pedido']->id;
    $datos = ['refund' => ['items' => [$p['item']->id => 1], 'shipping' => 0, 'adjustment_refund' => 0, 'adjustment_fee' => 0]];

    $this->actingAs($asesor, 'admin')->get(route('admin.ventas_asesor.pedidos.index'))->assertOk()->assertDontSee('data-reembolso=', false);

    foreach ([$asesor, $otroAll] as $quien) {
        expect($this->actingAs($quien, 'admin')->get(route('admin.ventas_asesor.pedidos.reembolso.create', $id))->getStatusCode())->toBeIn([401, 403])
            ->and($this->actingAs($quien, 'admin')->post(route('admin.ventas_asesor.pedidos.reembolso.store', $id), $datos)->getStatusCode())->toBeIn([401, 403])
            ->and($this->actingAs($quien, 'admin')->postJson(route('admin.ventas_asesor.pedidos.reembolso.totales', $id), $datos)->getStatusCode())->toBeIn([401, 403]);
    }

    expect(DB::table('refunds')->where('order_id', $id)->count())->toBe(0)
        ->and(DB::table('orders')->where('id', $id)->value('status'))->toBe('processing');
});

test('RP-03 reembolsar TODO cierra el pedido, crea el Refund, marca lo reembolsado y es una sola vez', function () {
    $admin = rpd_admin();
    $p = rpd_pedido($admin);
    $id = $p['pedido']->id;
    $datos = ['refund' => ['items' => [$p['item']->id => 1], 'shipping' => 0, 'adjustment_refund' => 0, 'adjustment_fee' => 0]];

    $totales = $this->actingAs($admin, 'admin')->postJson(route('admin.ventas_asesor.pedidos.reembolso.totales', $id), $datos)->assertOk()->json();
    expect((float) $totales['subtotal']['price'])->toBeGreaterThan(0);

    $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.pedidos.reembolso.store', $id), $datos)
        ->assertRedirect(route('admin.ventas_asesor.pedidos.index', ['pedido' => $id]));

    expect(DB::table('refunds')->where('order_id', $id)->count())->toBe(1)
        ->and((int) DB::table('order_items')->where('id', $p['item']->id)->value('qty_refunded'))->toBe(1)
        ->and(DB::table('orders')->where('id', $id)->value('status'))->toBe('closed');

    // Ya cerrado: no hay boton y repetir no crea otro reembolso.
    $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.reembolso.create', $id))->assertRedirect();
    $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.pedidos.reembolso.store', $id), $datos)->assertRedirect();

    expect(DB::table('refunds')->where('order_id', $id)->count())->toBe(1);
});

test('RP-04 una cantidad mayor a la reembolsable se rechaza sin crear nada', function () {
    $admin = rpd_admin();
    $p = rpd_pedido($admin);
    $id = $p['pedido']->id;

    $this->actingAs($admin, 'admin')->post(route('admin.ventas_asesor.pedidos.reembolso.store', $id), ['refund' => ['items' => [$p['item']->id => 5], 'shipping' => 0, 'adjustment_refund' => 0, 'adjustment_fee' => 0]])
        ->assertRedirect()->assertSessionHas('error');

    expect(DB::table('refunds')->where('order_id', $id)->count())->toBe(0);
});
