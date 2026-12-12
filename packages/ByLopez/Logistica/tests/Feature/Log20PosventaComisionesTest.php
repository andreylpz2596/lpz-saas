<?php

use ByLopez\Logistica\DataObjects\SolicitudPosventa;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Services\Posventa\RegistrarPosventaService;
use ByLopez\VentasAsesor\Models\ComisionAjuste;
use ByLopez\VentasAsesor\Models\ComisionIncidencia;
use ByLopez\VentasAsesor\Services\Comisiones\EvaluarComisionesService;
use ByLopez\VentasAsesor\Services\Comisiones\LiquidacionesComisionService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../../../VentasAsesor/tests/helpersCom4.php';

uses(TestCase::class);

/*
| POSVENTA PV-1 · COMISIONES (D5 y D6) con una venta REAL de asesor: configurable, entrega en bodega VALIDADA por administracion y pago.
|
| Escenario (umbral 10, base 4.000 × 10 % = 400 por unidad comisionable): P0 = 6 u. · P1 = 2 u. · P2 = 6 u. → acumulado 14 → comisionan 4
| → 1.600 en P2 (pagado y entregado). El cliente de P2 devuelve 2 u. DESPUES de recibirlas: P2 queda en 4 netas → acumulado 12 → comisionan 2 → 800.
| El pedido original queda intacto; D5 recalcula antes de liquidar y D6 ajusta solo el exceso despues de pagar.
*/

/** @return array{e: array, p2: mixed} P2 habilitada con 4 unidades y 1.600, entrega VALIDADA. */
function pvc_escenario(): array
{
    $e = com4_escenario('10', 10);
    com4_vender($e, 6);
    com4_vender($e, 2);
    $p2 = com4_vender($e, 6);
    com4_pagar($p2);
    com4_entregar($p2);   // entregar en bodega + validacion del administrador
    app(EvaluarComisionesService::class)->evaluarPedido((int) $p2->id);

    return ['e' => $e, 'p2' => $p2];
}

function pvc_devolver($p2, int $unidades): Posventa
{
    $item = DB::table('order_items')->where('order_id', $p2->id)->whereNull('parent_id')->orderBy('id')->first();

    return app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $p2->customer_id, tipo: Posventa::TIPO_DEVOLUCION, categoria: 'devolucion_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [(int) $item->id => $unidades], motivo: 'El cliente no necesita la prenda', idempotencyKey: 'pvc-'.Str::uuid(), recibirAhora: true,
    ))->posventa;
}

if (! defined('PV_BODEGA')) {
    define('PV_BODEGA', ['logistica', 'logistica.posventa', 'logistica.posventa.ver', 'logistica.posventa.registrar']);
}

test('PV-18 D5: devolucion posterior a una entrega VALIDADA, antes de liquidar → la linea se recalcula sola (4→2 unidades, 1.600→800) con su traza', function () {
    ['p2' => $p2] = pvc_escenario();
    $antes = com4_linea($p2);

    expect($antes->estado)->toBe('habilitada')->and((int) $antes->unidades_comisionables)->toBe(4)->and((float) $antes->monto)->toBe(1600.0);

    $p = pvc_devolver($p2, 2);

    expect($p->estado->value)->toBe('completada')
        // La posventa pidio la reevaluacion durable (D10/Doc. 23 §10.2): queda en la bandeja del pedido.
        ->and(DB::table('bylopez_va_comision_reevaluaciones')->where('order_id', $p2->id)->where('origen', 'posventa')->exists())->toBeTrue();

    app(EvaluarComisionesService::class)->evaluarPedido((int) $p2->id);
    $despues = com4_linea($p2)->fresh();
    $evento = DB::table('bylopez_va_comision_eventos')->where('linea_id', $despues->id)->where('tipo', 'recalculada')->orderByDesc('id')->first();
    $detalle = json_decode((string) $evento->detalle, true);

    expect((int) $despues->unidades_comisionables)->toBe(2)
        ->and((float) $despues->monto)->toBe(800.0)
        ->and($detalle['antes'])->toMatchArray(['unidades' => 4])
        ->and($detalle['traza'])->toMatchArray(['umbral' => 10, 'unidades_pedido' => 4])
        // El pedido original no se tocó: sigue con sus 6 unidades vendidas y su total.
        ->and((int) DB::table('order_items')->where('order_id', $p2->id)->whereNull('parent_id')->value('qty_ordered'))->toBe(6)
        ->and(ComisionIncidencia::query()->where('order_id', $p2->id)->count())->toBe(0);
});

