<?php

use ByLopez\Logistica\Models\Posventa;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

require_once __DIR__.'/../helpersPosventa.php';

/*
| POSVENTA · CONCURRENCIA con procesos PHP REALES (cada uno con su conexion). Solo base exclusiva lpz_cf_* (idealmente una DESCARTABLE:
| los datos de la prueba quedan confirmados, no se deshacen con una transaccion).
|
| Ejecutar (base descartable clonada de la de posventa):
|   DB_DATABASE=lpz_cf_posventa_conc BASE_DE_PRUEBAS_EXCLUSIVA=lpz_cf_posventa_conc PRUEBAS_CONCURRENCIA_DB=lpz_cf_posventa_conc \
|     vendor/bin/pest packages/ByLopez/Logistica/tests/Concurrencia
| Sin PRUEBAS_CONCURRENCIA_DB igual al nombre de la base, se OMITE con ese motivo (no falla ni ensucia la base compartida).
|
| - Pedido de 10 unidades entregadas. Dos procesos piden devolver 6 a la vez (12 > 10): el bloqueo de las lineas los serializa y SOLO uno
|   puede quedar; el otro recibe «cantidad excede lo devolvible». El stock sube UNA sola vez.
| - El mismo formulario enviado dos veces a la vez (misma clave, doble clic): una sola posventa y un solo reingreso.
| - Los esperados se calculan aqui (10 − 6 = 4 devolvibles; stock +6), no con el servicio que se prueba.
*/

abstract class PvConcurrenciaTestCase extends TestCase
{
    public function beginDatabaseTransaction() {}
}

uses(PvConcurrenciaTestCase::class)->group('concurrencia');

beforeEach(function () {
    // Confirma datos (sin transacción): en la base COMPARTIDA de la suite dejaba posventas `pvc-…` que otras pruebas veían.
    $base = (string) DB::selectOne('SELECT DATABASE() AS b')->b;

    if (getenv('PRUEBAS_CONCURRENCIA_DB') !== $base) {
        $this->markTestSkipped("Concurrencia real: confirma datos. Solo corre en una base descartable declarada (PRUEBAS_CONCURRENCIA_DB={$base}).");
    }

    $this->procesos = [];
    $this->barrera = sys_get_temp_dir().DIRECTORY_SEPARATOR.'pvc_'.substr(uniqid(), -8);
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

function pvc_lanzar($test, array $p): Process
{
    $p += ['barrera' => $test->barrera];
    $proceso = new Process([PHP_BINARY, __DIR__.'/proceso_posventa.php', base64_encode(json_encode($p))], base_path(), ['APP_ENV' => 'testing'], null, 180);
    $proceso->start();
    $test->procesos[] = $proceso;

    return $proceso;
}

function pvc_resultado(Process $proceso): array
{
    $proceso->wait();
    $lineas = array_values(array_filter(explode("\n", trim($proceso->getOutput()))));
    $json = json_decode((string) end($lineas), true);

    if (! is_array($json)) {
        throw new RuntimeException('El proceso hijo no devolvio JSON. Salida: '.$proceso->getOutput().' Error: '.mb_substr($proceso->getErrorOutput(), 0, 600));
    }

    return $json;
}

test('PV-38 dos usuarios devuelven a la vez las MISMAS prendas (6 + 6 sobre 10 entregadas): solo uno queda, el stock sube una vez y la cartera cuenta una devolucion', function () {
    $e = pv_entregado(qty: 10);
    $actor = f03b_admin('custom', PV_BODEGA);
    $stock = pv_stock($e);
    touch($this->barrera);

    $base = ['actor' => (int) $actor->id, 'cliente' => (int) $e['cliente']->id, 'item' => (int) $e['item']->id, 'unidades' => 6];
    $a = pvc_lanzar($this, $base + ['clave' => 'pvc-a-'.Str::uuid()]);
    $b = pvc_lanzar($this, $base + ['clave' => 'pvc-b-'.Str::uuid()]);
    usleep(2_500_000);      // los dos ya arrancaron y esperan la barrera
    unlink($this->barrera);

    $r = [pvc_resultado($a), pvc_resultado($b)];
    $ok = array_values(array_filter($r, fn ($x) => $x['ok']));
    $no = array_values(array_filter($r, fn ($x) => ! $x['ok']));

    expect($ok)->toHaveCount(1)
        ->and($no)->toHaveCount(1)
        ->and($no[0]['codigo'])->toBe('posventa_cantidad_excede_devolvible')
        ->and(Posventa::query()->where('customer_id', $e['cliente']->id)->count())->toBe(1)
        ->and(pv_stock($e))->toBe($stock + 6)                           // reingreso UNA sola vez
        ->and(pv_cartera($e)->devuelto)->toBe(60000.0)                  // 6 u. a 10.000, no 12
        ->and((int) DB::table('bylopez_lg_posventa_lineas')->where('order_item_id', $e['item']->id)->sum('recibidas'))->toBe(6);
});

test('PV-39 el MISMO formulario enviado dos veces a la vez (doble clic, misma clave): una sola posventa y un solo reingreso', function () {
    $e = pv_entregado(qty: 10);
    $actor = f03b_admin('custom', PV_BODEGA);
    $stock = pv_stock($e);
    $clave = 'pvc-doble-'.Str::uuid();
    touch($this->barrera);

    $base = ['actor' => (int) $actor->id, 'cliente' => (int) $e['cliente']->id, 'item' => (int) $e['item']->id, 'unidades' => 6, 'clave' => $clave];
    $a = pvc_lanzar($this, $base);
    $b = pvc_lanzar($this, $base);
    usleep(2_500_000);
    unlink($this->barrera);

    $r = [pvc_resultado($a), pvc_resultado($b)];

    expect($r[0]['ok'])->toBeTrue()->and($r[1]['ok'])->toBeTrue()
        ->and($r[0]['id'])->toBe($r[1]['id'])
        // Exactamente uno la creo y el otro la reconocio por la clave.
        ->and(count(array_filter($r, fn ($x) => $x['ya_existia'])))->toBe(1)
        ->and(Posventa::query()->where('customer_id', $e['cliente']->id)->count())->toBe(1)
        ->and(pv_stock($e))->toBe($stock + 6)
        ->and(pv_cartera($e)->devuelto)->toBe(60000.0);
});
