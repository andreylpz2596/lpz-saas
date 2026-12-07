<?php

use ByLopez\Logistica\Services\Despachos\DisposicionCobroService;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

require_once __DIR__.'/../../../Logistica/tests/helpersDespacho.php';

/*
| E1 «Entregar con pago en validacion» con procesos PHP REALES (cada uno con su conexion). Solo la base de pruebas (la guarda de
| Tests\TestCase tambien se aplica en cada hijo).
|
| Ejecutar:  vendor/bin/pest packages/ByLopez/VentasAsesor/tests/Concurrencia/EntregaPagoValidacionConcurrenteTest.php
|
| - Sin DatabaseTransactions: los fixtures se CONFIRMAN y se borran por id al terminar.
| - Entrelazado determinista: el primero se retiene DENTRO de su transaccion; el padre espera a ver al segundo en LOCK WAIT antes de soltarlo.
| - Pedido de recogida de 4 unidades por 100.000 con un pago de 100.000 reportado (sin revisar).
*/

abstract class EpvConcurrenciaTestCase extends TestCase
{
    public function beginDatabaseTransaction() {}
}

uses(EpvConcurrenciaTestCase::class)->group('concurrencia');

beforeEach(function () {
    pagb_corte('2000-01-01');
    $this->prefijo = sys_get_temp_dir().DIRECTORY_SEPARATOR.'epv_'.substr(uniqid(), -8);
    $this->procesos = [];
    $this->pedidos = [];
    $this->extras = ['productos' => [], 'clientes' => [], 'admins' => [], 'roles' => [], 'pagos' => []];
    $this->bodega = log2_bodega();
    $this->admin = f03b_admin('all');

    foreach ([$this->bodega, $this->admin] as $a) {
        $this->extras['admins'][] = (int) $a->id;
        $this->extras['roles'][] = (int) $a->role_id;
    }
});

afterEach(function () {
    foreach ($this->procesos as $proceso) {
        if ($proceso->isRunning()) {
            $proceso->stop(0);
        }
    }

    try {
        epv_limpiar($this->pedidos, $this->extras);
    } finally {
        foreach (glob($this->prefijo.'*') ?: [] as $archivo) {
            @unlink($archivo);
        }
    }
});

/** Borra SOLO los fixtures de la prueba (por identificador), en cualquier tabla que los referencie. */
function epv_limpiar(array $pedidos, array $extras): void
{
    DB::statement('SET FOREIGN_KEY_CHECKS=0');

    try {
        $porColumna = function (string $columna, array $ids) {
            if ($ids === []) {
                return;
            }

            foreach (DB::select('select table_name as t from information_schema.columns where table_schema = database() and column_name = ?', [$columna]) as $f) {
                DB::table($f->t)->whereIn($columna, $ids)->delete();
            }
        };

        $envios = $pedidos ? DB::table('shipments')->whereIn('order_id', $pedidos)->pluck('id')->all() : [];
        $entregas = $pedidos ? DB::table('bylopez_lg_entregas')->whereIn('order_id', $pedidos)->pluck('id')->all() : [];
        $facturas = $pedidos ? DB::table('invoices')->whereIn('order_id', $pedidos)->pluck('id')->all() : [];
        $items = $pedidos ? DB::table('order_items')->whereIn('order_id', $pedidos)->pluck('id')->all() : [];

        $porColumna('entrega_id', $entregas);
        $porColumna('pago_id', $extras['pagos']);
        $porColumna('shipment_id', $envios);
        $porColumna('invoice_id', $facturas);
        $porColumna('order_item_id', $items);
        $porColumna('order_id', $pedidos);
        $porColumna('product_id', $extras['productos']);
        $porColumna('customer_id', $extras['clientes']);
        DB::table('bylopez_va_pagos')->whereIn('id', $extras['pagos'])->delete();
        DB::table('products')->whereIn('id', $extras['productos'])->delete();
        DB::table('customers')->whereIn('id', $extras['clientes'])->delete();
        DB::table('orders')->whereIn('id', $pedidos)->delete();
        DB::table('admins')->whereIn('id', $extras['admins'])->delete();
        DB::table('roles')->whereIn('id', $extras['roles'])->delete();
    } finally {
        DB::statement('SET FOREIGN_KEY_CHECKS=1');
    }
}

