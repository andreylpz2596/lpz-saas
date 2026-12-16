<?php

use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Models\MovimientoCuenta;
use ByLopez\Logistica\Services\Conciliacion99\Clasificador99;
use ByLopez\Logistica\Services\Conciliacion99\Conciliacion99Exception;
use ByLopez\Logistica\Services\Conciliacion99\Cortes99Service;
use ByLopez\Logistica\Services\Conciliacion99\Fuentes99;
use ByLopez\Logistica\Services\Conciliacion99\Panel99Service;
use ByLopez\Logistica\Services\Conciliacion99\Propuestas99Service;
use ByLopez\Logistica\Services\Conciliacion99\Retiros99Service;
use ByLopez\Logistica\Services\Conciliacion99\Tolerancias99Service;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';
require_once __DIR__.'/../helpersDomicilios.php';

uses(TestCase::class);

/*
| Conciliación 99 Envíos (Cargues doc 21 §11). Escenarios con el flujo REAL: pedido → despacho → entrega (servicios de Logística) → cartera y
| extracto de 99 (Fuentes99, lo mismo que hacen los cargues) → propuesta → aprobación (cobro por Cartera, custodia C6 en la cuenta de 99) →
| retiro → recepción bancaria con comprobante → distribución (liquidación C6). Base exclusiva lpz_cf_*. Cada guía es de 99 (origen 99envios,
| transportadora efectiva Inter Rapidísimo); la cuenta 99ENVIOS liquida por cuenta corriente.
*/

require_once __DIR__.'/../helpersConciliacion99.php';

test('C99-01/13 entregado con acreditación correcta: propuesta exacta, aprobación = cobro en Cartera + custodia en 99, comisión bloqueada hasta el banco', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '$90.000,00']]);
    $fila = c99_cartera($p['numero'], '105149', '15149');

    expect($fila->clasificacion)->toBe('conciliable')->and($fila->propuesta_estado)->toBe('pendiente')
        ->and($fila->propuesta_importe)->toBe('90000.00')->and($fila->diferencia)->toBe('0.00')->and($fila->flete_cobrado_cliente)->toBe('15149.00')
        ->and(c99_saldo($p))->toBe(90000.0);

    $previa = app(Propuestas99Service::class)->vistaPrevia([(int) $fila->id], true);
    expect($previa['aprobables'])->toBe(1)->and($previa['filas'][0]['saldo_despues'])->toBe('0.00')
        ->and(DB::table('bylopez_va_pagos')->where('guia_id', $p['guia']->id)->count())->toBe(0); // la vista previa no escribe

    $r = app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id);
    $mov = MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->get();

    expect(c99_saldo($p))->toBe(0.0)
        ->and(DB::table('bylopez_va_pagos')->where('id', $r['pago_id'])->value('medio_cobro'))->toBe('contraentrega_recaudo')
        ->and($mov)->toHaveCount(1)->and((int) $mov[0]->transportadora_id)->toBe((int) $c['cuenta']->id)   // custodia en la cuenta de 99, no en Inter
        ->and((float) $mov[0]->importe)->toBe(90000.0)->and($mov[0]->estado->value)->toBe('abierto')
        ->and(c99_motivos($p))->toContain('recaudo_en_custodia')                                           // D6: acreditado ≠ recibido
        ->and(app(Panel99Service::class)->situaciones([(int) $p['pedido']->id])[(int) $p['pedido']->id]['codigo'])->toBe('en_custodia_99')
        ->and(DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->value('propuesta_estado'))->toBe('aprobada');
});

test('C99-02 entregado sin acreditación: sin propuesta; el panel lo cuenta como entregado pendiente de acreditar', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 70000.0);
    $antes = app(Panel99Service::class)->indicadores()['por_acreditar']['n'];
    $fila = c99_cartera($p['numero'], '80000', '10000');

    expect($fila->clasificacion)->toBe('sin_acreditacion')->and($fila->propuesta_estado)->toBe('sin_propuesta')
        ->and($antes)->toBeGreaterThanOrEqual(1)
        ->and(app(Panel99Service::class)->situaciones([(int) $p['pedido']->id])[(int) $p['pedido']->id]['codigo'])->toBe('entregado_por_verificar');

    expect(fn () => app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id))->toThrow(Conciliacion99Exception::class);
    expect(DB::table('bylopez_va_pagos')->where('guia_id', $p['guia']->id)->count())->toBe(0);
});

