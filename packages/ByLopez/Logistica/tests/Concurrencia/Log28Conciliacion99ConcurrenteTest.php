<?php

use ByLopez\Logistica\Models\MovimientoCuenta;
use ByLopez\Logistica\Services\Conciliacion99\Retiros99Service;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

require_once __DIR__.'/../helpersDespacho.php';
require_once __DIR__.'/../helpersDomicilios.php';
require_once __DIR__.'/../helpersConciliacion99.php';

/*
| CONCILIACIÓN 99 · CONCURRENCIA con procesos PHP REALES (cada uno con su conexión y su transacción), liberados a la vez por una barrera.
| No es una ejecución secuencial: los dos hijos esperan el mismo archivo-barrera y arrancan en el mismo instante.
|
| Los datos quedan CONFIRMADOS (no hay transacción que deshacer): solo corre en una base DESCARTABLE declarada de forma explícita.
|   DB_DATABASE=lpz_cf_c99conc BASE_DE_PRUEBAS_EXCLUSIVA=lpz_cf_c99conc PRUEBAS_CONCURRENCIA_DB=lpz_cf_c99conc \
|     vendor/bin/pest packages/ByLopez/Logistica/tests/Concurrencia/Log28Conciliacion99ConcurrenteTest.php
|
| Los esperados se calculan aquí (importes del escenario), no con el servicio que se prueba.
*/

abstract class C99ConcurrenciaTestCase extends TestCase
{
    public function beginDatabaseTransaction() {}
}

uses(C99ConcurrenciaTestCase::class)->group('concurrencia');

beforeEach(function () {
    $base = (string) DB::selectOne('SELECT DATABASE() AS b')->b;

    if (getenv('PRUEBAS_CONCURRENCIA_DB') !== $base) {
        $this->markTestSkipped("Concurrencia real: confirma datos. Solo corre en una base descartable declarada (PRUEBAS_CONCURRENCIA_DB={$base}).");
    }

    $this->procesos = [];
    $this->barrera = sys_get_temp_dir().DIRECTORY_SEPARATOR.'c99k_'.substr(uniqid(), -8);
});

afterEach(function () {
    foreach ($this->procesos ?? [] as $proceso) {
        if ($proceso->isRunning()) {
            $proceso->stop(0);
        }
    }

    if (isset($this->barrera)) {
        @unlink($this->barrera);
    }
});

/** Configuración de tiempo de ejecución que el hijo necesita (la de c99_inicio no viaja sola a otro proceso). */
function c99k_config(): array
{
    return [
        'logistica.cuentas.recaudo_desde_cobro_desde' => '2000-01-01',
        'logistica.conciliacion_99.sucursal' => C99_SUCURSAL,
        'ventasasesor.cartera.fecha_corte' => '2000-01-01',
        'cargues.rol_administrador_id' => (int) config('cargues.rol_administrador_id'),
    ];
}

/** Lanza los hijos, espera a que arranquen y los libera A LA VEZ. @return list<array> resultados en el orden dado */
function c99k_simultaneos($test, array ...$ordenes): array
{
    touch($test->barrera);
    $procesos = [];

    foreach ($ordenes as $o) {
        $o += ['barrera' => $test->barrera, 'config' => c99k_config()];
        $proceso = new Process([PHP_BINARY, __DIR__.'/proceso_conciliacion99.php', base64_encode(json_encode($o))], base_path(), ['APP_ENV' => 'testing'], null, 180);
        $proceso->start();
        $test->procesos[] = $proceso;
        $procesos[] = $proceso;
    }

    usleep(3_000_000);      // todos arrancaron (bootstrap de Laravel) y esperan la barrera
    unlink($test->barrera);

    return array_map(function (Process $proceso) {
        $proceso->wait();
        $lineas = array_values(array_filter(explode("\n", trim($proceso->getOutput()))));
        $json = json_decode((string) end($lineas), true);

        if (! is_array($json)) {
            throw new RuntimeException('El proceso hijo no devolvió JSON. Salida: '.$proceso->getOutput().' Error: '.mb_substr($proceso->getErrorOutput(), 0, 800));
        }

        if (getenv('C99K_TRAZA')) {
            fwrite(STDERR, "\nHIJO: ".json_encode(array_intersect_key($json, ['ok' => 1, 'codigo' => 1]))."\n");
        }

        return $json;
    }, $procesos);
}

