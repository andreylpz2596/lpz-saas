<?php

use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Guia;
use ByLopez\Logistica\Models\GuiaCorreccion;
use ByLopez\Logistica\Services\Despachos\ConsultaDespachoService;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Guias\AgregarGuiaService;
use ByLopez\Logistica\Services\Guias\ConsultaGuiaService;
use ByLopez\Logistica\Services\Guias\CorregirGuiaService;
use ByLopez\VentasAsesor\Enums\CanalVenta;
use ByLopez\VentasAsesor\Enums\EstadoAtribucion;
use ByLopez\VentasAsesor\Enums\MecanismoCreacion;
use ByLopez\VentasAsesor\Enums\OrigenPropiedadComercial;
use ByLopez\VentasAsesor\Enums\TipoPropiedadComercial;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';

uses(TestCase::class);

/*
| E3/E4/E5 (2026-12-08) GUIA POSTERIOR. Regla de Camilo: cuando la guia la genera la transportadora (no 99 Envios), el
| paquete sale igual con la guia PENDIENTE y el flete obligatorio; cualquier administrador o asesora agrega despues el numero
| que remite la transportadora. Agregarlo no mueve inventario, cantidades, recaudo ni Cartera. Datos sinteticos (transaccion
| de la prueba, base exclusiva de la rama); las cifras de la bandeja se comparan como DIFERENCIA.
*/

beforeEach(fn () => Storage::fake('private'));

/** Despacho con la guia pendiente (flete 9.500 por defecto). */
function gp_despachar(array $e, array $extra = [], $actor = null): Guia
{
    return app(DespachoService::class)->despachar($actor ?? log2_bodega(), log2_s($e, $extra + [
        'guiaPendiente' => true, 'numeroGuia' => '', 'origenGuia' => '', 'valorFlete' => '9500',
    ]))->guia;
}

/** Todo lo que «Agregar guia» NO debe tocar. */
function gp_intocable(int $orderId, int $productId): array
{
    return [
        'shipments' => DB::table('shipments')->where('order_id', $orderId)->count(),
        'qty_shipped' => (int) DB::table('order_items')->where('order_id', $orderId)->sum('qty_shipped'),
        'inventario' => (int) DB::table('product_inventories')->where('product_id', $productId)->sum('qty'),
        'estado' => DB::table('orders')->where('id', $orderId)->value('status'),
        'recaudo' => (float) DB::table('bylopez_lg_guias')->where('order_id', $orderId)->sum('recaudo_esperado'),
        'pagos' => DB::table('bylopez_va_pagos')->count(),
        'movimientos_cuenta' => DB::table('bylopez_lg_cuenta_movimientos')->count(),
    ];
}

