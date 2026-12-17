<?php

use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Models\Guia;
use ByLopez\Logistica\Models\MovimientoCuenta;
use ByLopez\Logistica\Services\Conciliacion99\Cortes99Service;
use ByLopez\Logistica\Services\Conciliacion99\Diferencias99Service;
use ByLopez\Logistica\Services\Conciliacion99\Fuentes99;
use ByLopez\Logistica\Services\Conciliacion99\Panel99Service;
use ByLopez\Logistica\Services\Conciliacion99\Propuestas99Service;
use ByLopez\Logistica\Services\Conciliacion99\Retiros99Service;
use ByLopez\Logistica\Services\Conciliacion99\Vinculos99Service;
use ByLopez\Logistica\Services\Cuentas\CuentaResponsableGuia;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\MorososService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';
require_once __DIR__.'/../helpersDomicilios.php';
require_once __DIR__.'/../helpersConciliacion99.php';

uses(TestCase::class);

/*
| Conciliación 99 Envíos — corrección financiera (Cargues doc 21 §10). Separa lo que el cliente pagó (cobro aprobado) de lo que 99 acreditó
| y de lo que llegó al banco; diferencias justificadas con reverso; reverso controlado de distribuciones; comisión del retiro; vínculo
| manual; morosos. Importes de los casos tomados de los archivos reales de 99 (pedidos 387, 264, 291, 385, 289) con pedidos SINTÉTICOS.
*/

test('C99-F01 BYL-387: cobro completo, justificación de −165,78 y retiro de 89.834,22 → saldo 0, custodia 0, banco 89.834,22, comisión libre, corte', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '$89.834,22']]);
    $fila = c99_cartera($p['numero'], '105149', '15314.78');

    // 1. Se comprueba el recaudo completo al cliente (99 cobró 105.149 ≥ 90.000) con diferencia −165,78 frente a lo aplicado.
    expect($fila->clasificacion)->toBe('conciliable_con_diferencia')->and($fila->propuesta_importe)->toBe('90000.00')->and($fila->diferencia)->toBe('-165.78')
        ->and(c99_saldo($p))->toBe(90000.0);

    // 2. El administrador aprueba (motivo obligatorio por la diferencia).
    expect(c99_codigo(fn () => app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id)))->toBe('MOTIVO_REQUERIDO');
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id, 'Detalle de la guía en 99 revisado');
    $fila = DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->first();

    expect(c99_saldo($p))->toBe(0.0)->and(c99f_custodia($c))->toBe(90000.0)->and(c99_motivos($p))->toContain('recaudo_en_custodia')
        ->and(app(Diferencias99Service::class)->pendiente($fila))->toBe(-16578);

    // La diferencia NO se clasifica sola: sin justificar sigue identificada.
    expect(app(Panel99Service::class)->diferenciasSinJustificar()['ids'])->toContain((int) $fila->id);

    // Justificación con categoría, motivo, evidencia, usuario y fecha → ajuste −165,78 de la guía en la cuenta de 99.
    $j = app(Diferencias99Service::class)->justificar($c['admin'], (int) $fila->id, ['categoria' => 'flete_descontado_99', 'motivo' => 'Servicio de 99 15.314,78 > flete cobrado 15.149', 'evidencia' => 'Detalle guía 99']);
    expect($j->importe)->toBe('-165.78')->and($j->actor_admin_id)->toBe((int) $c['admin']->id)->and($j->estado)->toBe('activa')
        ->and(c99f_custodia($c))->toBe(89834.22)
        ->and(app(Diferencias99Service::class)->pendiente($fila))->toBe(0);
    expect(c99_codigo(fn () => app(Diferencias99Service::class)->justificar($c['admin'], (int) $fila->id, ['categoria' => 'otro', 'motivo' => 'x'])))->toBe('SIN_DIFERENCIA');

    // 3–4. Retiro y recepción bancaria de 89.834,22 (no 90.000).
    $r = c99f_recibido($c, '89834.22', '89834.22');
    expect($r->estado_conciliacion)->toBe('recibido');

    // 5. Distribución: se elige el recaudo; la diferencia justificada entra sola.
    $res = app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '89834.22']);
    expect($res['sin_distribuir'])->toBe('0.00');

    // 6–8. Saldo del cliente 0, custodia 0, comisión sin bloqueo de dinero; el banco registra lo recibido.
    [$efe, $comp] = c99f_conciliado($p);
    expect(c99_saldo($p))->toBe(0.0)->and(c99f_custodia($c))->toBe(0.0)->and($efe)->toBe(89834.22)->and($comp)->toBe(165.78)
        ->and(c99_motivos($p))->toBe([])
        ->and((string) DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->value('recibido_banco'))->toBe('89834.22')
        ->and(app(Panel99Service::class)->situaciones([(int) $p['pedido']->id])[(int) $p['pedido']->id]['codigo'])->toBe('cobrado_99');

    $dg = app(Panel99Service::class)->desglose(DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->first());
    expect($dg['a_valor_pedido'])->toBe(9000000)->and($dg['b_saldo_cliente'])->toBe(0)->and($dg['c_recaudado_cliente'])->toBe(10514900)
        ->and($dg['d_flete_cliente'])->toBe(1514900)->and($dg['e_descuentos_99'])->toBe(1531478)->and($dg['f_neto_acreditado'])->toBe(8983422)
        ->and($dg['g_diferencia'])->toBe(-16578)->and($dg['g_justificada'])->toBe(-16578)->and($dg['h_recibido_banco'])->toBe(8983422)
        ->and($dg['i_distribuido'])->toBe(9000000)->and($dg['en_custodia'])->toBe(0);

    // 9. Corte del período: la acreditación entra con su valor con centavos y el corte no inventa saldo inicial.
    $corte = app(Cortes99Service::class)->crear($c['admin'], ['sucursal' => C99_SUCURSAL, 'desde' => '2026-12-11', 'hasta' => '2026-12-11', 'disponible_reportado' => '0']);
    expect((float) $corte->acreditaciones)->toBeGreaterThanOrEqual(89834.22)->and($corte->saldo_inicial_fuente)->toBe('desconocido');
});

