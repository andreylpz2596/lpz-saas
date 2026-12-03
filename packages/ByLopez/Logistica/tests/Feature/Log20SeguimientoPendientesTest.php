<?php

use ByLopez\Logistica\Services\Entregas\SeguimientoPendientesService;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';

uses(TestCase::class);

/*
| Pendientes de seguimiento en Entregas (solo lectura): guias de 99 Envios sin registrar (sin las historicas) y pedidos de envio
| nacional sin guia. La tabla intermedia del cargue se simula con una tabla TEMPORAL de la sesion (no queda nada en la base).
*/

function log20_tabla_99(array $filas): void
{
    DB::statement('DROP TEMPORARY TABLE IF EXISTS bylopez_cgi_envios_completos');
    DB::statement('CREATE TEMPORARY TABLE bylopez_cgi_envios_completos (
        cg_id BIGINT AUTO_INCREMENT PRIMARY KEY, cg_carga_id BIGINT NULL, cg_codigo VARCHAR(60) NULL, numero_de_guia VARCHAR(60) NULL,
        transportadora VARCHAR(60) NULL, fecha_envio DATETIME NULL, estado_del_envio VARCHAR(80) NULL, valor_comercial DECIMAL(14,2) NULL
    ) DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');

    foreach ($filas as $f) {
        DB::table('bylopez_cgi_envios_completos')->insert($f + ['cg_carga_id' => 1, 'transportadora' => '1', 'estado_del_envio' => 'Creado', 'valor_comercial' => 45000]);
    }
}

beforeEach(function () {
    config(['logistica.seguimiento.arranque_operacion' => '2026-11-16', 'logistica.seguimiento.horas_pedido_sin_guia' => 24]);
});

afterEach(function () {
    DB::statement('DROP TEMPORARY TABLE IF EXISTS bylopez_cgi_envios_completos');
});

test('SEG-1 guias de 99 sin registrar: solo desde el arranque, sin las ya registradas; las historicas se cuentan aparte', function () {
    $sufijo = strtoupper(uniqid());
    $registrada = 'SEGR'.$sufijo;
    $e = log2_pedido(1);
    app(\ByLopez\Logistica\Services\Despachos\DespachoService::class)->despachar(log2_bodega(), log2_s($e, ['numeroGuia' => $registrada]));

    log20_tabla_99([
        ['cg_codigo' => 'GUIA_NO_REGISTRADA', 'numero_de_guia' => 'SEGN'.$sufijo, 'fecha_envio' => '2026-12-02 10:00:00'],
        // La misma guia en una carga posterior: se toma la ULTIMA fila (un solo registro).
        ['cg_codigo' => 'GUIA_NO_REGISTRADA', 'numero_de_guia' => 'SEGN'.$sufijo, 'fecha_envio' => '2026-12-02 10:00:00', 'estado_del_envio' => 'Confirmado'],
        ['cg_codigo' => 'GUIA_NO_REGISTRADA', 'numero_de_guia' => 'SEGH'.$sufijo, 'fecha_envio' => '2026-10-01 09:00:00'],
        // Rechazada en su momento, pero ya se registro en un despacho: no aparece.
        ['cg_codigo' => 'GUIA_NO_REGISTRADA', 'numero_de_guia' => $registrada, 'fecha_envio' => '2026-12-01 09:00:00'],
        // Otro motivo de rechazo: no es una guia sin registrar.
        ['cg_codigo' => 'TRANSPORTADORA_SIN_EQUIVALENCIA', 'numero_de_guia' => 'SEGT'.$sufijo, 'fecha_envio' => '2026-12-01 09:00:00'],
    ]);

    $r = app(SeguimientoPendientesService::class)->guias99SinRegistrar();

    expect($r['total'])->toBe(1)
        ->and($r['historicas'])->toBe(1)
        ->and($r['guias']->pluck('guia')->all())->toBe(['SEGN'.$sufijo])
        ->and($r['guias']->first()->estado)->toBe('Confirmado');
});

test('SEG-2 sin el tipo de cargue activado (sin tabla intermedia) no hay nada que mostrar', function () {
    DB::statement('DROP TEMPORARY TABLE IF EXISTS bylopez_cgi_envios_completos');

    if (DB::select("SHOW TABLES LIKE 'bylopez_cgi_envios_completos'") !== []) {
        $this->markTestSkipped('La base de pruebas tiene la tabla intermedia real.');
    }

    expect(app(SeguimientoPendientesService::class)->guias99SinRegistrar())->toMatchArray(['total' => 0, 'historicas' => 0]);
});

test('SEG-3 pedidos de envio nacional sin guia despues de 24 h; no los recientes, ni con guia, ni recogida, ni ya despachados', function () {
    $viejo = fn (array $e) => DB::table('orders')->where('id', $e['pedido']->id)->update(['created_at' => now()->subYears(3)]);

    $sinGuia = log2_pedido(2);
    $viejo($sinGuia);
    $reciente = log2_pedido(2);
    $conGuia = log2_pedido(1);
    $viejo($conGuia);
    app(\ByLopez\Logistica\Services\Despachos\DespachoService::class)->despachar(log2_bodega(), log2_s($conGuia));
    $recogida = log2_pedido(1, ['envio' => 'pickup']);
    $viejo($recogida);
    $despachado = log2_pedido(1);
    $viejo($despachado);
    DB::table('order_items')->where('order_id', $despachado['pedido']->id)->update(['qty_shipped' => 1]);

    $r = app(SeguimientoPendientesService::class)->pedidosSinGuia();
    $ids = DB::table('orders as o')->whereIn('o.id', [$sinGuia['pedido']->id, $reciente['pedido']->id, $conGuia['pedido']->id, $recogida['pedido']->id, $despachado['pedido']->id])->pluck('id');
    $listados = collect(app(SeguimientoPendientesService::class)->pedidosSinGuia()['pedidos'])->pluck('id')->intersect($ids)->values()->all();

    expect($listados)->toBe([(int) $sinGuia['pedido']->id])
        ->and($r['horas'])->toBe(24)
        ->and((int) collect($r['pedidos'])->firstWhere('id', $sinGuia['pedido']->id)->unidades)->toBe(2);
});

test('SEG-4 Entregas muestra los dos bloques solo con algo pendiente', function () {
    $sufijo = strtoupper(uniqid());
    log20_tabla_99([['cg_codigo' => 'GUIA_NO_REGISTRADA', 'numero_de_guia' => 'SEGV'.$sufijo, 'fecha_envio' => '2026-12-02 10:00:00']]);
    $e = log2_pedido(1);
    DB::table('orders')->where('id', $e['pedido']->id)->update(['created_at' => now()->subYears(3)]);

    $this->actingAs(log2_bodega(), 'admin')->get(route('admin.logistica.entregas.index'))->assertOk()
        ->assertSee('data-seguimiento="guias-99"', false)->assertSee('data-guia-99="SEGV'.$sufijo.'"', false)
        ->assertSee('data-seguimiento="sin-guia"', false)->assertSee('data-pedido-sin-guia="'.$e['pedido']->id.'"', false);
});