function gp_atribuir(int $orderId, $asesor): void
{
    DB::table('bylopez_va_order_attributions')->insert([
        'order_id' => $orderId, 'advisor_id' => $asesor->id, 'advisor_name_snapshot' => $asesor->name,
        'commercial_owner_type' => TipoPropiedadComercial::ASESOR->value, 'commercial_owner_source' => OrigenPropiedadComercial::AUTO_ASESOR->value,
        'sales_channel' => CanalVenta::WHATSAPP->value, 'creation_source' => MecanismoCreacion::VENTAS_ASESOR->value,
        'attribution_status' => EstadoAtribucion::COMPLETA->value, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

test('GP-1 despachar con la guia pendiente: el paquete sale (Shipment, inventario, flete y recaudo) y la guia queda sin numero', function () {
    $e = log2_pedido(3);
    $inventario = (int) DB::table('product_inventories')->where('product_id', $e['item']->product_id)->sum('qty');

    $guia = gp_despachar($e, ['recaudoEsperado' => '100000', 'tracking' => 'llamar al mensajero']);
    $envio = DB::table('shipments')->find($guia->shipment_id);

    expect($guia->estado_guia)->toBe('pendiente')
        ->and($guia->esPendiente())->toBeTrue()
        ->and($guia->numero_guia)->toBeNull()
        // Pendiente siempre es una guia que genera la transportadora (nunca 99 Envios ni guia interna).
        ->and($guia->origen_guia->value)->toBe('directa_transportadora')
        ->and((float) $guia->valor_flete)->toBe(9500.0)
        ->and((float) $guia->recaudo_esperado)->toBe(100000.0)
        ->and($guia->recaudo_estado->value)->toBe('pendiente_liquidar')
        // Salio de bodega: Shipment real, unidades enviadas e inventario descontado.
        ->and($envio)->not->toBeNull()
        ->and((string) $envio->track_number)->toBe('')
        ->and((int) DB::table('order_items')->where('order_id', $e['pedido']->id)->sum('qty_shipped'))->toBe(3)
        ->and((int) DB::table('product_inventories')->where('product_id', $e['item']->product_id)->sum('qty'))->toBe($inventario - 3);
});

test('GP-2 el flete se escribe DESPUES: sale sin flete (aun si lo paga ByLopez) y al agregar la guia es obligatorio para cualquiera, asesora incluida', function () {
    $asesora = log2_asesor();
    $e = log2_pedido(1);
    gp_atribuir((int) $e['pedido']->id, $asesora);
    $guia = gp_despachar($e, ['valorFlete' => null]);

    expect($guia->esPendiente())->toBeTrue()
        ->and($guia->valor_flete)->toBeNull()
        ->and(DB::table('shipments')->where('order_id', $e['pedido']->id)->count())->toBe(1);

    // El flete que paga ByLopez tambien puede llegar con la guia (sin guia pendiente sigue siendo obligatorio al despachar).
    $bylopez = gp_despachar(log2_pedido(1), ['valorFlete' => null, 'fletePagador' => 'bylopez', 'motivoPagador' => 'Lo asume ByLopez']);
    expect($bylopez->valor_flete)->toBeNull()
        ->and(log2_error(fn () => app(DespachoService::class)->despachar(log2_bodega(), log2_s(log2_pedido(1), ['fletePagador' => 'bylopez', 'motivoPagador' => 'Lo asume ByLopez', 'valorFlete' => null]))))->toBe(Invalida::FLETE_REQUERIDO);

    // Agregar sin flete: obligatorio, no escribe nada.
    $ruta = route('admin.ventas_asesor.pedidos.guia.agregar', ['pedido' => $e['pedido']->id, 'guia' => $guia->id]);
    $this->actingAs($asesora, 'admin')->postJson($ruta, ['numero_guia' => 'SF-1'])
        ->assertStatus(422)->assertJson(['codigo' => Invalida::FLETE_REQUERIDO_GUIA_PENDIENTE]);
    expect($guia->fresh()->esPendiente())->toBeTrue();

    // La asesora (sin permiso de corregir guias) escribe el primer flete: sin motivo; queda en el historial y en la cuenta.
    $this->actingAs($asesora, 'admin')->postJson($ruta, ['numero_guia' => 'SF-1', 'valor_flete' => '11500'])
        ->assertOk()->assertJson(['ok' => true, 'numero_guia' => 'SF-1']);
    $hist = GuiaCorreccion::query()->where('guia_id', $guia->id)->sole();

    expect((float) $guia->fresh()->valor_flete)->toBe(11500.0)
        ->and($hist->flete_anterior)->toBeNull()
        ->and((float) $hist->flete_nuevo)->toBe(11500.0)
        ->and($hist->motivo)->toBe(trans('logistica::app.guias.agregar.motivo-historial'));
});

test('GP-3 una transportadora con guia interna (GI) no admite guia pendiente; el origen y el numero del cliente se ignoran', function () {
    DB::table('bylopez_lg_transportadoras')->where('codigo', 'PICAP')->update(['activo' => 1, 'genera_guia_interna' => 1]);
    $e = log2_pedido(2);

    expect(log2_error(fn () => gp_despachar($e, ['transportadora' => 'PICAP'])))->toBe(Invalida::GUIA_PENDIENTE_NO_APLICA);

    // Aunque el formulario mande un numero y origen 99 Envios, la pendiente se guarda sin numero y como guia de la transportadora.
    $guia = gp_despachar($e, ['numeroGuia' => 'IGNORADA-1', 'origenGuia' => '99envios']);

    expect($guia->numero_guia)->toBeNull()->and($guia->origen_guia->value)->toBe('directa_transportadora');
});

test('GP-4 idempotencia: la misma clave devuelve el mismo despacho; la base impide una pendiente con numero o de 99 Envios', function () {
    $e = log2_pedido(2);
    $clave = 'gp4-'.Str::uuid();

    $a = gp_despachar($e, ['idempotencyKey' => $clave]);
    $b = gp_despachar($e, ['idempotencyKey' => $clave]);

    expect($b->id)->toBe($a->id)->and(DB::table('shipments')->where('order_id', $e['pedido']->id)->count())->toBe(1);

    // CHECK de la base (no solo la aplicacion): pendiente ⇔ sin numero, y solo de origen «directa_transportadora».
    expect(fn () => DB::table('bylopez_lg_guias')->where('id', $a->id)->update(['numero_guia' => 'X-1']))->toThrow(\Illuminate\Database\QueryException::class)
        ->and(fn () => DB::table('bylopez_lg_guias')->where('id', $a->id)->update(['origen_guia' => '99envios']))->toThrow(\Illuminate\Database\QueryException::class);
});

test('GP-5 agregar la guia: solo escribe el numero (guia, Shipment e historial); reintento igual = lo mismo; otro numero o duplicado se rechazan', function () {
    $e = log2_pedido(2);
    $bodega = log2_bodega();
    $guia = gp_despachar($e, ['recaudoEsperado' => '100000'], $bodega);
    $antes = gp_intocable((int) $e['pedido']->id, (int) $e['item']->product_id);

    $r = app(AgregarGuiaService::class)->agregar($bodega, $guia->id, ' 2400123456 ', log2_pdf());
    $g = $guia->fresh();
    $hist = GuiaCorreccion::query()->where('guia_id', $guia->id)->sole();

    expect($r['ya_existia'])->toBeFalse()
        ->and($g->numero_guia)->toBe('2400123456')
        ->and($g->estado_guia)->toBe('registrada')
        ->and($g->guia_registrada_por_admin_id)->toBe((int) $bodega->id)
        ->and($g->guia_registrada_en)->not->toBeNull()
        ->and($g->archivoVigente->version)->toBe(1)
        ->and(DB::table('shipments')->where('id', $g->shipment_id)->value('track_number'))->toBe('2400123456')
        ->and($hist->tipo)->toBe('incorporacion')
        ->and($hist->numero_anterior)->toBeNull()
        ->and($hist->numero_nuevo)->toBe('2400123456')
        ->and($hist->flete_nuevo)->toBeNull()
        // No toca despacho, cantidades, inventario, recaudo, Cartera ni cuenta corriente.
        ->and(gp_intocable((int) $e['pedido']->id, (int) $e['item']->product_id))->toBe($antes)
        ->and((float) $g->valor_flete)->toBe(9500.0);

    // Reintento (doble clic): el mismo numero devuelve lo mismo y no escribe otra fila de historial.
    expect(app(AgregarGuiaService::class)->agregar($bodega, $guia->id, '2400123456')['ya_existia'])->toBeTrue()
        ->and(GuiaCorreccion::query()->where('guia_id', $guia->id)->count())->toBe(1)
        // Otro numero sobre una guia ya agregada: para eso esta «Corregir guia».
        ->and(log2_error(fn () => app(AgregarGuiaService::class)->agregar($bodega, $guia->id, '999')))->toBe(Invalida::GUIA_YA_REGISTRADA);

    // Duplicado con otra guia de la misma transportadora, numero GI reservado y numero vacio.
    $otra = gp_despachar(log2_pedido(1), [], $bodega);

    expect(log2_error(fn () => app(AgregarGuiaService::class)->agregar($bodega, $otra->id, '2400123456')))->toBe(Invalida::GUIA_DUPLICADA)
        ->and(log2_error(fn () => app(AgregarGuiaService::class)->agregar($bodega, $otra->id, 'GI-000123')))->toBe(Invalida::GUIA_RESERVADA)
        ->and(log2_error(fn () => app(AgregarGuiaService::class)->agregar($bodega, $otra->id, '  ')))->toBe(Invalida::GUIA_REQUERIDA)
        ->and($otra->fresh()->esPendiente())->toBeTrue();
});

test('GP-6 la asesora agrega la guia en SUS pedidos (servicio y ruta); en uno ajeno o con otro pedido en la ruta, no', function () {
    $asesora = log2_asesor();
    $otra = log2_asesor();
    $propio = log2_pedido(1);
    $ajeno = log2_pedido(1);
    gp_atribuir((int) $propio['pedido']->id, $asesora);
    gp_atribuir((int) $ajeno['pedido']->id, $otra);
    $gPropia = gp_despachar($propio);
    $gAjena = gp_despachar($ajeno);

    $ruta = fn ($pedido, $guia) => route('admin.ventas_asesor.pedidos.guia.agregar', ['pedido' => $pedido, 'guia' => $guia]);

    $this->actingAs($asesora, 'admin')->postJson($ruta($propio['pedido']->id, $gPropia->id), ['numero_guia' => 'AS-777'])
        ->assertOk()->assertJson(['ok' => true, 'numero_guia' => 'AS-777', 'ya_existia' => false]);

    // Ajeno: 403 sin escribir nada. Pedido de la ruta distinto al de la guia: 404.
    $this->actingAs($asesora, 'admin')->postJson($ruta($ajeno['pedido']->id, $gAjena->id), ['numero_guia' => 'AS-888'])
        ->assertStatus(403)->assertJson(['codigo' => Invalida::SIN_PERMISO]);
    $this->actingAs($asesora, 'admin')->postJson($ruta($propio['pedido']->id, $gAjena->id), ['numero_guia' => 'AS-889'])
        ->assertStatus(404);

    expect($gPropia->fresh()->numero_guia)->toBe('AS-777')
        ->and($gPropia->fresh()->guia_registrada_por_admin_id)->toBe((int) $asesora->id)
        ->and($gAjena->fresh()->esPendiente())->toBeTrue();
});

test('GP-7 flete distinto al agregar: solo con permiso de corregir guias y motivo; queda en el historial; la asesora no lo cambia', function () {
    $bodega = log2_bodega();
    $asesora = log2_asesor();
    $e = log2_pedido(1);
    gp_atribuir((int) $e['pedido']->id, $asesora);
    $guia = gp_despachar($e, [], $bodega);

    expect(log2_error(fn () => app(AgregarGuiaService::class)->agregar($asesora, $guia->id, 'FL-1', null, '12000', 'llego con otro valor')))->toBe(Invalida::SIN_PERMISO)
        ->and(log2_error(fn () => app(AgregarGuiaService::class)->agregar($bodega, $guia->id, 'FL-1', null, '12000', '  ')))->toBe(Invalida::MOTIVO_REQUERIDO)
        ->and($guia->fresh()->esPendiente())->toBeTrue();

    // El MISMO valor que ya tenia no es un cambio: la asesora puede agregar mandandolo.
    $mismo = gp_despachar(log2_pedido(1), [], $bodega);
    expect(app(AgregarGuiaService::class)->agregar($bodega, $mismo->id, 'FL-0', null, '9500')['flete_ajustado'])->toBeFalse();

    $r = app(AgregarGuiaService::class)->agregar($bodega, $guia->id, 'FL-1', null, '12000', 'La guia llego con otro valor');
    $hist = GuiaCorreccion::query()->where('guia_id', $guia->id)->sole();

    expect($r['flete_ajustado'])->toBeTrue()
        ->and((float) $guia->fresh()->valor_flete)->toBe(12000.0)
        ->and((float) $hist->flete_anterior)->toBe(9500.0)
        ->and((float) $hist->flete_nuevo)->toBe(12000.0)
        ->and($hist->motivo)->toBe('La guia llego con otro valor');
});

test('GP-8 corregir una guia pendiente pide agregarla primero; despues se corrige con el flujo de siempre', function () {
    $bodega = log2_bodega();
    $guia = gp_despachar(log2_pedido(1), [], $bodega);

    expect(log2_error(fn () => app(CorregirGuiaService::class)->corregir($bodega, $guia->id, 'C-1', null, 'motivo')))->toBe(Invalida::GUIA_AUN_PENDIENTE);

    app(AgregarGuiaService::class)->agregar($bodega, $guia->id, 'C-1');
    $c = app(CorregirGuiaService::class)->corregir($bodega, $guia->id, 'C-2', null, 'Se digito mal');

    expect($c->tipo)->toBe('correccion')->and($c->numero_anterior)->toBe('C-1')->and($guia->fresh()->numero_guia)->toBe('C-2')
        // El modelo sigue inmutable fuera de las ventanas auditadas.
        ->and(log2_error(fn () => $guia->fresh()->forceFill(['numero_guia' => 'C-3'])->save()))->toBe(Invalida::REGISTRO_INMUTABLE);
});

test('GP-9 aviso de guias pendientes: normal hoy, seguimiento desde el dia siguiente, prioritaria pasadas 48 h; filtro y nivel por guia', function () {
    $antes = app(ConsultaDespachoService::class)->guiasPendientes();
    $hoy = gp_despachar(log2_pedido(1));
    $ayer = gp_despachar(log2_pedido(1));
    $viejo = gp_despachar(log2_pedido(1));
    $agregada = gp_despachar(log2_pedido(1));
    app(AgregarGuiaService::class)->agregar(log2_bodega(), $agregada->id, 'YA-1');

    // La guia es inmutable por el modelo: la prueba ajusta la hora de salida directamente en la tabla.
    DB::table('bylopez_lg_guias')->where('id', $ayer->id)->update(['created_at' => now()->subDay()->startOfDay()->addHours(20)]);
    DB::table('bylopez_lg_guias')->where('id', $viejo->id)->update(['created_at' => now()->subHours(49)]);

    $despues = app(ConsultaDespachoService::class)->guiasPendientes();
    $niveles = collect(app(ConsultaGuiaService::class)->deOrdenes([$hoy->order_id, $ayer->order_id, $viejo->order_id, $agregada->order_id]))
        ->flatten(1)->mapWithKeys(fn ($g) => [$g['id'] => $g['pendiente_nivel']]);

    expect($despues['guias_pendientes'] - $antes['guias_pendientes'])->toBe(3)
        ->and($despues['guias_seguimiento'] - $antes['guias_seguimiento'])->toBe(1)
        ->and($despues['guias_prioritarias'] - $antes['guias_prioritarias'])->toBe(1)
        ->and($niveles[$hoy->id])->toBe('normal')
        ->and($niveles[$viejo->id])->toBe('prioritaria')
        ->and($niveles[$agregada->id])->toBeNull();

    // Filtro «Con guia pendiente» de Despachos: esta la pendiente, no la que ya tiene guia.
    $r = $this->actingAs(log2_bodega(), 'admin')->get(route('admin.logistica.despachos.index', ['estado' => 'guia_pendiente', 'q' => DB::table('orders')->where('id', $hoy->order_id)->value('increment_id')]))->assertOk();
    $ids = $r->viewData('pedidos')->getCollection()->pluck('id')->map(fn ($i) => (int) $i)->all();

    expect($ids)->toContain((int) $hoy->order_id)
        ->and($r->getContent())->toContain('data-kpi="guias-pendientes"');
});

test('GP-10 endpoint de despacho con guia_pendiente=1: responde pendiente con el mensaje de lo que sigue', function () {
    $e = log2_pedido(1);
    $bodega = log2_bodega();

    $r = $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.despachos.despachar', $e['pedido']->id), [
        'idempotency_key' => 'gp10-'.Str::uuid(), 'transportadora' => 'INTER_RAPIDISIMO', 'guia_pendiente' => '1',
        'numero_guia' => '', 'origen_guia' => 'manual', 'flete_pagador' => 'cliente_al_recibir', 'valor_flete' => '8000',
    ])->assertOk()->assertJson(['ok' => true, 'guia_pendiente' => true]);

    expect($r->json('mensaje'))->toContain('Agregar guía');

    $this->actingAs($bodega, 'admin')->postJson(route('admin.logistica.guias.agregar', $r->json('guia_id')), ['numero_guia' => 'EP-10'])
        ->assertOk()->assertJson(['ok' => true, 'numero_guia' => 'EP-10']);
});

test('GP-11 Mis ventas y el detalle: la asesora ve el aviso «Guia pendiente» con «Agregar guia» (su puerta); el contexto del drawer lo marca', function () {
    $asesora = log2_asesor();
    $e = log2_pedido(1);
    gp_atribuir((int) $e['pedido']->id, $asesora);
    $guia = gp_despachar($e, ['valorFlete' => null]);
    $url = route('admin.ventas_asesor.pedidos.guia.agregar', ['pedido' => $e['pedido']->id, 'guia' => $guia->id]);

    $lista = $this->actingAs($asesora, 'admin')->get(route('admin.ventas_asesor.pedidos.index'))->assertOk();
    $detalle = $this->actingAs($asesora, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $e['pedido']->id]))->assertOk();

    foreach ([$lista, $detalle] as $r) {
        $html = $r->getContent();
        expect($html)->toContain('data-guia-pendiente="'.$guia->id.'"')
            ->toContain('data-url="'.$url.'"')
            ->toContain('v-logistica-agregar-guia')
            // El codigo de la ventana tambien llega (un pushOnce con id repetido lo descartaba en silencio).
            ->toContain('id="v-logistica-agregar-guia-template"')
            // Salio sin flete: la ventana se lo pide (sin cifras en el boton); no puede cambiar uno ya fijado.
            ->toContain('data-sin-flete="1"')
            ->toContain(trans('logistica::app.guias.pendiente.aviso-flete'))
            ->not->toContain('data-puede-flete="1"');
        // Una sola ventana por pantalla aunque varias vistas incluyan el parcial.
        expect(substr_count($html, '<v-logistica-agregar-guia'))->toBe(1);
    }

    // Drawer «Ver envio» (bodega): la guia viaja marcada como pendiente con su nivel.
    $ctx = $this->actingAs(log2_bodega(), 'admin')->getJson(route('admin.logistica.despachos.contexto', $e['pedido']->id))->assertOk()->json('contexto');
    $g = collect($ctx['guias'])->firstWhere('id', $guia->id);

    expect($g['pendiente'])->toBeTrue()->and($g['pendiente_nivel'])->toBe('normal')->and($g['numero_guia'])->toBeNull()
        ->and($g['falta_flete'])->toBeTrue();
});