test('C99-F02 BYL-387 sin justificar al distribuir: queda 165,78 pendiente del intermediario (comisión bloqueada); justificar después compensa sin efectivo', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 90000.0, '89834.22', '105149', '15314.78');
    $r = c99f_recibido($c, '89834.22', '89834.22');

    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '89834.22']);
    expect(c99f_custodia($c))->toBe(165.78)->and(c99_motivos($p))->toContain('recaudo_pendiente_de_conciliar')->and(c99_saldo($p))->toBe(0.0);

    app(Diferencias99Service::class)->justificar($c['admin'], (int) $p['fila']->id, ['categoria' => 'costo_recaudo_99', 'motivo' => 'Costo de 99 confirmado']);
    [$efe, $comp] = c99f_conciliado($p);
    expect(c99f_custodia($c))->toBe(0.0)->and($efe)->toBe(89834.22)->and($comp)->toBe(165.78)->and(c99_motivos($p))->toBe([])
        ->and((float) DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->value('recibido_banco'))->toBe(89834.22);
});

test('C99-F03 reverso de una justificación: la diferencia vuelve a quedar pendiente de 99 con un movimiento opuesto (nada se borra)', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 90000.0, '89834.22', '105149', '15314.78');
    $j = app(Diferencias99Service::class)->justificar($c['admin'], (int) $p['fila']->id, ['categoria' => 'redondeo', 'motivo' => 'Prueba']);
    $antes = DB::table('bylopez_lg_cuenta_movimientos')->count();

    $rev = app(Diferencias99Service::class)->reversar($c['admin'], (int) $j->id, 'Justificación equivocada');
    expect($rev->estado)->toBe('reversada')->and($rev->motivo_reverso)->toBe('Justificación equivocada')
        ->and(DB::table('bylopez_lg_cuenta_movimientos')->count())->toBe($antes + 1)
        ->and((int) DB::table('bylopez_lg_cuenta_movimientos')->where('id', $rev->reverso_movimiento_id)->value('revierte_id'))->toBe((int) $j->movimiento_id)
        ->and(c99f_custodia($c))->toBe(90000.0)
        ->and(app(Diferencias99Service::class)->pendiente(DB::table('bylopez_lg_99_cartera')->where('id', $p['fila']->id)->first()))->toBe(-16578);
    expect(c99_codigo(fn () => app(Diferencias99Service::class)->reversar($c['admin'], (int) $j->id, 'otra vez')))->toBe('DIFERENCIA_NO_ACTIVA');
});