function c99k_saldo(array $p): object
{
    $s = app(CarteraConsultaService::class)->saldosDePedidos([(int) $p['pedido']->id], true)[(int) $p['pedido']->id];

    return (object) ['saldo' => (float) $s->saldo, 'aplicado' => (float) $s->aplicadoTotal, 'total' => (float) $s->total];
}

/** Efectivo VIVO conciliado del recaudo (las filas de reverso restan). */
function c99k_efectivo_vivo(int $movimientoId): float
{
    return round((float) DB::table('bylopez_lg_conciliaciones_movimiento')->where('movimiento_id', $movimientoId)->sum('efectivo'), 2);
}

test('C99-K01 dos administradores aprueban A LA VEZ la misma propuesta: un solo cobro, un solo recaudo, el otro recibe PROPUESTA_YA_APROBADA', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 90000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '90000']]);
    $fila = c99_cartera($p['numero'], '100000', '10000');
    [$a1, $a2] = [$c['admin'], c99_otro_admin($c)];

    $custodia0 = c99f_custodia($c);
    $r = c99k_simultaneos($this,
        ['accion' => 'aprobar', 'actor' => (int) $a1->id, 'cartera' => (int) $fila->id],
        ['accion' => 'aprobar', 'actor' => (int) $a2->id, 'cartera' => (int) $fila->id],
    );
    $ok = array_values(array_filter($r, fn ($x) => $x['ok']));
    $no = array_values(array_filter($r, fn ($x) => ! $x['ok']));
    $s = c99k_saldo($p);

    expect($ok)->toHaveCount(1)
        ->and($no)->toHaveCount(1)
        ->and($no[0]['codigo'])->toBe('PROPUESTA_YA_APROBADA')
        ->and(DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->value('pago_id'))->toBe($ok[0]['r']['pago'])
        ->and(DB::table('bylopez_va_pagos')->where('id', $ok[0]['r']['pago'])->count())->toBe(1)
        ->and(MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->count())->toBe(1)
        ->and($s->saldo)->toBe(0.0)
        ->and($s->aplicado)->toBe(90000.0)                 // no 180.000
        ->and(c99f_custodia($c))->toBe(round($custodia0 + 90000.0, 2));    // la base descartable acumula corridas: se mide la diferencia
});

test('C99-K02 dos administradores distribuyen A LA VEZ el mismo retiro sobre la misma partida: una sola distribución, la custodia baja una vez', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 70000.0, '70000', '80000', '10000');
    $r = c99f_recibido($c, '70000', '70000');
    $mov = c99f_recaudo($p)->id;
    [$a1, $a2] = [$c['admin'], c99_otro_admin($c)];

    $custodia0 = c99f_custodia($c);
    $res = c99k_simultaneos($this,
        ['accion' => 'distribuir', 'actor' => (int) $a1->id, 'retiro' => (int) $r->id, 'movimientos' => [$mov], 'importe' => '70000'],
        ['accion' => 'distribuir', 'actor' => (int) $a2->id, 'retiro' => (int) $r->id, 'movimientos' => [$mov], 'importe' => '70000'],
    );
    $ok = array_values(array_filter($res, fn ($x) => $x['ok']));
    $no = array_values(array_filter($res, fn ($x) => ! $x['ok']));
    $retiro = DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->first();

    expect($ok)->toHaveCount(1)
        ->and($no)->toHaveCount(1)
        ->and($no[0]['codigo'])->toBeIn(['EXCEDE_RECIBIDO', 'PARTIDAS_NO_DISPONIBLES'])
        ->and(DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r->id)->whereNull('reversada_en')->count())->toBe(1)
        ->and(c99k_efectivo_vivo($mov))->toBe(70000.0)                    // no 140.000
        ->and(c99f_custodia($c))->toBe(round($custodia0 - 70000.0, 2))
        ->and(app(Retiros99Service::class)->disponibleParaDistribuir($retiro))->toBe(0);
});

