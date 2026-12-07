<?php

use ByLopez\Logistica\DataObjects\ConfirmacionPagoEnValidacion;
use ByLopez\Logistica\DataObjects\SolicitudRecogida;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Despachos\DisposicionCobroService;
use ByLopez\VentasAsesor\Services\Cartera\BandejaPagosService;
use ByLopez\VentasAsesor\Services\Cartera\ConfirmarPagoService;
use ByLopez\VentasAsesor\Services\Cartera\RechazarPagoService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../../../Logistica/tests/helpersDespacho.php';

uses(TestCase::class);

/*
| E2 (2026-12-07) Cartera › Pagos: «Entregados con pagos pendientes de validacion». Indicador y filtro DERIVADOS de la decision
| `pago_en_validacion` (Logistica) y del saldo actual de Cartera: hoy / atrasadas (desde el dia siguiente, fecha local) /
| incidencias (rechazado despues de entregar → saldo por recuperar) / resueltas. Nada se confirma por tiempo. Datos sinteticos,
| base exclusiva de la rama (transaccion de la prueba); las cifras se comparan como DIFERENCIA contra el estado previo.
*/

beforeEach(function () {
    pagb_corte('2000-01-01');
    $this->admin = f03b_admin('all');
});

/** Pedido de recogida de 100.000 con un pago reportado de 100.000, entregado con «pago en validacion». */
function e2_entregado($test): array
{
    $e = log2_pedido(2, ['envio' => 'pickup', 'pago' => 'moneytransfer', 'total' => 100000.0]);
    $id = (int) $e['pedido']->id;
    $e['pago'] = app(RegistrarPagoService::class)->registrar($test->admin, $id, [
        'monto' => '100000', 'medio_cobro' => 'efectivo', 'fecha_pago' => now()->toDateString(),
    ], 'e2-pago-'.Str::uuid())->pagoId;
    $s = app(DisposicionCobroService::class)->situacion($id)['pago'];
    app(DespachoService::class)->entregarEnBodega(log2_bodega(), new SolicitudRecogida(
        $id, 'e2-'.Str::uuid(), [], 'Cliente', new ConfirmacionPagoEnValidacion(true, $s['verificado'], $s['sin_revisar'], $s['saldo']),
    ));

    return $e;
}

function e2_indicadores($actor): array
{
    return app(BandejaPagosService::class)->indicadores($actor)['entregas_validacion'];
}

function e2_delta(array $antes, array $despues): array
{
    return collect(['hoy', 'atrasadas', 'incidencias', 'resueltas', 'monto_en_revision', 'saldo_por_recuperar'])
        ->mapWithKeys(fn ($k) => [$k => round($despues[$k] - $antes[$k], 2)])->all();
}

test('E2-1 indicador: hoy, atrasada (desde el dia siguiente), rechazada despues de entregar (saldo por recuperar) y resuelta', function () {
    $antes = e2_indicadores($this->admin);

    $hoy = e2_entregado($this);
    $atrasada = e2_entregado($this);
    $rechazada = e2_entregado($this);
    $resuelta = e2_entregado($this);

    // Atrasada: la entrega fue ayer (fecha local). La decision es inmutable por el modelo; la prueba ajusta la fecha en la tabla.
    DB::table('bylopez_lg_disposiciones_cobro')->where('order_id', $atrasada['pedido']->id)->update(['created_at' => now()->subDay()->setTime(23, 59)]);

    app(RechazarPagoService::class)->rechazar($this->admin, $rechazada['pago'], 'no_encontrado', 'No llego a la cuenta');

    pagb_factura($resuelta['pedido']);
    app(ConfirmarPagoService::class)->confirmar($this->admin, $resuelta['pago']);

    $delta = e2_delta($antes, e2_indicadores($this->admin));

    expect($delta)->toBe(['hoy' => 1.0, 'atrasadas' => 1.0, 'incidencias' => 1.0, 'resueltas' => 1.0, 'monto_en_revision' => 200000.0, 'saldo_por_recuperar' => 100000.0])
        // Nada se confirmo por tiempo: la atrasada sigue sin revisar.
        ->and(DB::table('bylopez_va_pagos')->where('id', $atrasada['pago'])->value('estado'))->toBe('sin_revisar')
        // El despacho de la rechazada sigue registrado (no vuelve a «sin despachar») y conserva su responsable.
        ->and(DB::table('shipments')->where('order_id', $rechazada['pedido']->id)->count())->toBe(1)
        ->and(DB::table('bylopez_lg_disposiciones_cobro')->where('order_id', $rechazada['pedido']->id)->value('actor_name_snapshot'))->not->toBeEmpty();
});