test('C99-F04 BYL-264 diferencia positiva +7.124,70: se aplica 43.000 al pedido; el excedente justificado se distribuye con el retiro, nunca se suma al pedido', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 43000.0, '50124.70', '66139', '16014.31');
    expect($p['fila']->propuesta_importe)->toBe('43000.00')->and($p['fila']->diferencia)->toBe('7124.70')->and(c99_saldo($p))->toBe(0.0);

    expect(c99_codigo(fn () => app(Diferencias99Service::class)->justificar($c['admin'], (int) $p['fila']->id, ['categoria' => 'costo_recaudo_99', 'motivo' => 'x'])))
        ->toBe('CATEGORIA_NO_APLICA'); // categoría de diferencia negativa
    app(Diferencias99Service::class)->justificar($c['admin'], (int) $p['fila']->id, ['categoria' => 'flete_a_favor', 'motivo' => 'Flete cobrado 23.139 > servicio 16.014,31']);
    expect(c99f_custodia($c))->toBe(50124.70);

    $r = c99f_recibido($c, '50124.70', '50124.70');
    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '50124.70']);
    [$efe, $comp] = c99f_conciliado($p);
    expect(c99f_custodia($c))->toBe(0.0)->and($efe + $comp)->toBe(43000.0)->and(c99_motivos($p))->toBe([])
        ->and((float) DB::table('bylopez_va_pagos')->where('id', $p['fila']->pago_id)->value('monto'))->toBe(43000.0);
});

test('C99-F05 BYL-291 faltante −22.765,45 sin justificar: el cliente queda al día por evidencia de 99 (cobró 191.966); la diferencia queda POR JUSTIFICAR, comisión bloqueada y visible', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 179000.0, '156234.55', '191966', '35731.45');
    expect($p['fila']->diferencia)->toBe('-22765.45')->and(c99_saldo($p))->toBe(0.0);

    $r = c99f_recibido($c, '156234.55', '156234.55');
    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '156234.55']);
    expect(c99f_custodia($c))->toBe(22765.45)->and(c99_motivos($p))->toContain('recaudo_pendiente_de_conciliar')
        ->and(app(Panel99Service::class)->indicadores()['diferencias']['n'])->toBeGreaterThanOrEqual(1);
});

test('C99-F06 BYL-385 abono previo 127.000 + recaudo 100.000: se aplica solo el saldo; el excedente acreditado +39.733,82 queda identificado', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 227000.0);
    DB::table('bylopez_lg_guias')->where('id', $p['guia']->id)->update(['recaudo_esperado' => 100000]);
    app(GestionaCobroPedido::class)->cobrar($c['admin'], (int) $p['pedido']->id, '127000', 'efectivo', null, now()->toDateString(), 'c99f-abono-'.Str::uuid(), null);
    expect(c99_saldo($p))->toBe(100000.0);

    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '139733.82']]);
    $fila = c99_cartera($p['numero'], '162840', '23106.18');
    expect($fila->propuesta_importe)->toBe('100000.00')->and($fila->diferencia)->toBe('39733.82');

    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id, 'Anticipo por transferencia previo');
    expect(c99_saldo($p))->toBe(0.0)->and(c99f_custodia($c))->toBe(100000.0)
        ->and(app(Panel99Service::class)->diferenciasSinJustificar()['ids'])->toContain((int) $fila->id);
});

test('C99-F07 cobro parcial: 99 cobró menos que el saldo → solo individual y por lo cobrado; el resto sigue como deuda (moroso por el resto)', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '50000']]);
    $fila = c99_cartera($p['numero'], '60000', '10000');

    expect($fila->clasificacion)->toBe('cobro_insuficiente')->and($fila->propuesta_estado)->toBe('pendiente')->and($fila->propuesta_importe)->toBe('60000.00');
    expect(app(Propuestas99Service::class)->aprobarLote($c['admin'], [(int) $fila->id])['aprobadas'])->toBe([]);

    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id, 'El cliente pagó parcial a la transportadora');
    expect(c99_saldo($p))->toBe(30000.0)->and(c99f_custodia($c))->toBe(60000.0);
});

