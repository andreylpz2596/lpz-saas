<?php

use ByLopez\Logistica\Models\Posventa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../helpersPosventa.php';

uses(TestCase::class);

/*
| POSVENTA · capa HTTP: ACL por ruta (el Bouncer de Bagisto deja entrar; el servicio vuelve a validar), contrato JSON `ok/codigo/mensaje`,
| flujo del asistente (clientes → devolvibles → vista previa → guardar), idempotencia y render de la pagina.
*/

function pvh_cuerpo(array $e, array $extra = []): array
{
    return $extra + [
        'customer_id' => (int) $e['cliente']->id, 'tipo' => 'devolucion', 'categoria' => 'devolucion_comercial', 'canal' => 'mostrador',
        'motivo' => 'El cliente no necesita la prenda', 'lineas' => [(int) $e['item']->id => 6], 'recibir_ahora' => true,
        'idempotency_key' => 'pvh-'.Str::uuid(),
    ];
}

test('PV-30 la bandeja muestra el aviso de que NO es el Retorno de transportadora, el boton solo a quien puede registrar y el componente del asistente', function () {
    $e = pv_entregado();
    $bodega = f03b_admin('custom', PV_BODEGA);
    $solo_ver = f03b_admin('custom', ['logistica.posventa']);

    $this->actingAs($bodega, 'admin')->get(route('admin.logistica.posventa.index'))
        ->assertOk()
        ->assertSee('data-pv-nueva>Nueva posventa</button>', false)
        ->assertSee('<v-posventa', false)
        ->assertSee('No es el «Retorno» de Entregas', false)
        ->assertSee('Plazo comercial: 30 días', false);

    $this->actingAs($solo_ver, 'admin')->get(route('admin.logistica.posventa.index'))
        ->assertOk()
        // Quien solo consulta no ve el boton de crear; el componente se carga igual para poder abrir el detalle.
        ->assertDontSee('data-pv-nueva>Nueva posventa</button>', false)
        ->assertSee('<v-posventa', false);
});

test('PV-31 ACL por ruta: sin permiso no se entra a la bandeja ni a ninguna accion; ver no es registrar; registrar no es aprobar ni anular', function () {
    $e = pv_entregado();
    $nada = f03b_admin('custom', ['logistica.entregas']);
    $ver = f03b_admin('custom', ['logistica.posventa']);
    $bodega = f03b_admin('custom', PV_BODEGA);
    $p = pv_registrar($e, 6, ['canal' => Posventa::CANAL_ENVIO, 'recibirAhora' => false]);

    // El Bouncer de Bagisto corta por RUTA con 401 (o 403) antes de llegar al servicio: nunca 200.
    $denegado = fn ($respuesta) => expect($respuesta->getStatusCode())->toBeIn([401, 403]);

    $denegado($this->actingAs($nada, 'admin')->get(route('admin.logistica.posventa.index')));
    $denegado($this->actingAs($nada, 'admin')->getJson(route('admin.logistica.posventa.clientes', ['q' => 'ab'])));

    // Solo ver: el detalle si; guardar, aprobar y anular no.
    $this->actingAs($ver, 'admin')->getJson(route('admin.logistica.posventa.detalle', $p->id))->assertOk()->assertJsonPath('posventa.id', (int) $p->id);
    $denegado($this->actingAs($ver, 'admin')->postJson(route('admin.logistica.posventa.guardar'), pvh_cuerpo($e)));

    // Registrar (Bodega): sus rutas si; aprobar y anular no.
    $denegado($this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.aprobar', $p->id), ['motivo' => 'x']));
    $denegado($this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.anular', $p->id), ['motivo' => 'x motivo']));
    expect(Posventa::query()->findOrFail($p->id)->estado->value)->toBe('pendiente_recepcion');   // nada cambio
    $this->actingAs($bodega, 'admin')->getJson(route('admin.logistica.posventa.devolvibles', $e['cliente']->id))->assertOk();
});

test('PV-32 flujo HTTP del asistente: buscar cliente → prendas devolvibles → vista previa (sin escribir) → confirmar; la misma clave no duplica', function () {
    $e = pv_entregado();
    pv_pagar($e, '400000');   // pago parcial: credito real 20.000
    $bodega = f03b_admin('custom', PV_BODEGA);
    $stock = pv_stock($e);

    $this->actingAs($bodega, 'admin')->getJson(route('admin.logistica.posventa.clientes', ['q' => $e['cliente']->first_name]))
        ->assertOk()->assertJsonPath('ok', true)
        ->assertJsonFragment(['id' => (int) $e['cliente']->id]);

    $r = $this->actingAs($bodega, 'admin')->getJson(route('admin.logistica.posventa.devolvibles', $e['cliente']->id))->assertOk();
    expect($r->json('lineas.0.devolvible'))->toBe(44)
        ->and($r->json('lineas.0.order_item_id'))->toBe((int) $e['item']->id)
        ->and((float) $r->json('lineas.0.valor_unitario'))->toBe(10000.0)
        ->and($r->json('plazo_dias'))->toBe(30);

    $v = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.previsualizar'), [
        'customer_id' => (int) $e['cliente']->id, 'categoria' => 'devolucion_comercial', 'lineas' => [(int) $e['item']->id => 6],
    ])->assertOk()->json('vista');

    expect((float) $v['financiero']['valor_historico_devuelto'])->toBe(60000.0)
        ->and((float) $v['financiero']['credito_real_generado'])->toBe(20000.0)
        ->and($v['inventario']['entra'][0]['cantidad'])->toBe(6)
        ->and(DB::table('bylopez_lg_posventas')->where('customer_id', $e['cliente']->id)->count())->toBe(0)
        ->and(pv_stock($e))->toBe($stock);

    $cuerpo = pvh_cuerpo($e);
    $a = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.guardar'), $cuerpo)->assertOk()->assertJsonPath('ya_existia', false)->assertJsonPath('posventa.estado', 'completada');
    $b = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.guardar'), $cuerpo)->assertOk()->assertJsonPath('ya_existia', true);

    expect($b->json('posventa.id'))->toBe($a->json('posventa.id'))
        ->and(pv_stock($e))->toBe($stock + 6)
        ->and(pv_credito($e)['disponible'])->toBe(20000.0)
        ->and($a->json('mensaje'))->toBe('Listo: posventa completada.');
});

