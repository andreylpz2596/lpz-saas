<?php

use ByLopez\Cargues\Support\Prueba99\Escenarios99;
use ByLopez\Logistica\Services\Conciliacion99\Clasificador99;
use ByLopez\Logistica\Services\Conciliacion99\Cortes99Service;
use ByLopez\Logistica\Services\Conciliacion99\Diferencias99Service;
use ByLopez\Logistica\Services\Conciliacion99\Fuentes99;
use ByLopez\Logistica\Services\Conciliacion99\Panel99Service;
use ByLopez\Logistica\Services\Conciliacion99\Propuestas99Service;
use ByLopez\Logistica\Services\Conciliacion99\Retiros99Service;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Comisiones\ElegibilidadComisionService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';
require_once __DIR__.'/../helpersDomicilios.php';
require_once __DIR__.'/../helpersConciliacion99.php';

uses(TestCase::class);

/*
| Escenarios A–J de la conciliación 99 Envíos (Cargues doc 21 §13) con las MISMAS filas que reciben los Excel de pruebas
| (Escenarios99::construir) y los servicios reales: cartera/extracto/retiros como los deja el cargue, aprobación, Morosos, custodia,
| justificación, recepción bancaria con comprobante, distribución, comisión del retiro, comisiones de venta, corte y reversos después del
| cierre. Cada afirmación de la matriz que se entrega a Camilo está comprobada aquí.
*/

/** Carga las filas como el motor: cartera (y clasificación), extracto (y reclasificación de lo tocado) y retiros (con su salida). */
function c99e_cargar(array $x): void
{
    $f = app(Fuentes99::class);
    $fila = fn (array $encabezados, array $valores, array $campos) => array_combine($campos, $valores);
    $cartera = $extracto = $retiros = [];

    foreach ($x['cartera'] as $i => $v) {
        $cartera[$i + 1] = $fila([], $v, ['sucursal', 'numero_guia', 'valor_comercial', 'flete', 'consignado', 'fecha_consignacion', 'estado_envio', 'estado_pago']);
    }

    foreach ($x['extracto'] as $i => $v) {
        $extracto[$i + 1] = $fila([], $v, ['fecha', 'tipo', 'concepto', 'numero_guia', 'valor', 'sucursal']);
    }

    foreach ($x['retiros'] as $i => $v) {
        $retiros[$i + 1] = $fila([], $v, ['fecha_solicitud', 'valor_solicitado', 'estado', 'id_externo', 'fecha_proceso', 'comision', 'neto', 'referencia', 'cuenta', 'sucursal']);
    }

    foreach ($f->analizarCartera($cartera) as $i => $d) {
        expect($d['bloqueo_codigo'])->toBeNull();
        app(Clasificador99::class)->clasificar($f->registrarCartera((object) ($d + $cartera[$i] + ['cg_fila_origen' => $i]), 0)['id']);
    }

    $guias = [];

    foreach ($f->analizarExtracto($extracto, null) as $i => $d) {
        expect($d['bloqueo_codigo'])->toBeNull();
        $f->registrarMovimiento((object) ($d + $extracto[$i] + ['cg_fila_origen' => $i]), 0);
        $guias[] = $d['guia_norm'];
    }

    foreach (DB::table('bylopez_lg_99_cartera')->whereIn('numero_guia', array_filter($guias))->where('propuesta_estado', '<>', 'aprobada')->pluck('id') as $id) {
        app(Clasificador99::class)->clasificar((int) $id);
    }

    foreach ($f->analizarRetiros($retiros, null) as $i => $d) {
        expect($d['bloqueo_codigo'])->toBeNull();
        $f->registrarRetiro((object) ($d + $retiros[$i] + ['cg_fila_origen' => $i]), 0);
    }
}

