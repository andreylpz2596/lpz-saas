<?php

/*
| Proceso hijo de EntregaPagoValidacionConcurrenteTest (solo la base de pruebas). Un proceso PHP real, con SU conexion, que ENTREGA en
| bodega con pago en validacion, CONFIRMA o RECHAZA un pago, y escribe el resultado como JSON en la ultima linea.
| Sincronizacion con archivos de senal del padre (mismo criterio que proceso_cancelar_despachar.php): `retener_tras` (gancho de
| prueba con DB::listen: al ejecutar una consulta que contiene ese texto, crea `senal` y espera mientras exista `retener`), `cid`.
*/

function epv_esperarMientrasExista(string $archivo): void
{
    $limite = microtime(true) + 170;

    while (file_exists($archivo)) {
        if (microtime(true) > $limite) {
            throw new RuntimeException('Prueba de concurrencia: el padre no libero '.basename($archivo));
        }

        usleep(20_000);
    }
}

use ByLopez\Logistica\DataObjects\ConfirmacionPagoEnValidacion;
use ByLopez\Logistica\DataObjects\SolicitudRecogida;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\VentasAsesor\Services\Cartera\ConfirmarPagoService;
use ByLopez\VentasAsesor\Services\Cartera\RechazarPagoService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Webkul\User\Models\Admin;

$raiz = dirname(__DIR__, 5);

require $raiz.'/vendor/autoload.php';

$app = require $raiz.'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$conexion = config('database.connections.'.config('database.default'));
TestCase::verificarConexionDePruebas((string) DB::selectOne('SELECT DATABASE() AS base')->base, (string) ($conexion['host'] ?? ''));

$p = json_decode(base64_decode($argv[1] ?? ''), true, 512, JSON_THROW_ON_ERROR);

config(['ventasasesor.cartera.fecha_corte' => '2000-01-01']);

$inicio = microtime(true);
$consultas = [];

DB::listen(function ($q) use (&$consultas, $inicio, $p) {
    static $retenido = false;

    $consultas[] = round((microtime(true) - $inicio) * 1000).'ms '.substr(preg_replace('/\s+/', ' ', $q->sql), 0, 90);

    if (! $retenido && ! empty($p['retener_tras']) && str_contains($q->sql, $p['retener_tras'])) {
        $retenido = true;
        touch($p['senal']);
        epv_esperarMientrasExista($p['retener']);
    }
});

if (! empty($p['cid'])) {
    file_put_contents($p['cid'], (string) DB::selectOne('SELECT CONNECTION_ID() AS id')->id);
}

Mail::fake();

$actor = Admin::query()->findOrFail($p['admin_id']);

try {
    $salida = match ($p['modo']) {
        'entregar' => (function () use ($actor, $p) {
            $v = $p['vista'];
            $r = app(DespachoService::class)->entregarEnBodega($actor, new SolicitudRecogida(
                (int) $p['order_id'], $p['clave'], [], 'Concurrencia',
                new ConfirmacionPagoEnValidacion(true, $v['verificado'], $v['sin_revisar'], $v['saldo']),
            ));

            return ['ok' => true, 'shipment_id' => $r->shipmentId, 'duplicado' => $r->yaExistia];
        })(),
        'confirmar' => ['ok' => true, 'estado' => app(ConfirmarPagoService::class)->confirmar($actor, (int) $p['pago_id'])->estado],
        'rechazar' => ['ok' => true, 'estado' => app(RechazarPagoService::class)->rechazar($actor, (int) $p['pago_id'], 'no_encontrado', 'Prueba de concurrencia')->estado],
    };
} catch (OperacionLogisticaInvalidaException $e) {
    $salida = ['ok' => false, 'clase' => 'rechazo', 'codigo' => $e->codigo, 'detalles' => $e->detalles];
} catch (QueryException $e) {
    $salida = ['ok' => false, 'clase' => 'sql', 'sql_error' => (int) ($e->errorInfo[1] ?? 0), 'mensaje' => substr($e->getMessage(), 0, 200)];
} catch (Throwable $e) {
    $salida = ['ok' => false, 'clase' => get_class($e), 'mensaje' => substr($e->getMessage(), 0, 300)];
}

echo json_encode($salida + ['consultas' => $consultas]), "\n";