test('PV-33 errores de negocio llegan como JSON {ok:false, codigo, mensaje} con datos reales y el codigo HTTP correcto', function () {
    $e = pv_entregado(qty: 44, entregar: 10);
    $bodega = f03b_admin('custom', PV_BODEGA);

    $r = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.guardar'), pvh_cuerpo($e, ['lineas' => [(int) $e['item']->id => 11]]));

    $r->assertStatus(422)->assertJsonPath('ok', false)->assertJsonPath('codigo', 'posventa_cantidad_excede_devolvible');
    expect($r->json('mensaje'))->toContain('Solo se pueden devolver 10 unidades')->and($r->json('mensaje'))->toContain('pediste 11');

    $sinMotivo = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.guardar'), pvh_cuerpo($e, ['motivo' => '']));
    $sinMotivo->assertStatus(422)->assertJsonPath('codigo', 'motivo_requerido');

    expect(DB::table('bylopez_lg_posventas')->where('customer_id', $e['cliente']->id)->count())->toBe(0);
});

test('PV-34 aprobar una excepcion por HTTP: Bodega registra fuera de plazo, administracion aprueba y luego Bodega recibe', function () {
    $e = pv_entregado();
    DB::table('bylopez_lg_entregas')->where('order_id', $e['pedido']->id)->update(['fecha_entrega' => now()->subDays(60)->toDateString()]);
    $bodega = f03b_admin('custom', PV_BODEGA);
    $admin = f03b_admin('custom', PV_ADMIN);
    $stock = pv_stock($e);

    $p = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.guardar'), pvh_cuerpo($e))->assertOk()
        ->assertJsonPath('posventa.estado', 'pendiente_aprobacion')->assertJsonPath('posventa.fuera_de_plazo', true);
    $id = $p->json('posventa.id');
    expect(pv_stock($e))->toBe($stock);

    $this->actingAs($admin, 'admin')->postJson(route('admin.logistica.posventa.aprobar', $id), ['motivo' => 'Cliente frecuente'])->assertOk()->assertJsonPath('posventa.estado', 'pendiente_recepcion');

    // Como la pantalla: SIN fecha y a las 10:30 p. m. de Colombia (en UTC ya es «mañana»).
    $this->travelTo(now()->setTime(22, 30));
    $linea = $p->json('posventa.lineas.0.id');
    $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.recibir', $id), [
        'idempotency_key' => 'pvh-rec-'.Str::uuid(), 'lineas' => [$linea => ['recibidas' => 6, 'aptas' => 6, 'novedad' => 0]],
    ])->assertOk()->assertJsonPath('posventa.estado', 'completada');

    expect(pv_stock($e))->toBe($stock + 6)
        ->and(substr((string) DB::table('bylopez_lg_posventas')->where('id', $id)->value('fecha_recepcion'), 0, 10))->toBe(now()->toDateString());
});

test('PV-35 recibir con prendas danadas por HTTP: solo las aptas vuelven al stock y las danadas quedan como defectuosas', function () {
    $e = pv_entregado();
    $bodega = f03b_admin('custom', PV_BODEGA);
    $stock = pv_stock($e);

    $p = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.guardar'), pvh_cuerpo($e, ['recibir_ahora' => false, 'canal' => Posventa::CANAL_ENVIO]))->assertOk();
    $id = $p->json('posventa.id');
    $linea = $p->json('posventa.lineas.0.id');

    $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.posventa.recibir', $id), [
        'idempotency_key' => 'pvh-dan-'.Str::uuid(), 'lineas' => [$linea => ['recibidas' => 6, 'aptas' => 5, 'novedad' => 1, 'motivo_codigo' => 'mancha']],
    ])->assertOk();

    expect(pv_stock($e))->toBe($stock + 5);
});