test('E2-2 filtro ?entrega=: cada lista muestra lo que dice su cifra; la tarjeta marca el pago con responsable y estado', function () {
    $hoy = e2_entregado($this);
    $rechazada = e2_entregado($this);
    app(RechazarPagoService::class)->rechazar($this->admin, $rechazada['pago'], 'no_encontrado', 'No llego a la cuenta');

    $url = fn (string $f) => route('admin.ventas_asesor.cartera.index', ['entrega' => $f]);
    $ids = fn ($r) => $r->viewData('pagos')->getCollection()->pluck('id')->map(fn ($i) => (int) $i)->all();

    $rHoy = $this->actingAs($this->admin, 'admin')->get($url('hoy'))->assertOk();
    $rInc = $this->actingAs($this->admin, 'admin')->get($url('incidencias'))->assertOk();

    expect($ids($rHoy))->toContain((int) $hoy['pago'])->not->toContain((int) $rechazada['pago'])
        ->and($ids($rInc))->toContain((int) $rechazada['pago'])->not->toContain((int) $hoy['pago'])
        ->and($rHoy->getContent())->toContain('data-entregas-validacion')->toContain('data-ev-filtro="incidencias"')
        ->toContain('data-ev-marca="hoy"')->toContain('data-ev-activo="hoy"')
        ->and($rInc->getContent())->toContain('data-ev-marca="incidencias"')->toContain('data-ev-recuperar');

    // Un valor de filtro desconocido no se acepta (validacion del request).
    $this->actingAs($this->admin, 'admin')->get(route('admin.ventas_asesor.cartera.index', ['entrega' => 'todo']))->assertSessionHasErrors('entrega');
});

test('E2-3 alcance: una asesora con cartera propia no ve los casos de pedidos que no son suyos', function () {
    e2_entregado($this);
    $asesora = f03b_admin('custom', ['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.view_own']);
    $i = e2_indicadores($asesora);

    expect($i['hoy'] + $i['atrasadas'] + $i['incidencias'] + $i['resueltas'])->toBe(0);
});

test('E2-4 un pago nuevo despues del rechazo vuelve el caso a «pendiente»; cubierto y confirmado queda resuelto', function () {
    $antes = e2_indicadores($this->admin);
    $e = e2_entregado($this);
    $id = (int) $e['pedido']->id;
    app(RechazarPagoService::class)->rechazar($this->admin, $e['pago'], 'no_encontrado', 'No llego a la cuenta');

    expect(e2_delta($antes, e2_indicadores($this->admin))['incidencias'])->toBe(1.0);

    $nuevo = app(RegistrarPagoService::class)->registrar($this->admin, $id, ['monto' => '100000', 'medio_cobro' => 'efectivo', 'fecha_pago' => now()->toDateString()], 'e2-n-'.Str::uuid())->pagoId;
    expect(e2_delta($antes, e2_indicadores($this->admin)))->toMatchArray(['hoy' => 1.0, 'incidencias' => 0.0]);

    pagb_factura($e['pedido']);
    app(ConfirmarPagoService::class)->confirmar($this->admin, $nuevo);
    expect(e2_delta($antes, e2_indicadores($this->admin)))->toMatchArray(['hoy' => 0.0, 'incidencias' => 0.0, 'resueltas' => 1.0, 'saldo_por_recuperar' => 0.0]);
});