test('C99-E01 escenarios A–J: clasificación, Morosos, custodia, banco y comisiones de la matriz; el corte cerrado no cambia con reversos posteriores', function () {
    $c = c99_inicio();
    $totales = ['A' => 100000.0, 'B' => 90000.0, 'C' => 43000.0, 'D' => 120000.0, 'F' => 85000.0, 'G' => 80000.0, 'H' => 150000.0, 'I' => 110000.0, 'J' => 95000.0];
    $p = [];

    foreach ($totales as $l => $t) {
        $p[$l] = c99_pedido($c, $t, entregar: $l !== 'F');       // F: la devolución ratificada no tiene entrega
    }

    $momento = Carbon::parse('2026-01-15 12:00:00');                // día sin otros movimientos: el corte es exacto
    $guias = array_map(fn ($q) => ['pedido' => (string) $q['pedido']->id, 'numero' => $q['numero'], 'recaudo' => $q['guia']->recaudo_esperado, 'enviada' => '2026-01-14 09:00:00'], $p);
    $x = Escenarios99::construir($guias, C99_SUCURSAL, $momento, '24099'.random_int(1000000, 9999999), 'C99T'.random_int(100, 999));
    $custodia0 = c99f_custodia($c);
    c99e_cargar($x);

    $fila = fn (string $guia) => DB::table('bylopez_lg_99_cartera')->where('numero_guia', $guia)->orderByDesc('id')->first();
    $retiro = fn (string $codigo) => DB::table('bylopez_lg_99_retiros')->where('id_externo', $x['retiros_det'][$codigo]['id'])->first();
    $saldo = fn (string $l) => c99_saldo($p[$l]);
    $motivosVenta = fn (string $l) => app(ElegibilidadComisionService::class)->dePedido((int) $p[$l]['pedido']->id)['motivos'];

    // ---- 1. Clasificación al cargar (cartera + extracto + retiros) ----
    $clasif = array_map(fn ($l) => $fila($p[$l]['numero'])->clasificacion, array_combine(array_keys($totales), array_keys($totales)));
    expect($clasif)->toBe(['A' => 'conciliable', 'B' => 'conciliable_con_diferencia', 'C' => 'conciliable_con_diferencia', 'D' => 'cobro_insuficiente',
        'F' => 'no_pagado', 'G' => 'sin_acreditacion', 'H' => 'conciliable', 'I' => 'conciliable', 'J' => 'conciliable'])
        ->and($fila($x['e']['guia'])->clasificacion)->toBe('sin_pedido')
        ->and($fila($p['B']['numero'])->diferencia)->toBe('-165.78')->and($fila($p['C']['numero'])->diferencia)->toBe('7124.70')
        ->and($fila($p['D']['numero'])->propuesta_importe)->toBe('100000.00')->and($fila($p['D']['numero'])->diferencia)->toBe('-10000.00')
        ->and(DB::table('bylopez_lg_99_retiros')->whereIn('id_externo', array_column($x['retiros_det'], 'id'))->count())->toBe(6)
        ->and($retiro('R1')->movimiento_id)->not->toBeNull();                            // la salida del extracto quedó ligada al retiro

    // ---- 2. Aprobación (solo administradora; diferencias y cobro parcial exigen motivo; F y G no se pueden aprobar) ----
    $prop = app(Propuestas99Service::class);
    expect(c99_codigo(fn () => $prop->aprobar($c['admin'], (int) $fila($p['B']['numero'])->id)))->toBe('MOTIVO_REQUERIDO')
        ->and(c99_codigo(fn () => $prop->aprobar($c['admin'], (int) $fila($p['F']['numero'])->id, 'x')))->toBe('PROPUESTA_NO_APROBABLE')
        ->and(c99_codigo(fn () => $prop->aprobar($c['admin'], (int) $fila($p['G']['numero'])->id, 'x')))->toBe('PROPUESTA_NO_APROBABLE')
        ->and(c99_codigo(fn () => $prop->aprobar($c['admin'], (int) $fila($x['e']['guia'])->id, 'x')))->toBe('PROPUESTA_NO_APROBABLE');

    foreach (['A', 'B', 'C', 'D', 'H', 'I', 'J'] as $l) {
        $prop->aprobar($c['admin'], (int) $fila($p[$l]['numero'])->id, 'Escenario '.$l.' revisado contra el detalle de 99');
    }

    // Morosos: salen A, B, C, H, I, J; D conserva lo no cobrado; F y G siguen debiendo todo. Sin saldos a favor.
    expect(array_map($saldo, ['A' => 'A', 'B' => 'B', 'C' => 'C', 'D' => 'D', 'F' => 'F', 'G' => 'G', 'H' => 'H', 'I' => 'I', 'J' => 'J']))
        ->toBe(['A' => 0.0, 'B' => 0.0, 'C' => 0.0, 'D' => 20000.0, 'F' => 85000.0, 'G' => 80000.0, 'H' => 0.0, 'I' => 0.0, 'J' => 0.0])
        ->and(app(CarteraConsultaService::class)->saldosDePedidos([(int) $p['C']['pedido']->id])[(int) $p['C']['pedido']->id]->saldoAFavor)->toBe(0.0);

    // Custodia: entra lo aplicado a cada pedido (nunca el acreditado de más ni el de menos). El faltante sin acreditar se muestra aparte.
    $aplicado = 100000 + 90000 + 43000 + 100000 + 150000 + 110000 + 95000;
    $kpi = app(Panel99Service::class)->indicadores();
    expect(round(c99f_custodia($c) - $custodia0, 2))->toBe((float) $aplicado)
        ->and($kpi['en_custodia']['sin_acreditar'])->toBe('10165.78')                        // B 165,78 + D 10.000
        ->and(c99_motivos($p['A']))->toContain('recaudo_en_custodia')
        ->and($motivosVenta('D'))->not->toBe([]);                                             // D con saldo: no elegible

    // ---- 3. Justificación (sin ajustes automáticos: cada diferencia con categoría y motivo) ----
    $dif = app(Diferencias99Service::class);
    $dif->justificar($c['admin'], (int) $fila($p['B']['numero'])->id, ['categoria' => 'flete_descontado_99', 'motivo' => 'Servicio de 99 mayor que el flete cobrado']);
    $dif->justificar($c['admin'], (int) $fila($p['C']['numero'])->id, ['categoria' => 'excedente_cliente', 'motivo' => 'Flete cobrado de más al destinatario']);
    $dif->justificar($c['admin'], (int) $fila($p['D']['numero'])->id, ['categoria' => 'flete_descontado_99', 'motivo' => 'Servicio de 99 sobre el cobro parcial']);
    expect(app(Panel99Service::class)->indicadores()['en_custodia']['sin_acreditar'] ?? '0.00')->toBe('0.00');

    // ---- 4. Recepción bancaria: solo con comprobante y solo de retiros pagados ----
    $ret = app(Retiros99Service::class);
    expect(c99_codigo(fn () => $ret->registrarRecepcion($c['admin'], (int) $retiro('R6')->id, ['valor' => '15000', 'fecha' => '2026-01-15'], c99_comprobante())))->toBe('RETIRO_NO_PAGADO')
        ->and(c99_codigo(fn () => $ret->registrarRecepcion($c['admin'], (int) $retiro('R1')->id, ['valor' => '1', 'fecha' => '2026-01-15'], null)))->toBe('COMPROBANTE_REQUERIDO');
    $banco = 0;

    foreach (['R1', 'R2', 'R3', 'R4', 'R5'] as $r) {
        $neto = $x['retiros_det'][$r]['neto'];
        $ret->registrarRecepcion($c['admin'], (int) $retiro($r)->id, ['valor' => Escenarios99::plano($neto), 'fecha' => '2026-01-15'], c99_comprobante($r.'.pdf'));
        $banco += $neto;
    }

    expect(array_map(fn ($r) => $retiro($r)->estado_conciliacion, ['R1' => 'R1', 'R5' => 'R5']))->toBe(['R1' => 'recibido', 'R5' => 'recibido']);

    // ---- 5. Distribución ----
    $mov = fn (string $l) => c99f_recaudo($p[$l])->id;
    // Lo que la pantalla de distribución ofrece para una guía: sus partidas ABIERTAS (tras un retiro parcial, el resto es una partida nueva).
    // El resto de un retiro parcial es una apertura de la liquidación (sin guía propia): se reconoce por el pedido de sus hojas.
    $abiertas = fn (string $l) => collect($ret->recaudosAbiertos())
        ->filter(fn ($m) => in_array((string) $p[$l]['pedido']->increment_id, array_map('trim', explode(',', (string) $m['pedido'])), true))
        ->pluck('movimiento_id')->values()->all();
    // R1 = A+B+C+D: con las diferencias justificadas, lo pendiente es exactamente lo recibido.
    $r1 = $ret->distribuir($c['admin'], (int) $retiro('R1')->id, [$mov('A'), $mov('B'), $mov('C'), $mov('D')], ['importe' => Escenarios99::plano($x['retiros_det']['R1']['neto'])]);
    expect($r1['sin_distribuir'])->toBe('0.00')->and(c99_motivos($p['A']))->toBe([])->and(c99_motivos($p['B']))->toBe([])
        ->and(c99f_conciliado($p['B']))->toBe([89834.22, 165.78]);                           // efectivo + compensado por la justificación

    // H: retiro parcial → el resto sigue pendiente del intermediario y la comisión de venta sigue bloqueada.
    $ret->distribuir($c['admin'], (int) $retiro('R4')->id, [$mov('H')], ['importe' => Escenarios99::plano($x['retiros_det']['R4']['solicitado'])]);
    expect(c99_motivos($p['H']))->not->toBe([])
        ->and(round((float) DB::table('bylopez_lg_cuenta_movimientos')->whereIn('id', $abiertas('H'))->sum('importe'), 2))->toBe(75000.0);   // el resto, abierto

    // I: dos retiros sobre la misma partida; elegible solo al completar.
    $ret->distribuir($c['admin'], (int) $retiro('R2')->id, [$mov('I')], ['importe' => Escenarios99::plano($x['retiros_det']['R2']['solicitado'])]);
    expect(c99_motivos($p['I']))->not->toBe([]);
    $ret->distribuir($c['admin'], (int) $retiro('R3')->id, $abiertas('I'), ['importe' => Escenarios99::plano($x['retiros_det']['R3']['solicitado'])]);
    expect(c99_motivos($p['I']))->toBe([])->and($abiertas('I'))->toBe([]);                    // nada pendiente tras R3

    // J: retiro con comisión: sin «incluir comisión» el neto no alcanza a liquidar la partida; con ella, efectivo + compensado = R.
    $ret->distribuir($c['admin'], (int) $retiro('R5')->id, [$mov('J')], ['importe' => Escenarios99::plano($x['retiros_det']['R5']['neto']), 'incluir_comision' => true]);
    expect(c99_motivos($p['J']))->toBe([])->and(c99f_conciliado($p['J']))->toBe([92500.0, 2500.0]);

    // Banco = solo lo recibido; custodia = lo que falta de H (y nada de F, G ni E).
    expect(round((float) DB::table('bylopez_lg_99_retiros')->whereIn('id_externo', array_column($x['retiros_det'], 'id'))->sum('recibido_banco'), 2))->toBe(round($banco / 100, 2))
        ->and(round(c99f_custodia($c) - $custodia0, 2))->toBe(75000.0);

    // ---- 6. Corte del día y cierre ----
    $cortes = app(Cortes99Service::class);
    $corte = $cortes->crear($c['admin'], ['sucursal' => C99_SUCURSAL, 'desde' => '2026-01-15', 'hasta' => '2026-01-15', 'saldo_inicial' => '0',
        'disponible_reportado' => Escenarios99::plano($x['corte']['disponible'])]);
    expect((int) round($corte->acreditaciones * 100))->toBe($x['corte']['entradas'])->and((int) round($corte->retiros * 100))->toBe($x['corte']['salidas'])
        ->and($corte->diferencia)->toBe('0.00');
    $cortes->cambiarEstado($c['admin'], (int) $corte->id, 'en_conciliacion');
    $cortes->cambiarEstado($c['admin'], (int) $corte->id, 'conciliado');
    $cortes->cambiarEstado($c['admin'], (int) $corte->id, 'cerrado');
    $cerrado = (array) DB::table('bylopez_lg_99_cortes')->where('id', $corte->id)->first();
    $eventos = DB::table('bylopez_lg_99_corte_eventos')->where('corte_id', $corte->id)->count();

    // ---- 7. Reversos DESPUÉS del cierre: distribución de J, recepción de R5, justificación de B, y un movimiento tardío del mismo día ----
    $liqJ = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $retiro('R5')->id)->value('id');   // id de la distribución (retiro_liquidaciones), no de la liquidación
    $ret->reversarDistribucion($c['admin'], (int) $liqJ, 'Prueba de reverso posterior al cierre');
    $ret->reversarRecepcion($c['admin'], (int) $retiro('R5')->id, 'Prueba de reverso posterior al cierre');
    $difB = DB::table('bylopez_lg_99_diferencias')->where('cartera_id', $fila($p['B']['numero'])->id)->where('estado', 'activa')->value('id');
    $dif->reversar($c['admin'], (int) $difB, 'Prueba de reverso posterior al cierre');
    c99e_cargar(['cartera' => [], 'retiros' => [], 'extracto' => [['15/01/2026, 18:30:00', 'Entrada', 'Ajuste a favor', '', '$1.000,00', C99_SUCURSAL]]]);

    expect((array) DB::table('bylopez_lg_99_cortes')->where('id', $corte->id)->first())->toBe($cerrado)             // ni una columna cambió
        ->and(DB::table('bylopez_lg_99_corte_eventos')->where('corte_id', $corte->id)->count())->toBe($eventos)
        ->and(c99_codigo(fn () => $cortes->recalcular($c['admin'], (int) $corte->id)))->toBe('CORTE_CERRADO')
        ->and(c99_codigo(fn () => $cortes->cambiarEstado($c['admin'], (int) $corte->id, 'en_conciliacion')))->toBe('CORTE_CERRADO');

    // La corrección es un corte NUEVO que reemplaza al cerrado: refleja el movimiento tardío; el cerrado queda como estaba.
    $nuevo = $cortes->crear($c['admin'], ['sucursal' => C99_SUCURSAL, 'desde' => '2026-01-15', 'hasta' => '2026-01-15', 'saldo_inicial' => '0',
        'disponible_reportado' => Escenarios99::plano($x['corte']['disponible']), 'reemplaza_a_id' => $corte->id]);
    expect((int) $nuevo->reemplaza_a_id)->toBe((int) $corte->id)->and($nuevo->diferencia)->toBe('-1000.00')
        ->and((array) DB::table('bylopez_lg_99_cortes')->where('id', $corte->id)->first())->toBe($cerrado);

    // Tras los reversos, J vuelve a custodia (no a Morosos: el cliente pagó) y la diferencia de B vuelve a estar por justificar.
    expect(c99_saldo($p['J']))->toBe(0.0)->and(c99_motivos($p['J']))->not->toBe([])
        ->and(app(Panel99Service::class)->diferenciasSinJustificar()['ids'])->toContain((int) $fila($p['B']['numero'])->id);
});

