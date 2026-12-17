<?php

use ByLopez\Cargues\Models\Carga;
use ByLopez\Cargues\Services\Cargas\CargasService;
use ByLopez\Cargues\Services\Configuracion\ActivarTipoService;
use ByLopez\Cargues\Services\Configuracion\TiposService;
use ByLopez\Cargues\Support\Prueba99\ArchivosEscenarios99;
use ByLopez\Cargues\Support\Prueba99\Escenarios99;
use ByLopez\Cargues\Tests\CarguesTestCase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

require_once __DIR__.'/../helpers.php';
require_once __DIR__.'/../helpersEnvios.php';

uses(CarguesTestCase::class);

/*
| Los 4 Excel de los escenarios 99 (Cargues doc 21 §13) por el MOTOR REAL de Cargues (instancia AISLADA): los mismos archivos que Camilo
| carga a mano en pruebas. Cada columna se reconoce sola (sugerencia única), la validación pasa con la cuenta restringida de VALIDAR y la
| ejecución registra lo esperado: hitos de entrega/devolución, cartera, extracto y retiros. Guías y pedidos SINTÉTICOS (prefijo CGTEST-).
*/

const C99A_CUENTA = 'cg_validar';
const C99A_SP_ENVIOS = 'sp_cg_envios_completos_v3';
const C99A_TABLAS = ['bylopez_lg_99_retiro_liquidaciones', 'bylopez_lg_99_retiro_eventos', 'bylopez_lg_99_retiros', 'bylopez_lg_99_diferencias',
    'bylopez_lg_99_corte_eventos', 'bylopez_lg_99_cortes', 'bylopez_lg_99_vinculos', 'bylopez_lg_99_movimientos', 'bylopez_lg_99_cartera'];

beforeEach(function () {
    cg_limpiar();
    c99a_limpiar();
    $c = cg_conn();
    $c->unprepared('DROP USER IF EXISTS `'.C99A_CUENTA.'`@`127.0.0.1`');
    $c->unprepared('CREATE USER `'.C99A_CUENTA."`@`127.0.0.1` IDENTIFIED BY 'cg_validar_pw'");
    config([
        'cargues.cola.conexion' => 'sync',
        'cargues.conexiones_autorizadas' => ['cargues_tipo_prueba', 'mysql'],
        'cargues.validar.exigir_cuenta_restringida' => true,
        'cargues.validar.conceder_al_activar' => true,
        'cargues.validar.cuentas.mysql' => ['usuario' => C99A_CUENTA, 'clave' => 'cg_validar_pw'],
        'logistica.conciliacion_99.sucursal' => '668099',
    ]);
    ce_mapeo('1', 'INTER_RAPIDISIMO');
});

afterEach(function () {
    cg_limpiar();
    c99a_limpiar();
    cg_conn()->unprepared('DROP USER IF EXISTS `'.C99A_CUENTA.'`@`127.0.0.1`');
});

/** Base AISLADA y exclusiva de Cargues: las tablas 99 solo tienen lo de estas pruebas (la tolerancia sembrada no se toca). */
function c99a_limpiar(): void
{
    DB::statement('SET FOREIGN_KEY_CHECKS = 0');

    foreach (C99A_TABLAS as $t) {
        DB::table($t)->delete();
    }

    DB::statement('SET FOREIGN_KEY_CHECKS = 1');
    $ordenes = DB::table('orders')->where('increment_id', 'like', CE_PREFIJO.'%')->pluck('id');
    $envios = DB::table('shipments')->whereIn('order_id', $ordenes)->pluck('id');
    DB::table('bylopez_lg_entrega_items')->whereIn('entrega_id', DB::table('bylopez_lg_entregas')->whereIn('shipment_id', $envios)->pluck('id'))->delete();
    DB::table('bylopez_lg_entregas')->whereIn('shipment_id', $envios)->delete();
    DB::table('bylopez_lg_validaciones_entrega')->whereIn('shipment_id', $envios)->delete();
    DB::table('bylopez_lg_retorno_items')->whereIn('retorno_id', DB::table('bylopez_lg_retornos')->whereIn('shipment_id', $envios)->pluck('id'))->delete();
    DB::table('bylopez_lg_retornos')->whereIn('shipment_id', $envios)->delete();
    DB::table('bylopez_va_comision_reevaluaciones')->whereIn('order_id', $ordenes)->delete();
    DB::table('shipment_items')->whereIn('shipment_id', $envios)->delete();
    DB::table('order_items')->whereIn('order_id', $ordenes)->delete();
    ce_limpiar();
    DB::unprepared('DROP PROCEDURE IF EXISTS '.C99A_SP_ENVIOS);

    // Los tipos de estas pruebas usan la conexión principal: sus intermedias y procedimientos viven en la base aislada.
    foreach (['bylopez_cgi_99_cartera', 'bylopez_cgi_99_extracto', 'bylopez_cgi_99_retiros', 'bylopez_cgi_envios_completos'] as $t) {
        DB::statement('DROP TABLE IF EXISTS `'.$t.'`');
    }

    foreach (['sp_cg_99_cartera_v1', 'sp_cg_99_extracto_v1', 'sp_cg_99_retiros_v1'] as $sp) {
        DB::unprepared('DROP PROCEDURE IF EXISTS '.$sp);
    }
}

