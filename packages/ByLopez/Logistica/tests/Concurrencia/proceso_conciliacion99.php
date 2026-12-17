<?php

/*
| Proceso hijo de Log28Conciliacion99ConcurrenteTest (solo base exclusiva lpz_cf_*). Un proceso PHP REAL, con SU conexion, que ejecuta UNA
| operacion de la conciliacion 99 y escribe el resultado como JSON en la ultima linea.
|
| Barrera: espera mientras exista el archivo `barrera` del padre, para que los procesos arranquen a la vez.
*/

use ByLopez\Logistica\Contracts\GestionaCobroPedido;
use ByLopez\Logistica\Services\Conciliacion99\Clasificador99;
use ByLopez\Logistica\Services\Conciliacion99\Conciliacion99Exception;
use ByLopez\Logistica\Services\Conciliacion99\Fuentes99;
use ByLopez\Logistica\Services\Conciliacion99\Propuestas99Service;
use ByLopez\Logistica\Services\Conciliacion99\Retiros99Service;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;
use Webkul\User\Models\Admin;

$raiz = dirname(__DIR__, 5);

require $raiz.'/vendor/autoload.php';

$app = require $raiz.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$conexion = config('database.connections.'.config('database.default'));
TestCase::verificarConexionDePruebas((string) DB::selectOne('SELECT DATABASE() AS base')->base, (string) ($conexion['host'] ?? ''));

$p = json_decode(base64_decode($argv[1] ?? ''), true, 512, JSON_THROW_ON_ERROR);
config($p['config'] ?? []);

$limite = microtime(true) + 170;

while (file_exists($p['barrera'])) {
    if (microtime(true) > $limite) {
        throw new RuntimeException('Prueba de concurrencia: el padre no libero la barrera.');
    }

    usleep(5_000);
}

/** El mismo archivo aplicado como lo hace la extension del cargue (Fuente99Extension::aplicar): Fuentes99::enTransaccionDeFila por fila. */
function c99k_aplicar_archivo(array $p): array
{
    $f = app(Fuentes99::class);
    $estados = [];

    foreach (['extracto' => 'analizarExtracto', 'cartera' => 'analizarCartera', 'retiros' => 'analizarRetiros'] as $fuente => $analizar) {
        $filas = $p['archivo'][$fuente] ?? [];

        if ($filas === []) {
            continue;
        }

        $analisis = $fuente === 'cartera' ? $f->analizarCartera($filas) : $f->{$analizar}($filas, (string) $p['config']['logistica.conciliacion_99.sucursal']);

        foreach ($analisis as $i => $d) {
            $fila = (object) ($d + $filas[$i] + ['cg_fila_origen' => $i]);

            try {
                $estados[] = $fuente.':'.$f->enTransaccionDeFila(function () use ($f, $fuente, $fila, $p) {
                    return match ($fuente) {
                        'extracto' => $f->registrarMovimiento($fila, (int) $p['carga']),
                        'cartera' => (function () use ($f, $fila, $p) {
                            $r = $f->registrarCartera($fila, (int) $p['carga']);
                            app(Clasificador99::class)->clasificar($r['id']);

                            return $r['estado'];
                        })(),
                        'retiros' => $f->registrarRetiro($fila, (int) $p['carga'])['estado'],
                    };
                });
            } catch (Throwable $e) {
                // Como la extension: la fila queda rechazada con ERROR_BD, sin efectos.
                $estados[] = $fuente.':error:'.class_basename($e).':'.mb_substr($e->getMessage(), 0, 160);
            }
        }
    }

    return ['estados' => $estados];
}

try {
    $actor = Admin::query()->findOrFail((int) $p['actor']);

    $r = match ($p['accion']) {
        'aprobar' => ['pago' => (int) (app(Propuestas99Service::class)->aprobar($actor, (int) $p['cartera'], 'Concurrencia de prueba')['pago_id'] ?? 0)],
        'distribuir' => (array) app(Retiros99Service::class)->distribuir($actor, (int) $p['retiro'], $p['movimientos'], ['importe' => $p['importe']]),
        'reversar_recepcion' => (array) app(Retiros99Service::class)->reversarRecepcion($actor, (int) $p['retiro'], 'Concurrencia de prueba'),
        'reversar_distribucion' => (array) app(Retiros99Service::class)->reversarDistribucion($actor, (int) $p['distribucion'], 'Concurrencia de prueba'),
        'cobro_manual' => (array) app(GestionaCobroPedido::class)->cobrar($actor, (int) $p['pedido'], (string) $p['importe'], 'efectivo', null, now()->toDateString(), (string) $p['clave']),
        'archivo' => c99k_aplicar_archivo($p),
    };

    echo json_encode(['ok' => true, 'r' => $r], JSON_PARTIAL_OUTPUT_ON_ERROR)."\n";
} catch (Conciliacion99Exception $e) {
    echo json_encode(['ok' => false, 'codigo' => $e->codigo])."\n";
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'codigo' => property_exists($e, 'codigo') ? (string) $e->codigo : 'excepcion', 'tipo' => $e::class, 'mensaje' => mb_substr($e->getMessage(), 0, 300)])."\n";
}