test('C99-F08 reverso de una distribución confirmada (varios pedidos) y después de la recepción; redistribución correcta', function () {
    $c = c99_inicio();
    $a = c99f_aprobado($c, 90000.0, '90000', '100000', '10000');
    $b = c99f_aprobado($c, 50000.0, '50000', '60000', '10000');
    $r = c99f_recibido($c, '140000', '140000');
    $ids = [c99f_recaudo($a)->id, c99f_recaudo($b)->id];

    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, $ids, ['importe' => '140000']);
    expect(c99f_custodia($c))->toBe(0.0)->and(c99_motivos($a))->toBe([])->and(c99_motivos($b))->toBe([]);

    // La recepción no se reversa con distribuciones vivas.
    expect(c99_codigo(fn () => app(Retiros99Service::class)->reversarRecepcion($c['admin'], (int) $r->id, 'x')))->toBe('RETIRO_YA_DISTRIBUIDO');

    $rl = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r->id)->sole();
    $liqAntes = DB::table('bylopez_lg_liquidaciones_transportadora')->where('id', $rl->liquidacion_id)->first();
    $rev = app(Retiros99Service::class)->reversarDistribucion($c['admin'], (int) $rl->id, 'Se distribuyó al retiro equivocado');

    expect($rev['sin_distribuir'])->toBe('140000.00')->and(c99f_custodia($c))->toBe(140000.0)
        ->and(c99_motivos($a))->toContain('recaudo_pendiente_de_conciliar')->and(c99_motivos($b))->toContain('recaudo_pendiente_de_conciliar')
        ->and(app(Panel99Service::class)->situaciones([(int) $a['pedido']->id])[(int) $a['pedido']->id]['codigo'])->toBe('en_custodia_99')
        ->and(DB::table('bylopez_lg_liquidaciones_transportadora')->where('id', $rl->liquidacion_id)->first())->toEqual($liqAntes) // la liquidación no se toca
        ->and(DB::table('bylopez_lg_conciliaciones_movimiento')->where('liquidacion_id', $rl->liquidacion_id)->where('origen', 'reverso')->count())->toBe(2);
    expect(c99_codigo(fn () => app(Retiros99Service::class)->reversarDistribucion($c['admin'], (int) $rl->id, 'otra')))->toBe('DISTRIBUCION_YA_REVERSADA');

    // Redistribución correcta: la partida reabierta se vuelve a distribuir y concilia las mismas guías.
    $partidas = app(Retiros99Service::class)->recaudosAbiertos();
    $reabierta = collect($partidas)->firstWhere('tipo', 'reverso');
    expect($reabierta)->not->toBeNull()->and($reabierta['importe'])->toBe('140000.00');
    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [$reabierta['movimiento_id']], ['importe' => '140000']);
    expect(c99f_custodia($c))->toBe(0.0)->and(c99_motivos($a))->toBe([])->and(c99_motivos($b))->toBe([])->and(c99f_conciliado($a)[0])->toBe(90000.0);

    // Reverso total: distribución y después recepción (el comprobante se conserva).
    $vivo = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r->id)->whereNull('reversada_en')->sole();
    app(Retiros99Service::class)->reversarDistribucion($c['admin'], (int) $vivo->id, 'El dinero no era de este retiro');
    $rr = app(Retiros99Service::class)->reversarRecepcion($c['admin'], (int) $r->id, 'Abono bancario mal identificado');
    expect($rr->estado_conciliacion)->toBe('sin_recepcion')->and($rr->comprobante_ruta)->not->toBeNull()->and(c99f_custodia($c))->toBe(140000.0);
});

test('C99-F09 un pedido cubierto por dos retiros; varios retiros en un mismo corte; LIFO para reversar', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 90000.0, '90000', '100000', '10000');
    $r1 = c99f_recibido($c, '50000', '50000');
    $r2 = c99f_recibido($c, '40000', '40000');

    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r1->id, [c99f_recaudo($p)->id], ['importe' => '50000']);
    expect(c99f_custodia($c))->toBe(40000.0)->and(c99_motivos($p))->toContain('recaudo_pendiente_de_conciliar');

    $resto = collect(app(Retiros99Service::class)->recaudosAbiertos())->firstWhere('tipo', 'resto');
    expect($resto['importe'])->toBe('40000.00');
    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r2->id, [$resto['movimiento_id']], ['importe' => '40000']);
    expect(c99f_custodia($c))->toBe(0.0)->and(c99f_conciliado($p)[0])->toBe(90000.0)->and(c99_motivos($p))->toBe([]);

    // La primera no se reversa mientras la segunda usó su resto.
    $rl1 = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r1->id)->sole();
    expect(c99_codigo(fn () => app(Retiros99Service::class)->reversarDistribucion($c['admin'], (int) $rl1->id, 'x')))->toBe('DISTRIBUCION_CON_POSTERIORES');
    $rl2 = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r2->id)->sole();
    app(Retiros99Service::class)->reversarDistribucion($c['admin'], (int) $rl2->id, 'Segundo retiro mal asignado');
    expect(c99f_custodia($c))->toBe(40000.0)->and(c99f_conciliado($p)[0])->toBe(50000.0);

    $reab = collect(app(Retiros99Service::class)->recaudosAbiertos())->firstWhere('tipo', 'reverso');
    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r2->id, [$reab['movimiento_id']], ['importe' => '40000']);
    expect(c99f_conciliado($p)[0])->toBe(90000.0)->and(c99_motivos($p))->toBe([]);
});

