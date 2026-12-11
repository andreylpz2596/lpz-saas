<?php

use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Intercambio;
use ByLopez\Logistica\Services\Posventa\IntercambioTerceroService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../../../VentasAsesor/tests/helpersFase03b.php';

uses(TestCase::class);

/*
| POSVENTA · Intercambio de prendas con terceros (otro negocio): sin cliente, pedido ni dinero. Mueve inventario de una vez por el libro de
| CorteConfeccion (tipo intercambio_tercero), todo o nada, idempotente, anulable (revierte) y con cuenta de prendas por negocio.
*/

defined('INT_BODEGA') || define('INT_BODEGA', ['logistica', 'logistica.posventa', 'logistica.posventa.intercambiar']);
defined('INT_ADMIN') || define('INT_ADMIN', [...INT_BODEGA, 'logistica.posventa.anular']);

/** Dos variantes fisicas (talla XL y L) con stock en la bodega del canal. */
function int_variantes(int $stockXl = 10, int $stockL = 3): array
{
    $conf = f03b_configurable();
    [$xl, $l] = $conf->variants()->take(2)->get()->all();
    f03b_stock($xl, $stockXl);
    f03b_stock($l, $stockL);
    $bodega = (int) core()->getDefaultChannel()->inventory_sources()->where('status', 1)->value('inventory_sources.id');

    return ['xl' => $xl, 'l' => $l, 'conf' => $conf, 'bodega' => $bodega];
}

function int_stock(int $productId, int $bodega): int
{
    return (int) DB::table('product_inventories')->where('product_id', $productId)->where('inventory_source_id', $bodega)->value('qty');
}

function int_vendible(int $productId): int
{
    return (int) DB::table('product_inventory_indices')->where('product_id', $productId)->where('channel_id', core()->getDefaultChannel()->id)->value('qty');
}

function int_datos(array $v, array $extra = []): array
{
    return $extra + [
        'tercero' => 'Creaciones Mati (Iván)', 'contacto' => '3001112233', 'bodega' => $v['bodega'], 'nota' => 'Cambio de tallas',
        'sale' => [['product_id' => (int) $v['xl']->id, 'cantidad' => 2]],
        'entra' => [['product_id' => (int) $v['l']->id, 'cantidad' => 2]],
        'clave' => 'int-'.Str::uuid(),
    ];
}

function int_error(callable $accion): ?string
{
    try {
        $accion();
    } catch (Invalida $e) {
        return $e->codigo;
    }

    return null;
}

test('INT-01 registrar: sale XL y entra L de una vez, con movimientos en el libro (tipo intercambio_tercero, origen e id) y el vendible al dia', function () {
    $v = int_variantes();
    $svc = app(IntercambioTerceroService::class);
    $vendibleXl = int_vendible((int) $v['xl']->id);

    $i = $svc->registrar(int_datos($v), f03b_admin('custom', INT_BODEGA));

    expect($i->estado)->toBe(Intercambio::APLICADO)
        ->and($i->tercero_clave)->toBe('creaciones mati (iván)')
        ->and($i->lineas)->toHaveCount(2)
        ->and(int_stock((int) $v['xl']->id, $v['bodega']))->toBe(8)
        ->and(int_stock((int) $v['l']->id, $v['bodega']))->toBe(5)
        ->and(int_vendible((int) $v['xl']->id))->toBe($vendibleXl - 2);

    $movs = DB::table('bylopez_cc_inventario_movimientos')->where('origen_tipo', 'intercambio_tercero')->where('origen_id', $i->id)->orderBy('id')->get();
    expect($movs)->toHaveCount(2)
        ->and($movs->pluck('tipo_movimiento')->unique()->all())->toBe(['intercambio_tercero'])
        ->and((int) $movs[0]->cantidad_movimiento)->toBe(-2)
        ->and((int) $movs[1]->cantidad_movimiento)->toBe(2)
        ->and($i->lineas->every(fn ($l) => $l->movimiento_inventario_id !== null))->toBeTrue();
});

