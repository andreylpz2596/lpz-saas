<?php

use ByLopez\Logistica\Services\Entregas\ConsultaEntregaService;
use ByLopez\Logistica\Support\AlertaProveedor;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/../../../VentasAsesor/tests/helpersFase03b.php';

uses(TestCase::class);

/*
| LOG-12 — semaforo de seguimiento segun 99 Envios en la bandeja de Entregas (rojo: requiere accion; ambar: sin movimiento;
| verde: entregada segun 99 y falta registrarla). SOLO presentacion/filtro. Datos SINTETICOS (prefijo LGAL-), lpz_saas_testing.
*/

const AL_PREFIJO = 'LGAL-';

afterEach(function () {
    $ordenes = DB::table('orders')->where('increment_id', 'like', AL_PREFIJO.'%')->pluck('id');
    $envios = DB::table('shipments')->whereIn('order_id', $ordenes)->pluck('id');
    $guias = DB::table('bylopez_lg_guias')->whereIn('order_id', $ordenes)->pluck('id');
    DB::table('bylopez_lg_guia_estados_proveedor')->whereIn('guia_id', $guias)->delete();
    DB::table('bylopez_lg_guias')->whereIn('id', $guias)->delete();
    DB::table('shipment_items')->whereIn('shipment_id', $envios)->delete();
    DB::table('shipments')->whereIn('id', $envios)->delete();
    DB::table('orders')->whereIn('id', $ordenes)->delete();
});