test('C99-F10 comisión del retiro: solicitado 100.000, comisión 2.000, neto 98.000 → recaudo conciliado completo sin inventar efectivo', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 100000.0, '100000', '110000', '10000');
    $r = c99f_recibido($c, '100000', '98000', '2000');
    expect($r->estado_conciliacion)->toBe('recibido')->and($r->neto)->toBe('98000.00');

    expect(c99_codigo(fn () => app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '100000'])))->toBe('EXCEDE_RECIBIDO');
    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '98000', 'incluir_comision' => '1']);
    [$efe, $comp] = c99f_conciliado($p);
    expect($efe)->toBe(98000.0)->and($comp)->toBe(2000.0)->and(c99f_custodia($c))->toBe(0.0)->and(c99_motivos($p))->toBe([])
        ->and(DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->value('comision_movimiento_id'))->not->toBeNull();
});

test('C99-F11 retiro rechazado/reintegrado: sin recepción; si 99 lo reintegra después de recibido, no se distribuye y se reversa la recepción', function () {
    $c = c99_inicio();
    $rech = c99_retiro('50000', '2026-12-12', 'Rechazado');
    expect(c99_codigo(fn () => app(Retiros99Service::class)->registrarRecepcion($c['admin'], (int) $rech->id, ['valor' => '50000', 'fecha' => '2026-12-13'], c99_comprobante())))
        ->toBe('RETIRO_NO_PAGADO');

    $p = c99f_aprobado($c, 60000.0, '60000', '70000', '10000');
    $r = c99f_recibido($c, '60000', '60000');
    DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->update(['estado_norm' => 'reintegrado', 'estado_externo' => 'Reintegrado']);
    expect(c99_codigo(fn () => app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '60000'])))->toBe('RETIRO_NO_PAGADO');
    expect(app(Retiros99Service::class)->reversarRecepcion($c['admin'], (int) $r->id, '99 reintegró el retiro')->estado_conciliacion)->toBe('sin_recepcion');
});

test('C99-F12 dinero recibido sin distribuir y comprobante duplicado; dos administradores no distribuyen dos veces la misma partida', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 70000.0, '70000', '80000', '10000');
    $r = c99f_recibido($c, '100000', '100000'); // mezcla: 70.000 actuales + 30.000 históricos

    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '70000']);
    $r = DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->first();
    expect(app(Retiros99Service::class)->disponibleParaDistribuir($r))->toBe(3000000)
        ->and(app(Panel99Service::class)->indicadores()['sin_distribuir']['valor'])->toBe('30000.00');

    // Segundo administrador intenta distribuir la misma partida (ya liquidada).
    $otro = c99_otro_admin($c);
    $r2 = c99f_recibido($c, '70000', '70000');
    expect(c99_codigo(fn () => app(Retiros99Service::class)->distribuir($otro, (int) $r2->id, [c99f_recaudo($p)->id], ['importe' => '70000'])))->toBe('PARTIDAS_NO_DISPONIBLES');

    // Comprobante duplicado.
    $f = app(Fuentes99::class);
    $fila = ['fecha_solicitud' => '2026-12-14', 'valor_solicitado' => '1000', 'estado' => 'pagado'];
    $d = $f->analizarRetiros([1 => $fila], C99_SUCURSAL)[1];
    $id3 = $f->registrarRetiro((object) ($d + $fila + ['cg_fila_origen' => 1]), 0)['id'];
    $mismo = UploadedFile::fake()->createWithContent('x.pdf', '%PDF-1.4 mismo');
    $fila4 = ['fecha_solicitud' => '2026-12-15', 'valor_solicitado' => '1000', 'estado' => 'pagado'];
    $d4 = $f->analizarRetiros([1 => $fila4], C99_SUCURSAL)[1];
    $id4 = $f->registrarRetiro((object) ($d4 + $fila4 + ['cg_fila_origen' => 1]), 0)['id'];
    app(Retiros99Service::class)->registrarRecepcion($c['admin'], (int) $id3, ['valor' => '1000', 'fecha' => '2026-12-14'], $mismo);
    expect(c99_codigo(fn () => app(Retiros99Service::class)->registrarRecepcion($c['admin'], (int) $id4, ['valor' => '1000', 'fecha' => '2026-12-15'],
        UploadedFile::fake()->createWithContent('y.pdf', '%PDF-1.4 mismo'))))->toBe('COMPROBANTE_YA_USADO');
});