/** Pedido + envío DESPACHADO hace 2 días (1 línea) + guía 99 Envíos / Inter Rapidísimo con su recaudo. */
function c99a_envio(string $numero, float $recaudo): array
{
    $guia = ce_guia($numero, 'INTER_RAPIDISIMO', $recaudo);
    $g = DB::table('bylopez_lg_guias')->find($guia);
    $hace = now()->subDays(2);
    DB::table('orders')->where('id', $g->order_id)->update(['status' => 'processing', 'created_at' => $hace->copy()->subHour()]);
    DB::table('shipments')->where('id', $g->shipment_id)->update(['carrier_code' => 'INTER_RAPIDISIMO', 'track_number' => $numero, 'total_qty' => 1, 'created_at' => $hace, 'updated_at' => $hace]);
    $linea = DB::table('order_items')->insertGetId(['order_id' => $g->order_id, 'sku' => CE_PREFIJO.'SKU', 'type' => 'simple', 'name' => 'Prenda sintética', 'qty_ordered' => 1, 'qty_shipped' => 1, 'created_at' => $hace, 'updated_at' => $hace]);
    DB::table('shipment_items')->insert(['shipment_id' => $g->shipment_id, 'order_item_id' => $linea, 'sku' => CE_PREFIJO.'SKU', 'name' => 'Prenda sintética', 'qty' => 1, 'created_at' => $hace, 'updated_at' => $hace]);

    return ['pedido' => (string) DB::table('orders')->where('id', $g->order_id)->value('increment_id'), 'numero' => $numero, 'recaudo' => $recaudo,
        'enviada' => $hace->format('Y-m-d H:i:s'), 'envio' => (int) $g->shipment_id];
}

function c99a_tipo_envios($admin)
{
    $sql = file_get_contents(ce_ruta(C99A_SP_ENVIOS.'.sql'));
    $sql = str_replace('END$$', 'END', preg_replace('/^DELIMITER.*$/m', '', $sql));
    DB::unprepared('DROP PROCEDURE IF EXISTS '.C99A_SP_ENVIOS);
    DB::unprepared(trim(preg_split('/^DROP PROCEDURE IF EXISTS '.C99A_SP_ENVIOS.';/m', $sql)[1]));
    $tipos = app(TiposService::class);
    $tipo = $tipos->crear($admin, ['nombre' => '99 Envíos — Envíos completos', 'descripcion' => 'Prueba sintética', 'conexion' => 'mysql',
        'procedimiento' => C99A_SP_ENVIOS, 'accion' => 'actualizar_estado', 'politica_errores' => 'procesar_validas', 'limites' => null,
        'map' => json_decode(file_get_contents(ce_ruta(C99A_SP_ENVIOS.'.map.json')), true)]);
    $v = $tipo->versiones()->first();
    $tipos->confirmarContrato($admin, $v);
    app(ActivarTipoService::class)->activar($admin, $v->fresh());

    return $tipo->fresh();
}