test('C99-03 diferencia pequeña: fuera de tolerancia cero exige revisión individual; con tolerancia configurada (historial) se aprueba por lote sin ajustar nada', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '89834.22']]);
    $fila = c99_cartera($p['numero'], '105149', '15314.78');

    expect($fila->clasificacion)->toBe('conciliable_con_diferencia')->and($fila->diferencia)->toBe('-165.78')->and((bool) $fila->requiere_revision_individual)->toBeTrue();
    $lote = app(Propuestas99Service::class)->aprobarLote($c['admin'], [(int) $fila->id]);
    expect($lote['aprobadas'])->toBe([])->and($lote['omitidas'])->toHaveCount(1);

    app(Tolerancias99Service::class)->actualizar($c['admin'], '99envios', ['pesos' => '200', 'porcentaje' => '0', 'motivo' => 'Prueba: redondeos de 99']);
    expect(DB::table('bylopez_lg_99_tolerancia_historial')->count())->toBeGreaterThanOrEqual(1);
    app(Clasificador99::class)->clasificar((int) $fila->id);
    expect(DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->value('clasificacion'))->toBe('conciliable');

    $lote = app(Propuestas99Service::class)->aprobarLote($c['admin'], [(int) $fila->id]);
    expect($lote['aprobadas'])->toHaveCount(1)->and(c99_saldo($p))->toBe(0.0)
        // La diferencia no se convierte en ajuste ni en costo: el pedido conserva su valor y el cobro aplicado es el exigible.
        ->and((float) DB::table('orders')->where('id', $p['pedido']->id)->value('grand_total'))->toBe(90000.0)
        ->and(MovimientoCuenta::query()->where('transportadora_id', $c['cuenta']->id)->where('concepto', '<>', 'recaudo')->count())->toBe(0);
});

test('C99-04 diferencia considerable: aprobar exige motivo; nunca por lote', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '60000']]);
    $fila = c99_cartera($p['numero'], '95000', '35000');

    expect($fila->clasificacion)->toBe('conciliable_con_diferencia')->and($fila->diferencia)->toBe('-30000.00');
    expect(fn () => app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id))->toThrow(Conciliacion99Exception::class, 'motivo');
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id, 'Verificado con 99: costo de reexpedición');
    expect(DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->value('motivo_revision'))->toContain('reexpedición');
});

test('C99-05 abono previo: la propuesta es solo el saldo exigible (no se cobra dos veces); el excedente acreditado queda como diferencia a revisar', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 100000.0);
    app(GestionaCobroPedido::class)->cobrar($c['admin'], (int) $p['pedido']->id, '40000', 'efectivo', null, now()->toDateString(), 'c99-abono-'.Str::uuid(), null);
    expect(c99_saldo($p))->toBe(60000.0);

    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '100000']]);
    $fila = c99_cartera($p['numero'], '100000', '0');

    expect($fila->propuesta_importe)->toBe('60000.00')->and($fila->clasificacion)->toBe('conciliable_con_diferencia')->and($fila->diferencia)->toBe('40000.00');
});

test('C99-06 guía sin pedido: se conserva sin vincular, sin propuesta ni efecto en pedidos', function () {
    c99_inicio();
    c99_extracto([['numero_guia' => '240000000001', 'valor' => '50000']]);
    $fila = c99_cartera('240000000001', '60000', '10000');

    expect($fila->clasificacion)->toBe('sin_pedido')->and($fila->order_id)->toBeNull()->and($fila->propuesta_estado)->toBe('sin_propuesta')
        ->and(app(Panel99Service::class)->indicadores()['sin_pedido']['n'])->toBeGreaterThanOrEqual(1);
});