test('C99-F13 pago manual y cobro de 99 no cubren dos veces la misma obligación (antes de proponer y entre propuesta y aprobación)', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 80000.0);
    app(GestionaCobroPedido::class)->cobrar($c['admin'], (int) $p['pedido']->id, '80000', 'efectivo', null, now()->toDateString(), 'c99f-m-'.Str::uuid(), null);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '80000']]);
    expect(c99_cartera($p['numero'], '90000', '10000')->clasificacion)->toBe('ya_cobrado');

    $q = c99_pedido($c, 80000.0);
    c99_extracto([['numero_guia' => $q['numero'], 'valor' => '80000']]);
    $fila = c99_cartera($q['numero'], '90000', '10000');
    expect($fila->propuesta_estado)->toBe('pendiente');
    app(GestionaCobroPedido::class)->cobrar($c['admin'], (int) $q['pedido']->id, '80000', 'efectivo', null, now()->toDateString(), 'c99f-m2-'.Str::uuid(), null);
    expect(c99_codigo(fn () => app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id)))->toBe('PROPUESTA_NO_APROBABLE')
        ->and(c99_saldo($q))->toBe(0.0)
        ->and(MovimientoCuenta::query()->where('guia_id', $q['guia']->id)->where('concepto', 'recaudo')->where('transportadora_id', $c['cuenta']->id)->count())->toBe(0);
});

test('C99-F14 vínculo manual con evidencia: guía sin pedido → vinculada (historial) → reclasificada; sin evidencia no; desvincular vuelve atrás', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 60000.0);
    $otro = '2400'.random_int(10000000, 99999999); // 99 reporta un número distinto al de la guía de ByLopez
    c99_extracto([['numero_guia' => $otro, 'valor' => '60000']]);
    $fila = c99_cartera($otro, '70000', '10000');
    expect($fila->clasificacion)->toBe('sin_pedido');

    expect(c99_codigo(fn () => app(Vinculos99Service::class)->vincular($c['admin'], (int) $fila->id, $p['numero'], 'Mismo destinatario', null)))->toBe('EVIDENCIA_REQUERIDA');
    // El extracto está bajo el número de 99: tras vincular, la acreditación se busca por la guía de 99 (la de la fila).
    $cl = app(Vinculos99Service::class)->vincular($c['admin'], (int) $fila->id, $p['numero'], 'Rótulo y soporte de 99 coinciden', 'Captura soporte 99 #123');
    expect($cl)->toBe('conciliable')->and(DB::table('bylopez_lg_99_vinculos')->where('cartera_id', $fila->id)->count())->toBe(1)
        ->and((int) DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->value('order_id'))->toBe((int) $p['pedido']->id);

    expect(app(Vinculos99Service::class)->desvincular($c['admin'], (int) $fila->id, 'Vínculo equivocado'))->toBe('sin_pedido')
        ->and(DB::table('bylopez_lg_99_vinculos')->where('cartera_id', $fila->id)->count())->toBe(2);
});

test('C99-F15 morosos antes y después: con el cobro aprobado el cliente deja de deber ese importe; cartera, factura, custodia y panel coherentes', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '89834.22']]);
    $fila = c99_cartera($p['numero'], '105149', '15314.78');
    $cliente = (string) $p['pedido']->customer_id;
    $morosos = fn () => collect(app(MorososService::class)->listar($c['admin'], ['q' => $cliente])['filas']->items())->firstWhere('customer_id', (int) $cliente);

    $antes = $morosos();
    expect($antes)->not->toBeNull()->and((float) $antes['saldo'])->toBe(90000.0)
        ->and(app(Panel99Service::class)->deudaNacional()['s'])->toBeGreaterThanOrEqual(9000000);

    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id, 'Detalle revisado');
    $despues = $morosos();
    $factura = DB::table('invoices')->where('order_id', $p['pedido']->id)->value('state');

    expect($despues)->toBeNull()->and(c99_saldo($p))->toBe(0.0)->and(c99f_custodia($c))->toBe(90000.0)
        ->and($factura)->toBe('paid')
        ->and(app(Panel99Service::class)->indicadores()['en_custodia']['valor'])->toBe('90000.00')
        ->and(c99_motivos($p))->toContain('recaudo_en_custodia');
});

test('C99-F16 D5 y otras transportadoras: la guía 99 liquida en 99ENVIOS (enum origen_guia); una guía de otra transportadora no cambia de cuenta', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 50000.0, '50000', '60000', '10000');
    $modelo = Guia::query()->find($p['guia']->id);
    expect($modelo->origen_guia)->toBeInstanceOf(BackedEnum::class)
        ->and(app(CuentaResponsableGuia::class)->transportadora($modelo)?->codigo)->toBe('99ENVIOS')
        ->and(MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->count())->toBe(1)
        ->and(MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->value('transportadora_id'))->toBe((int) $c['cuenta']->id);

    DB::table('bylopez_lg_guias')->where('id', $p['guia']->id)->update(['origen_guia' => 'directa_transportadora', 'transportadora_codigo' => $c['jeison']->codigo]);
    expect(app(CuentaResponsableGuia::class)->transportadora(Guia::query()->find($p['guia']->id))?->codigo)->toBe($c['jeison']->codigo);
});