/** Pedido de recogida (4 × 25.000), 4 reservadas, 20 fisicas, factura y un pago de 100.000 reportado; CONFIRMADO para los hijos. */
function epv_pedido($test): array
{
    $e = log2_pedido(4, ['envio' => 'pickup', 'pago' => 'moneytransfer', 'total' => 100000.0, 'stock' => 20]);
    $e['item']->update(['price' => 25000, 'base_price' => 25000, 'total' => 100000, 'base_total' => 100000, 'base_discount_amount' => 0, 'base_tax_amount' => 0]);
    pagb_factura($e['pedido']);
    $e['pago'] = app(RegistrarPagoService::class)->registrar($test->admin, (int) $e['pedido']->id, [
        'monto' => '100000', 'medio_cobro' => 'efectivo', 'fecha_pago' => now()->toDateString(),
    ], 'epv-pago-'.Str::uuid())->pagoId;

    $test->pedidos[] = (int) $e['pedido']->id;
    $test->extras['productos'][] = (int) $e['item']->product_id;
    $test->extras['clientes'][] = (int) $e['pedido']->customer_id;
    $test->extras['pagos'][] = (int) $e['pago'];

    return $e;
}

function epv_vista(array $e): array
{
    return app(DisposicionCobroService::class)->situacion((int) $e['pedido']->id)['pago'];
}

function epv_estado(array $e): array
{
    $id = (int) $e['pedido']->id;
    $s = app(CarteraConsultaService::class)->saldosDePedidos([$id], true)[$id];

    return [
        'envios' => DB::table('shipments')->where('order_id', $id)->count(),
        'entregas' => DB::table('bylopez_lg_entregas')->where('order_id', $id)->count(),
        'decisiones' => DB::table('bylopez_lg_disposiciones_cobro')->where('order_id', $id)->count(),
        'qty_shipped' => (int) DB::table('order_items')->where('id', $e['item']->id)->value('qty_shipped'),
        'pago' => DB::table('bylopez_va_pagos')->where('id', $e['pago'])->value('estado'),
        'saldo' => round((float) $s->saldo, 2),
        'sin_revisar' => round((float) $s->sinRevisar, 2),
    ];
}

function epv_lanzar($test, array $parametros): Process
{
    $proceso = new Process([PHP_BINARY, __DIR__.'/proceso_entrega_pev.php', base64_encode(json_encode($parametros))], base_path(), ['APP_ENV' => 'testing'], null, 180);
    $proceso->start();
    $test->procesos[] = $proceso;

    return $proceso;
}