test('INT-02 todo o nada: si lo que sale no alcanza, no se mueve nada (ni lo que entra) y no queda intercambio', function () {
    $v = int_variantes(1, 3);
    $antes = Intercambio::query()->count();

    $codigo = int_error(fn () => app(IntercambioTerceroService::class)->registrar(int_datos($v), f03b_admin('custom', INT_BODEGA)));

    expect($codigo)->toBe(Invalida::INTERCAMBIO_INVENTARIO)
        ->and(int_stock((int) $v['xl']->id, $v['bodega']))->toBe(1)
        ->and(int_stock((int) $v['l']->id, $v['bodega']))->toBe(3)
        ->and(Intercambio::query()->count())->toBe($antes);
});

test('INT-03 idempotente: la misma clave devuelve el mismo intercambio y no mueve dos veces', function () {
    $v = int_variantes();
    $svc = app(IntercambioTerceroService::class);
    $actor = f03b_admin('custom', INT_BODEGA);
    $datos = int_datos($v);

    $a = $svc->registrar($datos, $actor);
    $b = $svc->registrar($datos, $actor);

    expect($b->id)->toBe($a->id)->and(int_stock((int) $v['xl']->id, $v['bodega']))->toBe(8);
});

test('INT-04 reglas: sin permiso, sin tercero, sin lineas, configurable o cantidad invalida se rechazan sin mover stock', function () {
    $v = int_variantes();
    $svc = app(IntercambioTerceroService::class);
    $bodega = f03b_admin('custom', INT_BODEGA);

    expect(int_error(fn () => $svc->registrar(int_datos($v), f03b_admin('custom', ['logistica', 'logistica.posventa']))))->toBe(Invalida::SIN_PERMISO)
        ->and(int_error(fn () => $svc->registrar(int_datos($v, ['tercero' => ' x ']), $bodega)))->toBe(Invalida::INTERCAMBIO_TERCERO_REQUERIDO)
        ->and(int_error(fn () => $svc->registrar(int_datos($v, ['sale' => [], 'entra' => []]), $bodega)))->toBe(Invalida::INTERCAMBIO_SIN_LINEAS)
        ->and(int_error(fn () => $svc->registrar(int_datos($v, ['entra' => [['product_id' => (int) $v['conf']->id, 'cantidad' => 1]]]), $bodega)))->toBe(Invalida::INTERCAMBIO_VARIANTE_INVALIDA)
        ->and(int_error(fn () => $svc->registrar(int_datos($v, ['sale' => [['product_id' => (int) $v['xl']->id, 'cantidad' => 0]]]), $bodega)))->toBe(Invalida::CANTIDAD_INVALIDA)
        ->and(int_stock((int) $v['xl']->id, $v['bodega']))->toBe(10);
});

test('INT-05 anular revierte el inventario con movimientos contrarios; si lo que entro ya no esta, no se anula', function () {
    $v = int_variantes();
    $svc = app(IntercambioTerceroService::class);
    $admin = f03b_admin('custom', INT_ADMIN);
    $i = $svc->registrar(int_datos($v), $admin);

    expect(int_error(fn () => $svc->anular($i->id, 'Error', f03b_admin('custom', INT_BODEGA))))->toBe(Invalida::SIN_PERMISO)
        ->and(int_error(fn () => $svc->anular($i->id, 'x', $admin)))->toBe(Invalida::MOTIVO_REQUERIDO);

    $anulado = $svc->anular($i->id, 'Se registró por error', $admin);

    expect($anulado->estado)->toBe(Intercambio::ANULADO)
        ->and(int_stock((int) $v['xl']->id, $v['bodega']))->toBe(10)
        ->and(int_stock((int) $v['l']->id, $v['bodega']))->toBe(3)
        ->and($anulado->lineas->every(fn ($l) => $l->movimiento_reverso_id !== null))->toBeTrue()
        ->and(int_error(fn () => $svc->anular($i->id, 'Otra vez', $admin)))->toBe(Invalida::INTERCAMBIO_NO_ANULABLE);

    // Lo que entro (5 L) ya se vendio: no alcanza para devolverlo, no se anula y nada cambia.
    $j = $svc->registrar(int_datos($v, ['sale' => [], 'entra' => [['product_id' => (int) $v['l']->id, 'cantidad' => 5]]]), $admin);
    f03b_stock($v['l'], 1);
    expect(int_error(fn () => $svc->anular($j->id, 'Se registró por error', $admin)))->toBe(Invalida::INTERCAMBIO_INVENTARIO)
        ->and(Intercambio::query()->findOrFail($j->id)->estado)->toBe(Intercambio::APLICADO);
});