/** Sube el Excel tal cual, valida SOLO con las sugerencias automáticas y ejecuta. Devuelve la carga y cuántas columnas se reconocieron. */
function c99a_cargar($tipo, $admin, string $ruta): array
{
    $servicio = app(CargasService::class);
    $carga = $servicio->crear($admin, ['tipo_id' => $tipo->id, 'archivo' => true],
        new UploadedFile($ruta, basename($ruta), 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true));
    $sug = array_filter((array) $carga->encabezados['sugerencias'], fn ($c) => $c !== null);
    $carga = $servicio->validar($admin, $carga, ['relaciones' => $sug])->fresh();

    try {
        $carga = ce_ejecutar($carga, $admin)->fresh();
    } catch (Throwable $e) {
        $tabla = (string) $carga->version->map['tabla'];
        throw new RuntimeException(basename($ruta).': '.$e->getMessage().' · sugerencias '.json_encode($sug).' · filas '.json_encode(DB::table($tabla)->where('cg_carga_id', $carga->id)->get(['cg_estado', 'cg_codigo', 'cg_detalle'])->take(3)).' · incidencias '.json_encode(DB::table('bylopez_cg_carga_incidencias')->where('carga_id', $carga->id)->limit(4)->get()), 0, $e);
    }

    return [$carga, count($sug), count(array_unique($sug))];
}

it('C99-A01 los 4 Excel de los escenarios pasan por el motor real: columnas reconocidas solas, VALIDAR restringido y registro completo', function () {
    $admin = cg_admin();
    $recaudos = ['A' => 100000, 'B' => 60000, 'C' => 70000, 'D' => 120000, 'F' => 50000, 'G' => 120000, 'H' => 180000, 'I' => 140000, 'J' => 110000];
    $g = [];

    foreach ($recaudos as $l => $r) {
        $g[$l] = c99a_envio('2499'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT), $r);
    }

    $x = Escenarios99::construir($g, '668099', now()->subMinutes(30), '2499'.str_pad((string) random_int(0, 99999999), 8, '0', STR_PAD_LEFT), 'C99T');
    $dir = storage_path('framework/testing/c99a-'.uniqid());
    ArchivosEscenarios99::escribir($x, $dir, 'TEST', '668099');

    try {
        $envios = c99a_tipo_envios($admin);
        Artisan::call('cargues:instalar-99', ['--admin' => $admin->id]);
        $tipo = fn (string $sp) => DB::table('bylopez_cg_tipos')->whereIn('id', DB::table('bylopez_cg_tipo_versiones')->where('procedimiento', $sp)->pluck('tipo_id'))->first();

        // 1. Envíos completos: 10 columnas reconocidas; entregas (8) y devolución ratificada (F) como hitos.
        [$c1, $n1, $u1] = c99a_cargar($envios, $admin, $dir.'/1_envios_completos.xlsx');
        expect([$n1, $u1])->toBe([10, 10])->and($c1->estado)->toBe('completada');
        $vig = fn (string $t, int $envio) => DB::table($t)->where('shipment_id', $envio)->where('estado', 'confirmado')->count();

        foreach ($g as $l => $e) {
            expect([$l, $vig('bylopez_lg_entregas', $e['envio']), $vig('bylopez_lg_retornos', $e['envio'])])->toBe([$l, $l === 'F' ? 0 : 1, $l === 'F' ? 1 : 0]);
        }

        // 2–4. Cartera (8 col.), extracto (6) y retiros (10): todas las filas registradas.
        foreach ([['sp_cg_99_cartera_v1', '2_cartera_completa.xlsx', 8], ['sp_cg_99_extracto_v1', '3_extracto_cartera.xlsx', 6], ['sp_cg_99_retiros_v1', '4_historial_retiros.xlsx', 10]] as [$sp, $archivo, $columnas]) {
            [$c, $n, $u] = c99a_cargar($tipo($sp), $admin, $dir.'/'.$archivo);
            expect([$archivo, $n, $u, $c->estado])->toBe([$archivo, $columnas, $columnas, 'completada']);
        }

        expect(DB::table('bylopez_lg_99_cartera')->count())->toBe(10)
            ->and(DB::table('bylopez_lg_99_movimientos')->count())->toBe(count($x['extracto']))
            ->and(DB::table('bylopez_lg_99_retiros')->pluck('id_externo')->sort()->values()->all())->toBe(['C99T-R1', 'C99T-R2', 'C99T-R3', 'C99T-R4', 'C99T-R5', 'C99T-R6'])
            ->and(DB::table('bylopez_lg_99_retiros')->where('id_externo', 'C99T-R1')->value('solicitado'))->toBe(Escenarios99::plano($x['retiros_det']['R1']['solicitado']));
    } finally {
        File::deleteDirectory($dir);
    }
});
