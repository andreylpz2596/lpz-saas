<?php

/*
| Proceso hijo de Log23PosventaConcurrenteTest (solo base exclusiva lpz_cf_*). Un proceso PHP REAL, con SU conexion, que registra y
| recibe una devolucion de posventa y escribe el resultado como JSON en la ultima linea.
|
| Barrera: espera mientras exista el archivo `barrera` del padre, para que los dos procesos arranquen a la vez.
*/

use ByLopez\Logistica\DataObjects\SolicitudPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Services\Posventa\RegistrarPosventaService;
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

config(['ventasasesor.cartera.fecha_corte' => '2000-01-01']);

$limite = microtime(true) + 170;

while (file_exists($p['barrera'])) {
    if (microtime(true) > $limite) {
        throw new RuntimeException('Prueba de concurrencia: el padre no libero la barrera.');
    }

    usleep(10_000);
}

try {
    $r = app(RegistrarPosventaService::class)->registrar(Admin::query()->findOrFail($p['actor']), new SolicitudPosventa(
        customerId: (int) $p['cliente'], tipo: Posventa::TIPO_DEVOLUCION, categoria: 'devolucion_comercial', canal: Posventa::CANAL_MOSTRADOR,
        lineas: [(int) $p['item'] => (int) $p['unidades']], motivo: 'Concurrencia de prueba', idempotencyKey: $p['clave'], recibirAhora: true,
    ));

    echo json_encode(['ok' => true, 'id' => (int) $r->posventa->id, 'estado' => $r->posventa->estado->value, 'ya_existia' => $r->yaExistia])."\n";
} catch (OperacionLogisticaInvalidaException $e) {
    echo json_encode(['ok' => false, 'codigo' => $e->codigo])."\n";
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'codigo' => 'excepcion', 'tipo' => $e::class, 'mensaje' => mb_substr($e->getMessage(), 0, 300)])."\n";
}