test('C99-E02 la matriz entregada describe los mismos importes que las filas (sin números escritos a mano)', function () {
    $guias = [];

    foreach (array_keys(Escenarios99::CASOS) as $i => $l) {
        $guias[$l] = ['pedido' => (string) (900 + $i), 'numero' => '24000000'.(1000 + $i), 'recaudo' => 100000 + $i * 1000, 'enviada' => '2026-01-14 09:00:00'];
    }

    $x = Escenarios99::construir($guias, '668099', Carbon::parse('2026-01-15 12:00:00'), '2409900000001', 'C99T');
    $m = collect($x['matriz'])->keyBy(fn ($f) => substr($f[0], 0, 1));

    expect(count($x['matriz']))->toBe(10)->and(count($x['cartera']))->toBe(10)->and(count($x['envios']))->toBe(9)
        ->and(count($x['extracto']))->toBe(8 + 5)                                       // 8 acreditaciones (A–D, E, H–J) + 5 salidas de retiro
        ->and($m['B'][6])->toBe('-$165,78')->and($m['C'][6])->toBe('$7.124,70')->and($m['D'][6])->toBe('-$10.000,00')
        ->and($m['A'][6])->toBe('$0,00')->and($m['G'][6])->toBe('—')->and($m['F'][5])->toBe('$0,00 (devolución)')
        ->and($x['retiros_det']['R5']['neto'])->toBe($x['casos']['J']['acreditado'] - Escenarios99::COMISION_J)
        ->and($x['retiros_det']['R2']['solicitado'] + $x['retiros_det']['R3']['solicitado'])->toBe($x['casos']['I']['acreditado'])
        ->and($x['corte']['disponible'])->toBe($x['corte']['entradas'] - $x['corte']['salidas']);
});