test('C99-K03 reverso de la RECEPCIÓN a la vez que una distribución del mismo retiro: gana uno; nunca queda distribuido un retiro sin recepción', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 70000.0, '70000', '80000', '10000');
    $r = c99f_recibido($c, '70000', '70000');
    $mov = c99f_recaudo($p)->id;
    [$a1, $a2] = [$c['admin'], c99_otro_admin($c)];

    $custodia0 = c99f_custodia($c);
    [$dist, $rev] = c99k_simultaneos($this,
        ['accion' => 'distribuir', 'actor' => (int) $a1->id, 'retiro' => (int) $r->id, 'movimientos' => [$mov], 'importe' => '70000'],
        ['accion' => 'reversar_recepcion', 'actor' => (int) $a2->id, 'retiro' => (int) $r->id],
    );
    $retiro = DB::table('bylopez_lg_99_retiros')->where('id', $r->id)->first();
    $vivas = DB::table('bylopez_lg_99_retiro_liquidaciones')->where('retiro_id', $r->id)->whereNull('reversada_en')->count();

    expect($dist['ok'] xor $rev['ok'])->toBeTrue();

    if ($dist['ok']) {
        expect($rev['codigo'])->toBe('RETIRO_YA_DISTRIBUIDO')
            ->and($retiro->recibido_banco)->not->toBeNull()
            ->and($vivas)->toBe(1)->and(c99f_custodia($c))->toBe(round($custodia0 - 70000.0, 2))->and(c99k_efectivo_vivo($mov))->toBe(70000.0);
    } else {
        expect($dist['codigo'])->toBe('RETIRO_SIN_RECEPCION')
            ->and($retiro->recibido_banco)->toBeNull()
            ->and($vivas)->toBe(0)->and(c99f_custodia($c))->toBe($custodia0)->and(c99k_efectivo_vivo($mov))->toBe(0.0);
    }

});

test('C99-K04 reverso de una DISTRIBUCIÓN a la vez que otro retiro distribuye la misma partida: la partida nunca queda cubierta dos veces', function () {
    $c = c99_inicio();
    $p = c99f_aprobado($c, 70000.0, '70000', '80000', '10000');
    $mov = c99f_recaudo($p)->id;
    $r1 = c99f_recibido($c, '70000', '70000');
    $d1 = app(Retiros99Service::class)->distribuir($c['admin'], (int) $r1->id, [$mov], ['importe' => '70000']);
    $rl1 = (int) DB::table('bylopez_lg_99_retiro_liquidaciones')->where('liquidacion_id', $d1['liquidacion_id'])->value('id');
    $r2 = c99f_recibido($c, '70000', '70000');
    [$a1, $a2] = [$c['admin'], c99_otro_admin($c)];

    $custodia0 = c99f_custodia($c);
    [$rev, $dist] = c99k_simultaneos($this,
        ['accion' => 'reversar_distribucion', 'actor' => (int) $a1->id, 'distribucion' => $rl1],
        ['accion' => 'distribuir', 'actor' => (int) $a2->id, 'retiro' => (int) $r2->id, 'movimientos' => [$mov], 'importe' => '70000'],
    );

    // El reverso siempre procede (nada posterior usó la partida antes de él). La segunda distribución procede solo si llegó DESPUÉS del reverso.
    expect($rev['ok'])->toBeTrue()
        ->and(c99k_efectivo_vivo($mov))->toBeLessThanOrEqual(70000.0)
        ->and(c99k_efectivo_vivo($mov))->toBe($dist['ok'] ? 70000.0 : 0.0)
        ->and(c99f_custodia($c))->toBe($dist['ok'] ? $custodia0 : round($custodia0 + 70000.0, 2))
        ->and(DB::table('bylopez_lg_99_retiro_liquidaciones')->whereIn('retiro_id', [$r1->id, $r2->id])->whereNull('reversada_en')->count())->toBe($dist['ok'] ? 1 : 0);

    if (! $dist['ok']) {
        expect($dist['codigo'])->toBe('PARTIDAS_NO_DISPONIBLES');
    }
});