function epv_resultado(Process $proceso): array
{
    $proceso->wait();
    $lineas = array_values(array_filter(explode("\n", trim($proceso->getOutput()))));
    $json = json_decode((string) end($lineas), true);

    if (! is_array($json)) {
        throw new RuntimeException('El proceso hijo no devolvio JSON. Salida: '.$proceso->getOutput().' Error: '.$proceso->getErrorOutput());
    }

    // Evidencia: las consultas de cada hijo quedan en storage/logs/concurrencia (la prueba compara sin ellas).
    $dir = storage_path('logs/concurrencia');
    @mkdir($dir, 0777, true);
    file_put_contents($dir.DIRECTORY_SEPARATOR.'EPV_'.date('Ymd_His').'_'.substr(uniqid(), -5).'.json', json_encode($json, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
    unset($json['consultas']);

    return $json;
}

function epv_esperar(callable $condicion, string $que, int $segundos = 150): void
{
    $limite = microtime(true) + $segundos;

    while (! $condicion()) {
        if (microtime(true) > $limite) {
            throw new RuntimeException("Tiempo agotado esperando: {$que}.");
        }

        usleep(50_000);
    }
}

function epv_enEspera(string $archivoCid): bool
{
    $cid = is_file($archivoCid) ? (int) file_get_contents($archivoCid) : 0;

    if ($cid <= 0) {
        return false;
    }

    return DB::table('information_schema.INNODB_TRX')->where('trx_mysql_thread_id', $cid)->where('trx_state', 'LOCK WAIT')->exists()
        || DB::table('information_schema.PROCESSLIST')->where('id', $cid)->where('time', '>=', 2)->where('info', 'like', '%for update%')->exists();
}

/** El primero se retiene dentro de su transaccion; el segundo debe ESPERAR el bloqueo y releer. */
function epv_entrelazar($test, array $primero, string $retenerTras, array $segundo): array
{
    $senal = $test->prefijo.'_s';
    $retener = $test->prefijo.'_r';
    $cid = $test->prefijo.'_cid2';
    touch($retener);

    $p1 = epv_lanzar($test, $primero + ['retener_tras' => $retenerTras, 'senal' => $senal, 'retener' => $retener]);
    epv_esperar(fn () => file_exists($senal) || ! $p1->isRunning(), 'que el primero llegue a su punto de retencion');
    expect($p1->isRunning())->toBeTrue('el primero termino antes de retenerse: '.$p1->getOutput().$p1->getErrorOutput());

    $p2 = epv_lanzar($test, $segundo + ['cid' => $cid]);
    epv_esperar(fn () => epv_enEspera($cid) || ! $p2->isRunning(), 'que el segundo quede esperando el bloqueo');
    $esperaba = epv_enEspera($cid);
    unlink($retener);

    return [epv_resultado($p1), epv_resultado($p2), $esperaba];
}

function epv_entrega($test, array $e, array $vista, string $clave): array
{
    return ['modo' => 'entregar', 'order_id' => $e['pedido']->id, 'admin_id' => $test->bodega->id, 'clave' => $clave, 'vista' => $vista];
}

test('EPV-1 dos personas entregan el mismo pedido a la vez: un solo Shipment, una sola decision; la segunda ve que ya salio', function () {
    $e = epv_pedido($this);
    $vista = epv_vista($e);

    [$r1, $r2, $esperaba] = epv_entrelazar($this, epv_entrega($this, $e, $vista, 'epv-a-'.Str::uuid()), 'insert into `shipments`', epv_entrega($this, $e, $vista, 'epv-b-'.Str::uuid()));
    $final = epv_estado($e);

    expect($esperaba)->toBeTrue('la segunda entrega debia esperar el bloqueo del pedido')
        ->and($r1['ok'])->toBeTrue()
        ->and($r2['ok'])->toBeFalse()->and($r2['clase'])->toBe('rechazo')
        ->and($final)->toMatchArray(['envios' => 1, 'entregas' => 1, 'decisiones' => 1, 'qty_shipped' => 4, 'pago' => 'sin_revisar']);
});

test('EPV-2 Cartera confirma el pago mientras Bodega entrega: la confirmacion espera; final coherente (entregado, confirmado, una decision)', function () {
    $e = epv_pedido($this);
    $confirmar = ['modo' => 'confirmar', 'pago_id' => $e['pago'], 'admin_id' => $this->admin->id];

    [$r1, $r2, $esperaba] = epv_entrelazar($this, epv_entrega($this, $e, epv_vista($e), 'epv-c-'.Str::uuid()), 'insert into `shipments`', $confirmar);
    $final = epv_estado($e);

    expect($esperaba)->toBeTrue('la confirmacion debia esperar el bloqueo del pedido')
        ->and($r1['ok'])->toBeTrue()->and($r2['ok'])->toBeTrue()->and($r2['estado'])->toBe('confirmado')
        ->and($final)->toMatchArray(['envios' => 1, 'decisiones' => 1, 'pago' => 'confirmado', 'saldo' => 0.0, 'sin_revisar' => 0.0]);
});

test('EPV-3 Cartera rechaza el pago mientras Bodega entrega: el rechazo ESPERA el bloqueo del pedido (no se cruzan); queda la incidencia', function () {
    $e = epv_pedido($this);
    $rechazar = ['modo' => 'rechazar', 'pago_id' => $e['pago'], 'admin_id' => $this->admin->id];

    [$r1, $r2, $esperaba] = epv_entrelazar($this, epv_entrega($this, $e, epv_vista($e), 'epv-d-'.Str::uuid()), 'insert into `shipments`', $rechazar);
    $final = epv_estado($e);

    expect($esperaba)->toBeTrue('el rechazo debia esperar el bloqueo del pedido (coordinacion de RechazarPagoService)')
        ->and($r1['ok'])->toBeTrue()->and($r2['ok'])->toBeTrue()->and($r2['estado'])->toBe('rechazado')
        // Entregado con la foto correcta del momento; despues el rechazo devuelve el saldo (incidencia derivada en Cartera).
        ->and($final)->toMatchArray(['envios' => 1, 'decisiones' => 1, 'pago' => 'rechazado', 'saldo' => 100000.0, 'sin_revisar' => 0.0]);
});

test('EPV-4 el rechazo llega primero y retiene el pedido: la entrega espera, relee y NO sale con la foto vieja', function () {
    $e = epv_pedido($this);
    $vista = epv_vista($e);
    $rechazar = ['modo' => 'rechazar', 'pago_id' => $e['pago'], 'admin_id' => $this->admin->id];

    [$r1, $r2, $esperaba] = epv_entrelazar($this, $rechazar, 'insert into `bylopez_va_pagos_eventos`', epv_entrega($this, $e, $vista, 'epv-e-'.Str::uuid()));
    $final = epv_estado($e);

    expect($esperaba)->toBeTrue('la entrega debia esperar el bloqueo del pedido')
        ->and($r1['ok'])->toBeTrue()->and($r1['estado'])->toBe('rechazado')
        ->and($r2['ok'])->toBeFalse()->and($r2['codigo'])->toBe('situacion_pago_cambio')
        ->and($final)->toMatchArray(['envios' => 0, 'entregas' => 0, 'decisiones' => 0, 'pago' => 'rechazado', 'saldo' => 100000.0]);
});