test('C99-F17 reversa de la migración: con evidencia financiera se niega (no destruye); el panel HTTP muestra desglose, justificación y reverso', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 90000.0, '89834.22', '105149', '15314.78');

    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'guias', 'revisar' => $p['fila']->id]))
        ->assertOk()->assertSee('data-desglose', false)->assertSee('data-justificar', false)->assertSee('data-traza', false);
    $this->actingAs($c['admin'], 'admin')->post(route('admin.logistica.conciliacion99.justificar', $p['fila']->id), ['categoria' => 'flete_descontado_99', 'motivo' => 'HTTP'])
        ->assertRedirect()->assertSessionHas('success');
    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'guias', 'revisar' => $p['fila']->id]))
        ->assertOk()->assertSee('data-justificaciones', false)->assertDontSee('data-justificar', false);
    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'retiros', 'vista' => 'custodia']))->assertOk()->assertSee('data-partidas', false);
    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'diferencias', 'incidencia' => 'por_acreditar']))->assertOk()->assertSee('data-por-acreditar', false);

    $migracion = require base_path('packages/ByLopez/Logistica/src/Database/Migrations/2026_12_16_100026_conciliacion_99_diferencias_vinculos_reversos.php');
    expect(fn () => $migracion->down())->toThrow(RuntimeException::class);
    expect(DB::table('bylopez_lg_99_diferencias')->count())->toBeGreaterThanOrEqual(1);
});

test('C99-F18 ¿de quién es el faltante? del CLIENTE (99 cobró menos), de 99 (cobró completo, acreditó menos) o SIN EVIDENCIA (no se aprueba nada)', function () {
    $c = c99_inicio();
    $monto = fn (object $fila) => (float) DB::table('bylopez_va_pagos')->where('id', DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->value('pago_id'))->value('monto');

    // A. Faltante del CLIENTE: 99 informa que cobró 150.000 de 179.000. Solo se aplica lo cobrado; los 29.000 siguen siendo deuda del CLIENTE.
    $a = c99_pedido($c, 179000.0);
    c99_extracto([['numero_guia' => $a['numero'], 'valor' => '130000']]);
    $fa = c99_cartera($a['numero'], '150000', '20000');
    expect($fa->clasificacion)->toBe('cobro_insuficiente')->and($fa->propuesta_importe)->toBe('150000.00')->and((bool) $fa->requiere_revision_individual)->toBeTrue();
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fa->id, 'El cliente pagó 150.000 a la transportadora');
    expect(c99_saldo($a))->toBe(29000.0)                          // la deuda del cliente NO se traslada a 99
        ->and($monto($fa))->toBe(150000.0);

    // B. Faltante de 99 (BYL-291): 99 informa que cobró 191.966 (≥ 179.000) y acreditó 156.234,55 tras descontar 35.731,45.
    $b = c99_pedido($c, 179000.0);
    c99_extracto([['numero_guia' => $b['numero'], 'valor' => '156234.55']]);
    $fb = c99_cartera($b['numero'], '191966', '35731.45');
    expect($fb->clasificacion)->toBe('conciliable_con_diferencia')->and($fb->propuesta_importe)->toBe('179000.00')->and($fb->diferencia)->toBe('-22765.45')
        ->and(c99_codigo(fn () => app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fb->id)))->toBe('MOTIVO_REQUERIDO');   // nunca en silencio
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fb->id, 'Cartera de 99: cobró 191.966 al cliente');
    $sj = app(Panel99Service::class)->diferenciasSinJustificar();
    expect(c99_saldo($b))->toBe(0.0)                               // el cliente pagó: lo prueba el valor cobrado que reporta 99
        ->and($monto($fb))->toBe(179000.0)
        // La diferencia NO se da por dinero que 99 tenga: queda POR JUSTIFICAR y señalada como «sin acreditar por 99».
        ->and($sj['ids'])->toContain((int) $fb->id)
        ->and($sj['faltante'])->toBeGreaterThanOrEqual(2276545)
        ->and(app(Panel99Service::class)->indicadores()['en_custodia']['sin_acreditar'])->not->toBe('0.00')
        ->and(c99_motivos($b))->not->toBe([]);                     // comisión bloqueada mientras no se resuelva
    // Justificada como costo (servicio de 99 mayor que el flete cobrado): deja de figurar como pendiente con 99.
    app(Diferencias99Service::class)->justificar($c['admin'], (int) $fb->id, ['categoria' => 'flete_descontado_99', 'motivo' => 'Servicio 35.731,45 > flete cobrado 12.966', 'evidencia' => 'Detalle de la guía en 99']);
    expect(app(Panel99Service::class)->diferenciasSinJustificar()['ids'])->not->toContain((int) $fb->id);

    // C. SIN evidencia del importe cobrado (99 no informa el valor cobrado): no se aprueba nada y el cliente sigue debiendo todo.
    $d = c99_pedido($c, 80000.0);
    c99_extracto([['numero_guia' => $d['numero'], 'valor' => '70000']]);
    $fd = c99_cartera($d['numero'], '', '10000');
    expect($fd->clasificacion)->toBe('cobro_insuficiente')
        ->and(c99_codigo(fn () => app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fd->id, 'Intento sin evidencia')))->toBe('PROPUESTA_NO_APROBABLE')
        ->and(c99_saldo($d))->toBe(80000.0)
        ->and(DB::table('bylopez_lg_99_cartera')->where('id', $fd->id)->value('pago_id'))->toBeNull();
});