test('C99-K05 cobro MANUAL y aprobación de 99 a la vez sobre el mismo pedido: el pedido nunca queda cubierto dos veces', function () {
    $c = c99_inicio();
    $p = c99_pedido($c, 80000.0);
    c99_extracto([['numero_guia' => $p['numero'], 'valor' => '80000']]);
    $fila = c99_cartera($p['numero'], '90000', '10000');
    expect($fila->propuesta_estado)->toBe('pendiente');
    [$a1, $a2] = [$c['admin'], c99_otro_admin($c)];

    [$noventa, $manual] = c99k_simultaneos($this,
        ['accion' => 'aprobar', 'actor' => (int) $a1->id, 'cartera' => (int) $fila->id],
        ['accion' => 'cobro_manual', 'actor' => (int) $a2->id, 'pedido' => (int) $p['pedido']->id, 'importe' => '80000', 'clave' => 'c99k-m-'.Str::uuid()],
    );
    $s = c99k_saldo($p);

    expect($noventa['ok'] xor $manual['ok'])->toBeTrue()
        ->and($s->aplicado)->toBe(80000.0)                 // nunca 160.000
        ->and($s->saldo)->toBe(0.0)
        // Si ganó 99, el dinero queda en custodia de 99 (un recaudo); si ganó el pago manual, 99 no registra nada.
        ->and(MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->count())->toBe($noventa['ok'] ? 1 : 0)
        ->and(DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->value('pago_id') !== null)->toBe($noventa['ok']);

    // Quien pierde recibe un motivo legible, no un error técnico.
    $noventa['ok']
        ? expect($manual['codigo'])->toBe('cobro_rechazado')
        : expect($noventa['codigo'])->toBeIn(['COBRO_RECHAZADO_CARTERA', 'PROPUESTA_NO_APROBABLE']);
});

test('C99-K06 el MISMO archivo aplicado a la vez por dos cargas (extracto + cartera + retiros): sin duplicados, sin errores de base de datos', function () {
    $c = c99_inicio();
    $p1 = c99_pedido($c, 50000.0);
    $p2 = c99_pedido($c, 60000.0);
    $archivo = [
        'extracto' => [
            1 => ['numero_guia' => $p1['numero'], 'valor' => '50000', 'tipo' => 'Entrada', 'concepto' => 'preenvio pagado', 'fecha' => '11/12/2026, 10:13:00'],
            2 => ['numero_guia' => $p2['numero'], 'valor' => '60000', 'tipo' => 'Entrada', 'concepto' => 'preenvio pagado', 'fecha' => '11/12/2026, 10:14:00'],
        ],
        'cartera' => [
            1 => ['sucursal' => C99_SUCURSAL, 'numero_guia' => $p1['numero'], 'valor_comercial' => '60000', 'flete' => '10000', 'consignado' => '0', 'fecha_consignacion' => '2026-12-11', 'estado_pago' => 'pagado'],
            2 => ['sucursal' => C99_SUCURSAL, 'numero_guia' => $p2['numero'], 'valor_comercial' => '70000', 'flete' => '10000', 'consignado' => '0', 'fecha_consignacion' => '2026-12-11', 'estado_pago' => 'pagado'],
        ],
        'retiros' => [1 => ['fecha_solicitud' => '2026-12-12', 'valor_solicitado' => '110000', 'estado' => 'pagado', 'id_externo' => 'K6'.random_int(100000, 999999)]],
    ];
    $guias = [$p1['numero'], $p2['numero']];

    [$a, $b] = c99k_simultaneos($this,
        ['accion' => 'archivo', 'actor' => (int) $c['admin']->id, 'carga' => 990001, 'archivo' => $archivo],
        ['accion' => 'archivo', 'actor' => (int) $c['admin']->id, 'carga' => 990002, 'archivo' => $archivo],
    );
    $estados = array_merge($a['r']['estados'] ?? [], $b['r']['estados'] ?? []);

    expect($a['ok'])->toBeTrue()->and($b['ok'])->toBeTrue()
        ->and(array_values(array_filter($estados, fn ($e) => str_contains($e, ':error:'))))->toBe([])
        ->and(DB::table('bylopez_lg_99_movimientos')->whereIn('numero_guia', $guias)->count())->toBe(2)
        ->and(DB::table('bylopez_lg_99_cartera')->whereIn('numero_guia', $guias)->count())->toBe(2)
        ->and(DB::table('bylopez_lg_99_retiros')->where('id_externo', $archivo['retiros'][1]['id_externo'])->count())->toBe(1)
        // Cada fila la aplicó exactamente UNO de los dos; el otro la vio «sin cambio».
        ->and(count(array_filter($estados, fn ($e) => str_ends_with($e, ':aplicada'))))->toBe(5)
        ->and(count(array_filter($estados, fn ($e) => str_ends_with($e, ':sin_cambio'))))->toBe(5)
        // Cargar el archivo no crea cobros ni movimientos de cuenta: eso solo lo hace un administrador al aprobar.
        ->and(DB::table('bylopez_lg_99_cartera')->whereIn('numero_guia', $guias)->whereNotNull('pago_id')->count())->toBe(0)
        ->and(MovimientoCuenta::query()->whereIn('guia_id', [$p1['guia']->id, $p2['guia']->id])->count())->toBe(0);
});
