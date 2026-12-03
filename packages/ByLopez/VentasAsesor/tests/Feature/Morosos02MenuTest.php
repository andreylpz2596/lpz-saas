<?php

use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

uses(TestCase::class);

/*
| «Clientes morosos» como opcion propia de Ventas Asesor (segundo nivel del menu): la clave del menu es el permiso, y la migracion
| la renombra SOLO en los roles que ya la tenian (nadie gana ni pierde acceso). Reversible.
*/

test('MOR-M1 menu y ACL en segundo nivel con la misma clave que exige el servicio', function () {
    $menu = collect(config('menu.admin'))->firstWhere('key', 'ventas_asesor.morosos');
    $acl = collect(config('acl'))->firstWhere('key', 'ventas_asesor.morosos');

    expect($menu)->not->toBeNull()
        ->and($menu['route'])->toBe('admin.ventas_asesor.cartera.morosos')
        ->and(substr_count($menu['key'], '.'))->toBe(1)
        ->and($acl)->not->toBeNull()
        ->and(AutorizacionVentasAsesor::PERMISO_CARTERA_MOROSOS)->toBe('ventas_asesor.morosos')
        ->and(collect(config('menu.admin'))->firstWhere('key', 'ventas_asesor.cartera.morosos'))->toBeNull();
});

test('MOR-M2 la migracion renombra la hoja solo en los roles que la tenian y se revierte', function () {
    $migracion = require base_path('packages/ByLopez/VentasAsesor/src/Database/Migrations/2026_12_03_000001_mover_permiso_morosos_a_segundo_nivel.php');
    $rol = fn (array $p) => DB::table('roles')->insertGetId(['name' => 'MOR-M2 '.uniqid(), 'description' => 'prueba', 'permission_type' => 'custom', 'permissions' => json_encode($p), 'created_at' => now(), 'updated_at' => now()]);
    $permisos = fn (int $id) => json_decode(DB::table('roles')->where('id', $id)->value('permissions'), true);

    $con = $rol(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.morosos']);
    $sin = $rol(['ventas_asesor', 'ventas_asesor.cartera']);

    $migracion->up();

    expect($permisos($con))->toBe(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.morosos'])
        ->and($permisos($sin))->toBe(['ventas_asesor', 'ventas_asesor.cartera']);

    $migracion->down();

    expect($permisos($con))->toBe(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.morosos']);
});