/** Envio sintetico con 2 unidades despachadas (pendientes) y el estado de 99 Envios dado. Devuelve [envio, numero de pedido]. */
function al_envio(string $estado, string $fechaEstado): array
{
    $numero = AL_PREFIJO.uniqid();
    $orden = DB::table('orders')->insertGetId(['increment_id' => $numero, 'customer_first_name' => 'PRUEBA', 'customer_last_name' => 'ALERTA', 'created_at' => now(), 'updated_at' => now()]);
    $envio = DB::table('shipments')->insertGetId(['order_id' => $orden, 'carrier_code' => 'INTER_RAPIDISIMO', 'track_number' => $numero, 'total_qty' => 2, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('shipment_items')->insert(['shipment_id' => $envio, 'name' => 'Camiseta', 'sku' => 'X', 'qty' => 2, 'created_at' => now(), 'updated_at' => now()]);
    $guia = DB::table('bylopez_lg_guias')->insertGetId([
        'order_id' => $orden, 'shipment_id' => $envio, 'transportadora_codigo' => 'INTER_RAPIDISIMO', 'numero_guia' => $numero,
        'origen_guia' => '99envios', 'generada_por' => 'operaria', 'valor_flete' => 18000, 'flete_pagador' => 'bylopez',
        'recaudo_esperado' => 51000, 'recaudo_estado' => 'pendiente_liquidar', 'actor_admin_id' => 1, 'actor_name_snapshot' => 'Prueba',
        'idempotency_key' => AL_PREFIJO.uniqid('', true), 'huella' => str_repeat('0', 64), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('bylopez_lg_guia_estados_proveedor')->insert([
        'guia_id' => $guia, 'proveedor' => '99envios', 'transportadora_codigo' => 'INTER_RAPIDISIMO', 'numero_guia' => $numero, 'estado_proveedor' => $estado,
        'fecha_estado_proveedor' => $fechaEstado, 'recaudo_reportado' => '76904.00', 'recaudo_interno' => 51000, 'recaudo_diferencia' => '25904.00',
        'conciliacion_recaudo' => 'difiere', 'reportes' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$envio, $numero];
}

/** Envio SIN reporte de 99 Envios despachado hace $dias dias (2 unidades pendientes); $origenGuia = null para no crear guia. */
function al_envio_sin_reporte(string $carrier, string $metodo, int $dias, ?string $origenGuia = null): int
{
    $numero = AL_PREFIJO.uniqid();
    $cuando = now()->subDays($dias);
    $orden = DB::table('orders')->insertGetId(['increment_id' => $numero, 'shipping_method' => $metodo, 'customer_first_name' => 'PRUEBA', 'customer_last_name' => 'ALERTA', 'created_at' => $cuando, 'updated_at' => $cuando]);
    $envio = DB::table('shipments')->insertGetId(['order_id' => $orden, 'carrier_code' => $carrier, 'track_number' => $numero, 'total_qty' => 2, 'created_at' => $cuando, 'updated_at' => $cuando]);
    DB::table('shipment_items')->insert(['shipment_id' => $envio, 'name' => 'Camiseta', 'sku' => 'X', 'qty' => 2, 'created_at' => $cuando, 'updated_at' => $cuando]);

    if ($origenGuia !== null) {
        DB::table('bylopez_lg_guias')->insert([
            'order_id' => $orden, 'shipment_id' => $envio, 'transportadora_codigo' => $carrier, 'numero_guia' => $numero,
            'origen_guia' => $origenGuia, 'generada_por' => 'operaria', 'valor_flete' => 18000, 'flete_pagador' => 'bylopez',
            'recaudo_esperado' => 51000, 'recaudo_estado' => 'pendiente_liquidar', 'actor_admin_id' => 1, 'actor_name_snapshot' => 'Prueba',
            'idempotency_key' => AL_PREFIJO.uniqid('', true), 'huella' => str_repeat('0', 64), 'created_at' => $cuando, 'updated_at' => $cuando,
        ]);
    }

    return $envio;
}

test('LOG-12d sin reporte de 99: domicilio local desde 1 dia, guia 99 o nacional desde 3 dias, recogida nunca', function () {
    expect(AlertaProveedor::clasificarSinReporte('local', now()->toDateTimeString(), 2))->toMatchArray(['nivel' => 'en_camino', 'accion' => null])
        ->and(AlertaProveedor::clasificarSinReporte('local', now()->subDay()->toDateTimeString(), 2))->toMatchArray(['nivel' => 'demorada', 'accion' => 'local', 'dias' => 1])
        ->and(AlertaProveedor::clasificarSinReporte('99', now()->subDays(2)->toDateTimeString(), 2)['accion'])->toBeNull()
        ->and(AlertaProveedor::clasificarSinReporte('99', now()->subDays(3)->toDateTimeString(), 2)['accion'])->toBe('sin_reporte')
        ->and(AlertaProveedor::clasificarSinReporte('nacional', now()->subDays(4)->toDateTimeString(), 2)['accion'])->toBe('rastrear')
        ->and(AlertaProveedor::clasificarSinReporte('local', now()->subDays(9)->toDateTimeString(), 0))->toBeNull()
        ->and(ConsultaEntregaService::viaDeEnvio('recogida', 'domicilio_local', false))->toBeNull()
        ->and(ConsultaEntregaService::viaDeEnvio(null, 'domicilio_local', false))->toBe('local')
        ->and(ConsultaEntregaService::viaDeEnvio('plataforma', 'free_free', false))->toBe('local')
        ->and(ConsultaEntregaService::viaDeEnvio('transportadora', 'envio_nacional', true))->toBe('99');

    $local = al_envio_sin_reporte('DOMICILIARIO', 'domicilio_local', 2);
    $localHoy = al_envio_sin_reporte('DOMICILIARIO', 'domicilio_local', 0);
    $sinReporte = al_envio_sin_reporte('INTER_RAPIDISIMO', 'envio_nacional', 4, '99envios');
    $recogida = al_envio_sin_reporte('RECOGIDA_BODEGA', 'pickup_pickup', 6);

    $alertas = app(ConsultaEntregaService::class)->alertasProveedor();
    expect($alertas['local'])->toContain($local)->not->toContain($localHoy)
        ->and($alertas['demorada'])->toContain($sinReporte)->not->toContain($local)
        ->and(array_merge(...array_values($alertas)))->not->toContain($recogida)->not->toContain($localHoy);

    $admin = f03b_admin('custom', ['logistica', 'logistica.entregas']);
    $html = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['alerta99' => 'local']))->assertOk()->getContent();
    expect($html)->toContain('data-envio="'.$local.'"')->not->toContain('data-envio="'.$sinReporte.'"')
        ->and($html)->toContain('data-seguimiento="local"')
        ->and($html)->toContain('confirmar con el domiciliario');

    $html = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['alerta99' => 'demorada']))->assertOk()->getContent();
    expect($html)->toContain('data-envio="'.$sinReporte.'"')->and($html)->toContain('data-alerta99-accion="sin_reporte"');
});

test('LOG-12a clasificacion: oficina/novedad = accion, entregada con pendientes = registrar, sin movimiento 3+ dias = demorada', function () {
    $hace = fn (int $d) => now()->subDays($d)->toDateTimeString();

    expect(AlertaProveedor::clasificar('Reclame en oficina', $hace(0), 2))->toMatchArray(['nivel' => 'accion', 'accion' => 'oficina'])
        ->and(AlertaProveedor::clasificar('Reclamo en oficina informado WhatsApp - Recordatorio 24h', $hace(9), 2)['accion'])->toBe('oficina')
        ->and(AlertaProveedor::clasificar('Novedad: dirección errada', $hace(1), 2))->toMatchArray(['nivel' => 'accion', 'accion' => 'novedad'])
        ->and(AlertaProveedor::clasificar('No entregado - devolución', $hace(1), 2)['nivel'])->toBe('accion')
        ->and(AlertaProveedor::clasificar('Entregada', $hace(5), 2))->toMatchArray(['nivel' => 'entregada', 'accion' => 'registrar'])
        ->and(AlertaProveedor::clasificar('Confirmado por Cliente', $hace(1), 0))->toMatchArray(['nivel' => 'entregada', 'accion' => null])
        ->and(AlertaProveedor::clasificar('Centro acopio', $hace(4), 2))->toMatchArray(['nivel' => 'demorada', 'dias' => 4])
        ->and(AlertaProveedor::clasificar('Creado', $hace(1), 2))->toMatchArray(['nivel' => 'en_camino', 'accion' => null]);
});

test('LOG-12b la bandeja pinta el semaforo con la accion sugerida y marca la fila roja', function () {
    [$envio, $numero] = al_envio('Reclame en oficina', now()->subDay()->toDateTimeString());
    $admin = f03b_admin('custom', ['logistica', 'logistica.entregas']);

    $html = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['estado' => 'todos', 'q' => $numero]))->assertOk()->getContent();

    expect($html)->toContain('data-alerta99="accion"')
        ->and($html)->toContain('data-alerta99-accion="oficina"')
        ->and($html)->toContain('Avisar al cliente que reclame en la oficina')
        ->and($html)->toContain('lg-fila--accion')
        // El recaudo que difiere sigue avisado, ahora con la diferencia en pesos y sin alarma de color.
        ->and($html)->toContain('data-reporte-proveedor-aviso="discrepancia"')
        ->and($html)->toMatch('/Recaudo difiere \+\$\s?25\.904/');
});