test('PV-19 D6: comision ya PAGADA y luego devolucion → historico intacto + ajuste de −800 (solo el exceso); reevaluar no duplica', function () {
    ['e' => $e, 'p2' => $p2] = pvc_escenario();
    $admin = f03b_admin('all');
    $servicio = app(LiquidacionesComisionService::class);

    $liq = $servicio->crearBorrador($admin, (int) $e['asesor']->id, now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString(), [], 'PV-19', 'pvc-liq-'.Str::uuid());
    $servicio->aprobar($admin, (int) $liq->id);
    $servicio->registrarAbono($admin, (int) $liq->id, ['monto' => '1600', 'fecha_pago' => now()->toDateString(), 'medio' => 'transferencia', 'referencia' => 'PV-19'], null, 'pvc-abono-'.Str::uuid());
    $montoHistorico = (string) com4_linea($p2)->fresh()->monto;

    pvc_devolver($p2, 2);
    app(EvaluarComisionesService::class)->evaluarPedido((int) $p2->id);

    $linea = com4_linea($p2)->fresh();
    $incidencia = ComisionIncidencia::query()->where('linea_id', $linea->id)->sole();
    $ajuste = ComisionAjuste::query()->findOrFail($incidencia->ajuste_id);

    expect((string) $linea->monto)->toBe($montoHistorico)
        ->and(DB::table('bylopez_va_comision_abonos')->where('liquidacion_id', $liq->id)->where('tipo', 'abono')->count())->toBe(1)
        ->and((float) $ajuste->monto)->toBe(-800.0)
        ->and($ajuste->estado)->toBe(ComisionAjuste::PENDIENTE)
        ->and($ajuste->origen)->toBe('devolucion_posterior');

    app(EvaluarComisionesService::class)->evaluarPedido((int) $p2->id);

    expect(ComisionAjuste::query()->where('linea_id', $linea->id)->count())->toBe(1)
        ->and(ComisionIncidencia::query()->where('linea_id', $linea->id)->count())->toBe(1);
});

test('PV-20 una posventa ANULADA (sin efecto consumido) devuelve las unidades al libro: la comision vuelve a 1.600', function () {
    ['p2' => $p2] = pvc_escenario();

    // Recibida con defectuosas: no reingresa stock vendible, asi que todavia se puede anular.
    $item = DB::table('order_items')->where('order_id', $p2->id)->whereNull('parent_id')->orderBy('id')->first();
    $p = app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', PV_BODEGA), new SolicitudPosventa(
        customerId: (int) $p2->customer_id, tipo: Posventa::TIPO_DEVOLUCION, categoria: 'devolucion_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [(int) $item->id => 2], motivo: 'Defectuosa de fabrica', idempotencyKey: 'pvc-'.Str::uuid(), recibirAhora: true,
        recepcion: [(int) $item->id => ['aptas' => 0, 'novedad' => 2, 'motivo_codigo' => 'mancha']],
    ))->posventa;

    app(EvaluarComisionesService::class)->evaluarPedido((int) $p2->id);
    expect((float) com4_linea($p2)->fresh()->monto)->toBe(800.0);

    app(ByLopez\Logistica\Services\Posventa\DecidirPosventaService::class)->anular(f03b_admin('custom', [...PV_BODEGA, 'logistica.posventa.anular']), (int) $p->id, 'Se registro por error');
    app(EvaluarComisionesService::class)->evaluarPedido((int) $p2->id);

    expect((float) com4_linea($p2)->fresh()->monto)->toBe(1600.0)
        ->and((int) com4_linea($p2)->fresh()->unidades_comisionables)->toBe(4);
});
