<?php

use ByLopez\VentasAsesor\Services\Pedidos\ConsultaPedidosAsesorService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| Detalle del pedido: junto a «Productos» se ven las prendas por público (caballero, dama, niño) y el total. Solo lectura.
*/

function vpr_item(string $sku, string $nombre, int $cantidad, int $canceladas = 0): object
{
    return (object) ['sku' => $sku, 'name' => $nombre, 'qty_ordered' => $cantidad, 'qty_canceled' => $canceladas];
}

test('suma por público según el código (adulto, niño y crop top), descuenta canceladas y el total cuadra', function () {
    $r = ConsultaPedidosAsesorService::resumenPorPublico(collect([
        vpr_item('106H-DZ-M', 'Camiseta Negro Hombre M', 3),
        vpr_item('106H-DZ-L', 'Camiseta Negro Hombre L', 2, 1),
        vpr_item('115D-DZ-S', 'Camiseta Verde Cali Mujer S', 4),
        vpr_item('106D-TP-U', 'Crop Top Negro', 1),
        vpr_item('115N-DZ-6', 'Camiseta Verde Cali Niño 6-8', 5),
        vpr_item('temporary-sku-1', 'Camiseta Roja NIÑO', 1),
        vpr_item('VIEJO-2', 'Camiseta Azul Hombre', 1),
        vpr_item('VIEJO-3', 'Accesorio', 2),
    ]));

    expect($r['publicos'])->toBe(['caballero' => 5, 'dama' => 5, 'nino' => 6, 'otros' => 2])
        ->and($r['total'])->toBe(18);
});

test('no muestra los públicos en cero', function () {
    $r = ConsultaPedidosAsesorService::resumenPorPublico(collect([vpr_item('106H-DZ-M', 'x', 2)]));

    expect($r)->toBe(['publicos' => ['caballero' => 2], 'total' => 2]);
});

test('el detalle del pedido pinta las etiquetas junto a «Productos», con sus estilos en el head', function () {
    pag_linea_base();
    pagb_corte('2000-01-01');

    $admin = pagb_asesor(['ventas_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_all']);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    DB::table('order_items')->where('order_id', $pedido->id)->delete();

    foreach ([['106H-DZ-M', 7], ['115D-DZ-S', 3], ['115N-DZ-6', 2]] as [$sku, $cantidad]) {
        DB::table('order_items')->insert([
            'order_id' => $pedido->id, 'sku' => $sku, 'name' => $sku, 'type' => 'simple', 'qty_ordered' => $cantidad,
            'price' => 8000, 'base_price' => 8000, 'total' => 8000 * $cantidad, 'base_total' => 8000 * $cantidad,
        ]);
    }

    $html = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]))->assertOk()->getContent();
    $head = substr($html, 0, (int) strpos($html, '</head>'));

    expect($html)->toContain('data-resumen-publico')
        ->toMatch('/data-publico="caballero">Caballero <b>7<\/b>/')
        ->toMatch('/data-publico="dama">Dama <b>3<\/b>/')
        ->toMatch('/data-publico="nino">Niño <b>2<\/b>/')
        ->toMatch('/data-publico="total">Total <b>12<\/b>/')
        ->and($head)->toContain('.vpr-chip {');
});