test('LOG-12c el filtro de seguimiento deja solo los envios de cada alerta y cuenta cuantos hay', function () {
    [$oficina] = al_envio('Reclame en oficina', now()->toDateTimeString());
    [$quieto] = al_envio('Centro acopio', now()->subDays(5)->toDateTimeString());
    [$entregada] = al_envio('Entregada', now()->subDay()->toDateTimeString());
    [$camino] = al_envio('Creado', now()->toDateTimeString());

    $alertas = app(ConsultaEntregaService::class)->alertasProveedor();
    expect($alertas['accion'])->toContain($oficina)->not->toContain($quieto)
        ->and($alertas['demorada'])->toContain($quieto)->not->toContain($camino)
        ->and($alertas['registrar'])->toContain($entregada)
        ->and(array_merge(...array_values($alertas)))->not->toContain($camino);

    $admin = f03b_admin('custom', ['logistica', 'logistica.entregas']);
    $fila = fn (int $id) => 'data-envio="'.$id.'"';
    $ver = fn (string $alerta) => $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['alerta99' => $alerta]))->assertOk()->getContent();

    $html = $ver('accion');
    expect($html)->toContain($fila($oficina))->and($html)->not->toContain($fila($quieto))->and($html)->not->toContain($fila($camino))
        ->and($html)->toContain('data-filtro="alerta99"');

    expect($ver('demorada'))->toContain($fila($quieto))->not->toContain($fila($oficina))
        ->and($ver('registrar'))->toContain($fila($entregada))->not->toContain($fila($camino));
});
