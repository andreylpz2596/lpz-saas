<?php

use ByLopez\VentasAsesor\Services\Tableros\TableroGerencialService;
use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero;
use ByLopez\VentasAsesor\Support\Tableros\PeriodoTablero;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Webkul\Sales\Models\Order;
use Webkul\User\Models\Admin;
use Webkul\User\Models\Role;

require_once __DIR__.'/../helpersFase03b.php';
require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
 * Doc. 37 — Tableros gerenciales. Las cifras salen de pedidos fijados en marzo de 2031 (ningun otro dato de la base cae ahi):
 * unidades netas (− canceladas − reembolsadas), facturacion con descuento, costo congelado, ganancia neta con transporte
 * asumido, grupos, productos, tallas y permisos (solo el administrador autorizado).
 */

beforeEach(function () {
    config()->set('ventasasesor.credito.rol_administrador_id', 1);
    pagb_corte(null);
});

function tab37_linea(Order $pedido, string $skuPadre, string $nombre, string $talla, int $pedidas, float $precio, ?float $costo, array $extra = []): int
{
    $base = ['order_id' => $pedido->id, 'qty_ordered' => $pedidas, 'qty_canceled' => 0, 'qty_refunded' => 0, 'base_discount_amount' => 0, 'created_at' => $pedido->created_at, 'updated_at' => $pedido->created_at];
    $padre = (int) DB::table('order_items')->insertGetId(array_merge($base, [
        'sku' => $skuPadre, 'name' => $nombre, 'type' => 'configurable', 'product_id' => 900000 + crc32($skuPadre) % 90000, 'price' => $precio, 'base_price' => $precio,
        'total' => $precio * $pedidas, 'base_total' => $precio * $pedidas,
    ], $extra));
    DB::table('order_items')->insert(array_merge($base, [
        'parent_id' => $padre, 'sku' => $skuPadre.'-'.$talla, 'name' => $nombre.' '.$talla, 'type' => 'simple', 'price' => 0, 'base_price' => 0,
    ]));

    if ($costo !== null) {
        DB::table('bylopez_va_costos_venta')->insert([
            'order_id' => $pedido->id, 'order_item_id' => $padre, 'costo_unitario' => $costo, 'fuente' => 'prueba', 'autoridad_comision' => 1,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $padre;
}

function tab37_periodo(): PeriodoTablero
{
    return PeriodoTablero::desde('rango', '2031-03-01', '2031-03-31');
}

function tab37_escenario(): array
{
    $mayorista = f03b_cliente(f03b_grupo('Mayorista'), ['first_name' => 'Ana', 'last_name' => 'Mayor']);
    $general = f03b_cliente(f03b_grupo('General'), ['first_name' => 'Beto', 'last_name' => 'Menor']);
    $fecha = CarbonImmutable::parse('2031-03-10 15:00:00', config('app.timezone'));

    $p1 = pagb_pedido($mayorista, 96000, ['created_at' => $fecha, 'status' => 'completed']);
    tab37_linea($p1, '201H-DZ', 'Camiseta Piel Durazno Rojo Hombre', 'M', 10, 8000, 5500, ['qty_canceled' => 2]);   // 8 netas
    tab37_linea($p1, '301D-DZ', 'Camiseta Piel Durazno Negro Mujer', 'S', 5, 8000, 5500, ['qty_refunded' => 1]);    // 4 netas

    $p2 = pagb_pedido($general, 133000, ['created_at' => $fecha->addDays(5), 'base_shipping_amount' => 12000]);
    tab37_linea($p2, '201H-DZ', 'Camiseta Piel Durazno Rojo Hombre', 'L', 20, 7000, 5500, ['base_discount_amount' => 7000]);

    // Cancelado y fuera de rango: no cuentan.
    $cancelado = pagb_pedido($general, 50000, ['created_at' => $fecha, 'status' => 'canceled']);
    tab37_linea($cancelado, '201H-DZ', 'Camiseta Piel Durazno Rojo Hombre', 'M', 50, 1000, 500);
    $fuera = pagb_pedido($general, 50000, ['created_at' => $fecha->addMonth()]);
    tab37_linea($fuera, '201H-DZ', 'Camiseta Piel Durazno Rojo Hombre', 'M', 50, 1000, 500);

    // Transporte asumido por ByLopez en el pedido 2 (cuenta de transportadora).
    $transportadora = (int) DB::table('bylopez_lg_transportadoras')->value('id');
    if ($transportadora > 0) {
        DB::table('bylopez_lg_cuenta_movimientos')->insert([
            'transportadora_id' => $transportadora, 'order_id' => $p2->id, 'concepto' => 'servicio', 'importe' => -3000, 'origen_tipo' => 'ajuste',
            'fecha_operativa' => '2031-03-15', 'idempotency_key' => 'tab37-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return [$mayorista, $general, $p1, $p2, $transportadora > 0 ? 3000.0 : 0.0];
}

test('T37 cifras del tablero gerencial: unidades netas, facturacion, costo, ganancia neta y grupos', function () {
    [, , , , $asumido] = tab37_escenario();

    $d = app(TableroGerencialService::class)->gerencial(tab37_periodo());
    $a = $d['actual'];

    // 8 + 4 + 20 camisetas; 64.000 + 32.000 + (140.000 − 7.000); costo 32 × 5.500.
    expect($a['unidades'])->toBe(32)
        ->and($a['venta'])->toBe(229000.0)
        ->and($a['costo'])->toBe(176000.0)
        ->and($a['bruta'])->toBe(53000.0)
        ->and($a['asumido'])->toBe($asumido)
        ->and($a['neta'])->toBe(53000.0 - $asumido)
        ->and($a['pedidos'])->toBe(2)
        ->and($a['clientes'])->toBe(2)
        ->and($a['ticket'])->toBe(114500.0)
        ->and($a['envios'])->toBe(12000.0)
        ->and($a['lineas_sin_costo'])->toBe(0)
        ->and($d['anterior']['venta'])->toBe(0.0);

    $mayorista = collect($d['grupos'])->first(fn ($g, $k) => str_contains($k, 'Mayorista'));
    $general = collect($d['grupos'])->first(fn ($g, $k) => str_contains($k, 'General'));
    expect($mayorista['venta'])->toBe(96000.0)->and($mayorista['neta'])->toBe(30000.0)->and($mayorista['unidades'])->toBe(12)
        ->and($general['venta'])->toBe(133000.0)->and($general['neta'])->toBe(23000.0 - $asumido)->and($general['precio_promedio'])->toBe(6650.0)
        ->and(array_key_first($d['grupos']))->toContain('General');

    expect($d['categorias']['Hombre']['unidades'])->toBe(28)->and($d['categorias']['Mujer']['unidades'])->toBe(4)
        ->and(array_sum(array_column($d['tendencia'], 'venta')))->toBe(229000.0);

    // Comparacion solo con un periodo anterior completo: febrero de 2031 lo esta; un periodo anterior a toda venta, no.
    expect($d['comparable'])->toBeTrue()
        ->and(app(TableroGerencialService::class)->gerencial(PeriodoTablero::desde('rango', '2000-01-01', '2000-01-31'))['comparable'])->toBeFalse();
});

test('T37 productos y clientes: referencia, color, tallas y mejores clientes', function () {
    [$mayorista, $general] = tab37_escenario();

    $d = app(TableroGerencialService::class)->productosClientes(tab37_periodo());
    $top = $d['productos'][0];

    expect($top['nombre'])->toBe('Rojo Hombre')->and($top['color'])->toBe('Rojo')->and($top['categoria'])->toBe('Hombre')->and($top['unidades'])->toBe(28)
        ->and(array_keys($d['tallas']))->toBe(['S', 'M', 'L'])
        ->and($d['tallas']['L']['unidades'])->toBe(20)
        ->and(array_key_first($d['colores']))->toBe('Rojo')
        ->and(array_column($d['clientes'], 'customer_id'))->toBe([$general->id, $mayorista->id])
        ->and($d['clientes'][0]['nuevo'])->toBeTrue() // primera compra valida en marzo (la de abril es posterior)
        ->and($d['nuevos']['clientes'])->toBe(2)
        ->and($d['clientes_total'])->toBe(2);

    // Alerta de agotados: las 15 mas urgentes y los conteos TOTALES por separado (el indicador no se limita a las filas visibles).
    $alerta = $d['agotandose'];
    expect($alerta)->toHaveKeys(['filas', 'agotados', 'por_agotarse'])
        ->and(count($alerta['filas']))->toBeLessThanOrEqual(15)
        ->and($alerta['agotados'] + $alerta['por_agotarse'])->toBeGreaterThanOrEqual(count($alerta['filas']));
});

test('T37 formato: pesos enteros, signo en negativos y cifras cortas', function () {
    expect(FormatoTablero::dinero(29372400.7))->toEndWith(' 29.372.401')
        ->and(FormatoTablero::dinero(8500))->toEndWith(' 8.500')
        ->and(FormatoTablero::dinero(-3000.4))->toStartWith('-')->toEndWith(' 3.000')
        ->and(FormatoTablero::corto(66592300))->toEndWith(' 66,6 M')
        ->and(FormatoTablero::variacion(150, 0))->toBeNull()
        ->and(FormatoTablero::variacion(150, 100))->toBe(['pct' => 50.0, 'sube' => true]);
});

test('T37 periodo: mes anterior, rango invertido y periodo de comparacion de la misma duracion', function () {
    $ahora = CarbonImmutable::parse('2026-12-23 10:00', PeriodoTablero::ZONA);

    $mesAnterior = PeriodoTablero::desde('mes_anterior', ahora: $ahora);
    expect($mesAnterior->inicio->toDateString())->toBe('2026-11-01')->and($mesAnterior->ultimoDia()->toDateString())->toBe('2026-11-30')
        ->and($mesAnterior->inicioAnterior->toDateString())->toBe('2026-10-01')->and($mesAnterior->finAnterior->toDateString())->toBe('2026-11-01');

    $mes = PeriodoTablero::desde('mes', ahora: $ahora);
    expect($mes->inicio->toDateString())->toBe('2026-12-01')->and($mes->fin->toDateString())->toBe('2026-12-24')
        ->and($mes->inicioAnterior->toDateString())->toBe('2026-11-01')->and($mes->finAnterior->toDateString())->toBe('2026-11-24');

    $rango = PeriodoTablero::desde('rango', '2026-12-10', '2026-12-01', $ahora);
    expect($rango->inicio->toDateString())->toBe('2026-12-01')->and($rango->ultimoDia()->toDateString())->toBe('2026-12-10')
        ->and($rango->inicioAnterior->toDateString())->toBe('2026-11-21')->and($rango->agrupar)->toBe('dia');

    expect(PeriodoTablero::desde('inventado', ahora: $ahora)->clave)->toBe('mes')
        ->and(PeriodoTablero::desde('anio', ahora: $ahora)->agrupar)->toBe('mes');
});

test('T37 solo el administrador autorizado abre los tableros y los ve en «Administracion»', function () {
    tab37_escenario();
    $admin = Admin::factory()->create(['role_id' => 1]);
    $otroAll = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'all', 'permissions' => null])->id]);
    $custom = Admin::factory()->create(['role_id' => Role::factory()->create(['permission_type' => 'custom', 'permissions' => [
        'ventas_asesor', 'ventas_asesor.operar_como_asesor', 'ventas_asesor.rentabilidad', 'ventas_asesor.rentabilidad.view', 'ventas_asesor.kpis.view_all',
    ]])->id]);
    $q = ['periodo' => 'rango', 'desde' => '2031-03-01', 'hasta' => '2031-03-31'];

    $html = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.tableros.gerencial', $q))->assertOk()->getContent();
    expect($html)->toContain('Ganancia por grupo de cliente')->toContain('$ 229.000')->toContain('De la facturación a la ganancia')
        ->toContain('href="'.route('admin.ventas_asesor.tableros.productos_clientes').'"');

    $html = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.tableros.productos_clientes', $q))->assertOk()->getContent();
    expect($html)->toContain('Lo que más se vende')->toContain('Rojo')->toContain('Mejores clientes');

    // Otro rol `all`: 403 del controlador. Rol personalizado: lo frena antes el bouncer de Bagisto (401). Ninguno ve cifras.
    foreach ([$otroAll, $custom] as $actor) {
        foreach (['admin.ventas_asesor.tableros.gerencial', 'admin.ventas_asesor.tableros.productos_clientes'] as $ruta) {
            $r = $this->actingAs($actor, 'admin')->get(route($ruta, $q));
            expect($r->getStatusCode())->toBeIn([401, 403])->and($r->getContent())->not->toContain('$ 229.000');
        }
    }
    $this->actingAs($otroAll, 'admin')->get(route('admin.ventas_asesor.tableros.gerencial'))->assertForbidden();
});