test('C99-07 guía duplicada o acreditación ambigua: incidencia, sin propuesta', function () {
    $c = c99_inicio();
    $a = c99_pedido($c, 50000.0);
    $b = c99_pedido($c, 50000.0);
    DB::table('bylopez_lg_guias')->where('id', $b['guia']->id)->update(['numero_guia' => $a['numero'], 'transportadora_codigo' => $c['jeison']->codigo]);
    c99_extracto([['numero_guia' => $a['numero'], 'valor' => '50000']]);
    expect(c99_cartera($a['numero'], '60000', '10000')->clasificacion)->toBe('guia_ambigua');

    $p = c99_pedido($c, 50000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '50000'], ['numero_guia' => $p['numero'], 'valor' => '50000', 'fecha' => '12/12/2026, 09:00:00']]);
    expect(c99_cartera($p['numero'], '60000', '10000')->clasificacion)->toBe('acreditacion_ambigua');
});

test('C99-08 devolución ratificada sin recepción física: sin cobro ni stock; figura como devolución pendiente', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 45000.0, false);
    $fila = c99_cartera($p['numero'], '55000', '10000', 'devolucion');

    expect($fila->clasificacion)->toBe('devolucion_reportada')->and($fila->propuesta_estado)->toBe('sin_propuesta')
        ->and(app(Panel99Service::class)->indicadores()['intervencion']['n'])->toBeGreaterThanOrEqual(1)
        ->and(app(Panel99Service::class)->situaciones([(int) $p['pedido']->id])[(int) $p['pedido']->id]['codigo'])->toBe('devolucion_pendiente');
});

test('C99-09 retiro parcial: se distribuye solo lo recibido; ni más de lo recibido ni más de lo pendiente; el resto queda sin distribuir', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '90000']]);
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) c99_cartera($p['numero'], '105149', '15149')->id);
    $mov = (int) MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->value('id');

    $retiro = c99_retiro('150000');
    $svc = app(Retiros99Service::class);
    expect(fn () => $svc->distribuir($c['admin'], (int) $retiro->id, [$mov], ['importe' => '50000']))->toThrow(Conciliacion99Exception::class, 'recepción');

    $svc->registrarRecepcion($c['admin'], (int) $retiro->id, ['valor' => '150000', 'fecha' => '2026-12-13', 'referencia_banco' => 'ABONO-1'], c99_comprobante());
    expect(fn () => $svc->distribuir($c['admin'], (int) $retiro->id, [$mov], ['importe' => '200000']))->toThrow(Conciliacion99Exception::class, 'recibido')
        ->and(fn () => $svc->distribuir($c['admin'], (int) $retiro->id, [$mov], ['importe' => '120000']))->toThrow(Conciliacion99Exception::class, 'pendiente');

    $r = $svc->distribuir($c['admin'], (int) $retiro->id, [$mov], ['importe' => '50000']);
    expect($r['distribuido'])->toBe('50000.00')->and($r['sin_distribuir'])->toBe('100000.00')
        ->and(c99_motivos($p))->toContain('recaudo_pendiente_de_conciliar');   // 50.000 de 90.000: la comisión sigue bloqueada
});

test('C99-10/13 retiro conciliado con banco: recepción con comprobante + distribución completa → recaudo conciliado, comisión sin bloqueo por dinero', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '90000']]);
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) c99_cartera($p['numero'], '105149', '15149')->id);
    $mov = (int) MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->value('id');
    $retiro = c99_retiro('90000');
    $svc = app(Retiros99Service::class);

    expect($svc->sugerirFifo((int) $retiro->id)['movimientos'])->toBe([])  // sin recepción no hay nada que distribuir
        ->and(fn () => $svc->registrarRecepcion($c['admin'], (int) $retiro->id, ['valor' => '90000', 'fecha' => '2026-12-13'], null))->toThrow(Conciliacion99Exception::class, 'comprobante');

    $comprobante = c99_comprobante();
    $svc->registrarRecepcion($c['admin'], (int) $retiro->id, ['valor' => '90000', 'fecha' => '2026-12-13'], $comprobante);
    expect($svc->sugerirFifo((int) $retiro->id)['movimientos'])->toContain($mov);
    $svc->distribuir($c['admin'], (int) $retiro->id, [$mov], ['importe' => '90000']);

    expect(MovimientoCuenta::query()->find($mov)->estado->value)->toBe('liquidado')->and(c99_motivos($p))->toBe([])
        ->and(DB::table('bylopez_lg_99_retiros')->where('id', $retiro->id)->value('estado_conciliacion'))->toBe('recibido')
        ->and(app(Panel99Service::class)->situaciones([(int) $p['pedido']->id])[(int) $p['pedido']->id]['codigo'])->toBe('cobrado_99');

    // El mismo comprobante no respalda otro retiro.
    $otro = c99_retiro('90000', '2026-12-14');
    $copia = UploadedFile::fake()->createWithContent('otro.pdf', file_get_contents($comprobante->getRealPath()));
    expect(fn () => $svc->registrarRecepcion($c['admin'], (int) $otro->id, ['valor' => '90000', 'fecha' => '2026-12-14'], $copia))->toThrow(Conciliacion99Exception::class, 'ya respalda');
});