test('INT-06 cuenta de prendas por negocio: salieron − entraron, sin importar mayusculas/espacios; los anulados no cuentan', function () {
    $v = int_variantes(20, 20);
    $svc = app(IntercambioTerceroService::class);
    $admin = f03b_admin('custom', INT_ADMIN);
    $nombre = 'Negocio Prueba '.Str::random(6);

    $svc->registrar(int_datos($v, ['tercero' => $nombre, 'sale' => [['product_id' => (int) $v['xl']->id, 'cantidad' => 3]], 'entra' => []]), $admin);
    $svc->registrar(int_datos($v, ['tercero' => '  '.mb_strtoupper($nombre).' ', 'sale' => [], 'entra' => [['product_id' => (int) $v['l']->id, 'cantidad' => 1]]]), $admin);
    $x = $svc->registrar(int_datos($v, ['tercero' => $nombre, 'sale' => [['product_id' => (int) $v['xl']->id, 'cantidad' => 4]], 'entra' => []]), $admin);
    $svc->anular($x->id, 'No se hizo', $admin);

    $saldo = collect($svc->saldos())->firstWhere('clave', Intercambio::clave($nombre));
    expect($saldo['salieron'])->toBe(3)->and($saldo['entraron'])->toBe(1)->and($saldo['saldo'])->toBe(2)->and($saldo['intercambios'])->toBe(2);
});

test('INT-07 HTTP: la pestaña se ve con permiso de posventa, el boton solo con intercambiar; ACL por ruta y contrato JSON', function () {
    $v = int_variantes();
    $ver = f03b_admin('custom', ['logistica', 'logistica.posventa']);
    $bodega = f03b_admin('custom', INT_BODEGA);
    $denegado = fn ($r) => expect($r->getStatusCode())->toBeIn([401, 403]);

    $this->actingAs($ver, 'admin')->get(route('admin.logistica.posventa.intercambios.index'))
        ->assertOk()->assertSee('Intercambios con otros negocios')->assertDontSee('data-int-nuevo', false);
    $this->actingAs($ver, 'admin')->get(route('admin.logistica.posventa.index'))->assertOk()->assertSee('data-pv-pestana="intercambios"', false);
    $denegado($this->actingAs($ver, 'admin')->postJson(route('admin.logistica.posventa.intercambios.guardar'), int_datos($v)));

    $this->actingAs($bodega, 'admin')->get(route('admin.logistica.posventa.intercambios.index'))->assertOk()->assertSee('data-int-nuevo', false)->assertSee('<v-intercambio', false);

    $sku = (string) $v['xl']->sku;
    $this->actingAs($bodega, 'admin')->getJson(route('admin.logistica.posventa.intercambios.variantes', ['q' => $sku, 'bodega' => $v['bodega']]))
        ->assertOk()->assertJsonPath('ok', true)->assertJsonFragment(['product_id' => (int) $v['xl']->id, 'stock' => 10]);

    $r = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.intercambios.guardar'), int_datos($v))->assertOk()->assertJsonPath('ok', true);
    $id = (int) $r->json('intercambio_id');
    expect(int_stock((int) $v['xl']->id, $v['bodega']))->toBe(8);

    $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.intercambios.guardar'), int_datos($v, ['sale' => [['product_id' => (int) $v['xl']->id, 'cantidad' => 99]]]))
        ->assertStatus(409)->assertJsonPath('codigo', Invalida::INTERCAMBIO_INVENTARIO);

    // Bodega no anula; admin si.
    $denegado($this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.intercambios.anular', $id), ['motivo' => 'Error de registro']));
    $this->actingAs(f03b_admin('custom', INT_ADMIN), 'admin')->postJson(route('admin.logistica.posventa.intercambios.anular', $id), ['motivo' => 'Error de registro'])
        ->assertOk()->assertJsonPath('intercambio_id', $id);
    expect(int_stock((int) $v['xl']->id, $v['bodega']))->toBe(10);

    $this->actingAs($bodega, 'admin')->get(route('admin.logistica.posventa.intercambios.index'))->assertOk()->assertSee('Creaciones Mati (Iván)');
});