test('C99-F19 excedentes BYL-264 (+7.124,70) y BYL-385 (+39.733,82): no son ingreso del pedido, ni saldo a favor, ni base de comisión, ni utilidad', function () {
    $c = c99_inicio();
    $pedido = fn (array $p) => app(CarteraConsultaService::class)->saldosDePedidos([(int) $p['pedido']->id])[(int) $p['pedido']->id];
    $comision = fn (array $p) => DB::table('bylopez_va_comision_lineas')->where('order_id', $p['pedido']->id)->selectRaw('COUNT(*) n, COALESCE(SUM(monto),0) m, COALESCE(SUM(base_unitaria),0) b')->first();

    // BYL-264: 99 acreditó 50.124,70 por un pedido de 43.000.
    $p = c99_pedido($c, 43000.0);
    $comisionAntes = $comision($p);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '50124.70']]);
    $f = c99_cartera($p['numero'], '66139', '16014.31');
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $f->id, 'Revisado');
    $s = $pedido($p);
    expect($s->aplicadoTotal)->toBe(43000.0)->and($s->saldo)->toBe(0.0)->and($s->saldoAFavor)->toBe(0.0)
        ->and((float) DB::table('orders')->where('id', $p['pedido']->id)->value('base_grand_total'))->toBe(43000.0)
        ->and((float) DB::table('bylopez_va_pagos')->where('id', DB::table('bylopez_lg_99_cartera')->where('id', $f->id)->value('pago_id'))->value('monto'))->toBe(43000.0)
        ->and(app(Panel99Service::class)->diferenciasSinJustificar()['ids'])->toContain((int) $f->id);   // identificado, no absorbido

    // Aun justificado y distribuido con el retiro, el excedente va a la cuenta de 99 (partida «diferencia»), nunca al pedido.
    app(Diferencias99Service::class)->justificar($c['admin'], (int) $f->id, ['categoria' => 'flete_a_favor', 'motivo' => 'Flete cobrado 23.139 > servicio 16.014,31']);
    $r = c99f_recibido($c, '50124.70', '50124.70');
    app(Retiros99Service::class)->distribuir($c['admin'], (int) $r->id, [c99f_recaudo($p)->id], ['importe' => '50124.70']);
    $s = $pedido($p);
    $despues = $comision($p);
    expect($s->aplicadoTotal)->toBe(43000.0)->and($s->saldoAFavor)->toBe(0.0)
        ->and([$despues->n, $despues->m, $despues->b])->toBe([$comisionAntes->n, $comisionAntes->m, $comisionAntes->b]);   // base de comisión intacta

    // BYL-385: abono previo 127.000 + 99 acreditó 139.733,82 por un saldo de 100.000.
    $q = c99_pedido($c, 227000.0);
    DB::table('bylopez_lg_guias')->where('id', $q['guia']->id)->update(['recaudo_esperado' => 100000]);
    app(GestionaCobroPedido::class)->cobrar($c['admin'], (int) $q['pedido']->id, '127000', 'efectivo', null, now()->toDateString(), 'c99f-abono2-'.Str::uuid(), null);
    c99_extracto([['numero_guia' => $q['numero'], 'valor' => '139733.82']]);
    $g = c99_cartera($q['numero'], '162840', '23106.18');
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $g->id, 'Anticipo por transferencia previo');
    $s = $pedido($q);
    expect($s->aplicadoTotal)->toBe(227000.0)->and($s->saldo)->toBe(0.0)->and($s->saldoAFavor)->toBe(0.0)
        ->and((float) DB::table('bylopez_va_pagos')->where('id', DB::table('bylopez_lg_99_cartera')->where('id', $g->id)->value('pago_id'))->value('monto'))->toBe(100000.0)
        ->and(app(Panel99Service::class)->diferenciasSinJustificar()['ids'])->toContain((int) $g->id);
});