test('C99-11/12 archivo repetido y superpuesto: nada se duplica; dos líneas idénticas del mismo archivo se conservan', function () {
    c99_inicio();
    $antes = DB::table('bylopez_lg_99_movimientos')->count();
    $m1 = ['numero_guia' => '240011110001', 'valor' => '10000'];
    $m2 = ['numero_guia' => '240011110002', 'valor' => '20000'];
    $m3 = ['numero_guia' => '240011110003', 'valor' => '30000'];

    expect(c99_extracto([$m1, $m2]))->toBe(['aplicada', 'aplicada'])
        ->and(c99_extracto([$m1, $m2]))->toBe(['sin_cambio', 'sin_cambio'])
        ->and(c99_extracto([$m2, $m3]))->toBe(['sin_cambio', 'aplicada'])
        ->and(DB::table('bylopez_lg_99_movimientos')->count() - $antes)->toBe(3);

    $retiro = ['concepto' => 'retiro', 'tipo' => 'Salida', 'numero_guia' => null, 'valor' => '5000'];
    expect(c99_extracto([$retiro, $retiro]))->toBe(['aplicada', 'aplicada'])->and(c99_extracto([$retiro, $retiro]))->toBe(['sin_cambio', 'sin_cambio']);

    $fila = c99_cartera('240011110001', '12000', '2000');
    $f = app(Fuentes99::class);
    $datos = ['sucursal' => C99_SUCURSAL, 'numero_guia' => '240011110001', 'valor_comercial' => '12000', 'flete' => '2000', 'consignado' => '0', 'fecha_consignacion' => '2026-12-11', 'estado_pago' => 'pagado'];
    expect($f->analizarCartera([1 => $datos])[1]['fila_plan'])->toBe('sin_cambio')
        ->and(DB::table('bylopez_lg_99_cartera')->where('numero_guia', '240011110001')->count())->toBe(1)->and($fila->id)->toBeInt();
});

test('C99-14 dos administradores aprueban la misma propuesta: un solo cobro', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '90000']]);
    $fila = c99_cartera($p['numero'], '105149', '15149');
    $otro = f03b_admin('all');
    DB::table('admins')->where('id', $otro->id)->update(['role_id' => $c['admin']->role_id]);

    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id);
    expect(fn () => app(Propuestas99Service::class)->aprobar($otro->fresh(), (int) $fila->id))->toThrow(Conciliacion99Exception::class, 'ya fue aprobada')
        ->and(DB::table('bylopez_va_pagos')->where('guia_id', $p['guia']->id)->count())->toBe(1)
        ->and(MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->count())->toBe(1);
});

test('C99-15 corrección por reverso: la recepción bancaria se reversa con motivo (historial); tras distribuir ya no; un corte cerrado no se modifica y se corrige con otro', function () {
    $c = c99_inicio();
    $svc = app(Retiros99Service::class);
    $retiro = c99_retiro('70000', '2026-12-15');
    $svc->registrarRecepcion($c['admin'], (int) $retiro->id, ['valor' => '69000', 'fecha' => '2026-12-15'], c99_comprobante());
    expect(DB::table('bylopez_lg_99_retiros')->where('id', $retiro->id)->value('estado_conciliacion'))->toBe('recibido_con_diferencia');

    expect(fn () => $svc->reversarRecepcion($c['admin'], (int) $retiro->id, ''))->toThrow(Conciliacion99Exception::class, 'motivo');
    $svc->reversarRecepcion($c['admin'], (int) $retiro->id, 'Valor digitado mal');
    expect(DB::table('bylopez_lg_99_retiros')->where('id', $retiro->id)->value('estado_conciliacion'))->toBe('sin_recepcion')
        ->and(DB::table('bylopez_lg_99_retiro_eventos')->where('retiro_id', $retiro->id)->where('tipo', 'recepcion_reversada')->count())->toBe(1);

    // Cortes: saldo inicial con soporte, sumas del extracto, diferencia visible, cierre inmutable, reemplazo y traslado del saldo.
    c99_extracto([['numero_guia' => '240022220001', 'valor' => '100000', 'fecha' => '01/01/2030, 10:00:00'],
        ['concepto' => 'retiro', 'tipo' => 'Salida', 'numero_guia' => null, 'valor' => '30000', 'fecha' => '02/01/2030, 10:00:00']]);
    $cortes = app(Cortes99Service::class);
    $corte = $cortes->crear($c['admin'], ['sucursal' => C99_SUCURSAL, 'desde' => '2030-01-01', 'hasta' => '2030-01-31', 'saldo_inicial' => '10000', 'disponible_reportado' => '80000']);
    expect($corte->acreditaciones)->toBe('100000.00')->and($corte->retiros)->toBe('30000.00')->and($corte->saldo_final_calculado)->toBe('80000.00')->and($corte->diferencia)->toBe('0.00');

    $cortes->cambiarEstado($c['admin'], (int) $corte->id, 'en_conciliacion');
    $cortes->cambiarEstado($c['admin'], (int) $corte->id, 'conciliado');
    $cortes->cambiarEstado($c['admin'], (int) $corte->id, 'cerrado');
    expect(fn () => $cortes->recalcular($c['admin'], (int) $corte->id, ['disponible_reportado' => '1']))->toThrow(Conciliacion99Exception::class, 'cerrado');

    $siguiente = $cortes->crear($c['admin'], ['sucursal' => C99_SUCURSAL, 'desde' => '2030-02-01', 'hasta' => '2030-02-28']);
    expect($siguiente->saldo_inicial_fuente)->toBe('corte_anterior')->and($siguiente->saldo_inicial)->toBe('80000.00');

    $correccion = $cortes->crear($c['admin'], ['sucursal' => C99_SUCURSAL, 'desde' => '2030-01-01', 'hasta' => '2030-01-31', 'saldo_inicial' => '12000', 'disponible_reportado' => '80000', 'reemplaza_a_id' => $corte->id]);
    expect((int) $correccion->reemplaza_a_id)->toBe((int) $corte->id)->and($correccion->diferencia)->toBe('-2000.00')
        ->and(fn () => $cortes->cambiarEstado($c['admin'], (int) $correccion->id, 'conciliado'))->toThrow(Conciliacion99Exception::class)
        ->and(DB::table('bylopez_lg_99_cortes')->where('id', $corte->id)->value('saldo_final_calculado'))->toBe('80000.00');
});

test('C99-16 solo el administrador: sin rol administrador no se aprueba ni se distribuye', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '90000']]);
    $fila = c99_cartera($p['numero'], '105149', '15149');
    $bodega = f03b_admin('custom', C99_PERMISOS);

    expect(fn () => app(Propuestas99Service::class)->aprobar($bodega, (int) $fila->id))->toThrow(Conciliacion99Exception::class, 'Solo el administrador')
        ->and(DB::table('bylopez_va_pagos')->where('guia_id', $p['guia']->id)->count())->toBe(0);
});

test('C99-17 panel HTTP: las seis pestañas y los paneles cargan; sin permiso 401/403; consulta sin rol administrador no ve acciones', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '90000']]);
    $fila = c99_cartera($p['numero'], '105149', '15149');
    $retiro = c99_retiro('90000');
    $corte = app(Cortes99Service::class)->crear($c['admin'], ['sucursal' => C99_SUCURSAL, 'desde' => '2026-12-01', 'hasta' => '2026-12-31']);

    foreach (['resumen', 'guias', 'movimientos', 'retiros', 'cortes', 'diferencias'] as $tab) {
        $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => $tab]))->assertOk()->assertSee('data-tab="'.$tab.'"', false);
    }

    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'guias', 'revisar' => $fila->id]))
        ->assertOk()->assertSee('data-panel="guia"', false)->assertSee('data-aprobar', false)->assertSee('data-saldo-despues', false);
    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'guias', 'previa' => 1, 'ids' => [$fila->id]]))
        ->assertOk()->assertSee('data-lote-total="90000.00"', false);
    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'retiros', 'retiro' => $retiro->id]))
        ->assertOk()->assertSee('data-form-recepcion', false);
    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'cortes', 'corte' => $corte->id]))
        ->assertOk()->assertSee('data-panel="corte"', false);
    $this->actingAs($c['admin'], 'admin')->get(route('admin.logistica.cuentas.index'))->assertOk()->assertSee('data-entrada-c99', false);

    $consulta = f03b_admin('custom', ['logistica', 'logistica.cuentas', 'logistica.cuentas.conciliacion_99']);
    $this->actingAs($consulta, 'admin')->get(route('admin.logistica.conciliacion99.index', ['tab' => 'guias', 'revisar' => $fila->id]))
        ->assertOk()->assertSee('data-aviso="solo-lectura"', false)->assertDontSee('data-aprobar', false);
    $this->actingAs($consulta, 'admin')->post(route('admin.logistica.conciliacion99.aprobar', $fila->id))->assertStatus(401);

    $bodega = f03b_admin('custom', ['logistica', 'logistica.cuentas']);
    $this->actingAs($bodega, 'admin')->get(route('admin.logistica.conciliacion99.index'))->assertStatus(401);
    expect(DB::table('bylopez_va_pagos')->where('guia_id', $p['guia']->id)->count())->toBe(0);
});

test('C99-18 aprobación por HTTP (individual y lote) con mensaje; el lote omite la que tiene diferencia', function () {
    $c = c99_inicio();
    $a = c99_pedido($c, 90000.0);
    $b = c99_pedido($c, 50000.0);
    c99_extracto([['numero_guia' => $a['numero'], 'valor' => '90000'], ['numero_guia' => $b['numero'], 'valor' => '49000']]);
    $fa = c99_cartera($a['numero'], '105149', '15149');
    $fb = c99_cartera($b['numero'], '60000', '10000');

    $this->actingAs($c['admin'], 'admin')->post(route('admin.logistica.conciliacion99.lote'), ['ids' => [$fa->id, $fb->id]])
        ->assertRedirect()->assertSessionHas('success', trans('logistica::conciliacion99.ok.lote', ['a' => 1, 'o' => 1]));
    expect(DB::table('bylopez_lg_99_cartera')->where('id', $fa->id)->value('propuesta_estado'))->toBe('aprobada')
        ->and(DB::table('bylopez_lg_99_cartera')->where('id', $fb->id)->value('propuesta_estado'))->toBe('pendiente');

    $this->actingAs($c['admin'], 'admin')->post(route('admin.logistica.conciliacion99.aprobar', $fb->id), [])->assertSessionHas('error');
    $this->actingAs($c['admin'], 'admin')->post(route('admin.logistica.conciliacion99.aprobar', $fb->id), ['motivo' => 'Costo de 99 verificado'])->assertSessionHas('success');
    expect(c99_saldo($b))->toBe(0.0);
});

test('C99-19 morosos: el cliente con guía de 99 entregada sin acreditación muestra «entregado · por verificar» y su saldo no cambia', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 70000.0);
    c99_cartera($p['numero'], '80000', '10000');

    $this->actingAs($c['admin'], 'admin')->get(route('admin.ventas_asesor.cartera.morosos', ['q' => (string) $p['pedido']->customer_id]))
        ->assertOk()->assertSee('data-situacion-99="entregado_por_verificar"', false);
    expect(c99_saldo($p))->toBe(70000.0);
});
