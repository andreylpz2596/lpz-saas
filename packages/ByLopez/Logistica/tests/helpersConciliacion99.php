<?php

use ByLopez\Logistica\DataObjects\SolicitudEventoEnvio;
use ByLopez\Logistica\Enums\FuenteEventoLogistico as Fuente;
use ByLopez\Logistica\Models\MovimientoCuenta;
use ByLopez\Logistica\Services\Conciliacion99\Clasificador99;
use ByLopez\Logistica\Services\Conciliacion99\Conciliacion99Exception;
use ByLopez\Logistica\Services\Conciliacion99\Fuentes99;
use ByLopez\Logistica\Services\Conciliacion99\Propuestas99Service;
use ByLopez\Logistica\Services\Conciliacion99\Retiros99Service;
use ByLopez\Logistica\Services\Despachos\DespachoService;
use ByLopez\Logistica\Services\Entregas\RegistrarEntregaService;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Comisiones\ElegibilidadComisionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Webkul\User\Models\Admin;

/*
| Helpers de la conciliación 99 Envíos (Cargues doc 21): pedido con guía de 99 entregado, extracto/cartera/retiros como los deja el cargue
| (Fuentes99), saldos y motivos de comisión. Compartidos por Log26 y Log27. Requiere helpersDespacho y helpersDomicilios.
*/

if (! defined('C99_SUCURSAL')) {
    define('C99_SUCURSAL', '668099');
    define('C99_PERMISOS', ['logistica', 'logistica.cuentas', 'logistica.cuentas.liquidar', 'logistica.cuentas.conciliacion_99', 'logistica.cuentas.conciliacion_99.aprobar',
        'logistica.entregas', 'logistica.entregas.registrar', 'logistica.entregas.validar']);
}

function c99_inicio(): array
{
    config(['logistica.cuentas.recaudo_desde_cobro_desde' => '2000-01-01', 'logistica.conciliacion_99.sucursal' => C99_SUCURSAL]);
    pagb_corte('2000-01-01');
    log6_municipio('11001');
    $c = log6_catalogo();

    foreach (['99ENVIOS' => ['99envíos', true], 'INTER_RAPIDISIMO' => ['Inter Rapidísimo', false]] as $codigo => [$nombre, $liquida]) {
        DB::table('bylopez_lg_transportadoras')->updateOrInsert(['codigo' => $codigo], ['nombre' => $nombre, 'tipo' => 'transportadora', 'activo' => true,
            'liquida_cuenta_corriente' => $liquida, 'updated_at' => now(), 'created_at' => now()]);
    }

    DB::table('bylopez_lg_99_tolerancias')->updateOrInsert(['proveedor' => '99envios'], ['pesos' => 0, 'porcentaje' => 0, 'lote_permitido' => true, 'activo' => true]);
    $admin = f03b_admin('all');
    config(['cargues.rol_administrador_id' => (int) $admin->role_id]);
    Storage::fake('local');

    return $c + ['admin' => $admin, 'cuenta' => DB::table('bylopez_lg_transportadoras')->where('codigo', '99ENVIOS')->first()];
}

/** Pedido contra entrega despachado con una guía de 99 Envíos (número único) y, si `$entregar`, entregado completo. */
function c99_pedido(array $c, float $total, bool $entregar = true): array
{
    $e = log2_pedido(1, ['envio' => 'domicilio_local', 'pago' => 'cashondelivery', 'total' => $total, 'stock' => 30]);
    pagb_factura($e['pedido'], 'pending', $total);
    $guia = app(DespachoService::class)->despachar(log2_bodega(), log2_s(['pedido' => $e['pedido']], [
        'transportadora' => $c['jeison']->codigo, 'fletePagador' => '', 'unidades' => [$e['item']->id => 1],
    ]))->guia;
    $numero = '2400'.random_int(10000000, 99999999);
    // La guía queda como las de 99: transportadora EFECTIVA Inter, origen 99 Envíos, snapshot sin cuenta corriente (dato logístico).
    DB::table('bylopez_lg_guias')->where('id', $guia->id)->update(['numero_guia' => $numero, 'origen_guia' => '99envios', 'transportadora_codigo' => 'INTER_RAPIDISIMO', 'liquida_cuenta_corriente' => false, 'consecutivo_interno' => null, 'generada_por' => 'operaria', 'estado_guia' => 'registrada']);

    if ($entregar) {
        $items = DB::table('shipment_items')->where('shipment_id', $guia->shipment_id)->whereNotNull('order_item_id')->where('qty', '>', 0)->pluck('qty', 'id')->map(fn ($q) => (int) $q)->all();
        app(RegistrarEntregaService::class)->registrar(f03b_admin('custom', C99_PERMISOS), new SolicitudEventoEnvio(
            shipmentId: (int) $guia->shipment_id, orderId: (int) $guia->order_id, fecha: now()->toDateString(), items: $items,
            fuente: Fuente::SUPERVISOR_MANUAL, idempotencyKey: 'c99-ent-'.Str::uuid(),
        ));
    }

    return ['pedido' => $e['pedido'], 'guia' => DB::table('bylopez_lg_guias')->where('id', $guia->id)->first(), 'numero' => $numero];
}

/** Líneas del extracto como las deja el cargue (análisis + registro). @return list<string> estados */
function c99_extracto(array $lineas): array
{
    $f = app(Fuentes99::class);
    $filas = [];

    foreach ($lineas as $i => $l) {
        $filas[$i + 1] = $l + ['tipo' => 'Entrada', 'concepto' => 'preenvio pagado', 'fecha' => '11/12/2026, 10:13:00'];
    }

    $out = [];

    foreach ($f->analizarExtracto($filas, C99_SUCURSAL) as $i => $d) {
        expect($d['bloqueo_codigo'])->toBeNull();
        $out[] = $f->registrarMovimiento((object) ($d + $filas[$i] + ['cg_fila_origen' => $i]), 0);
    }

    return $out;
}

function c99_cartera(string $guia, string $vc, string $flete, string $estado = 'pagado'): object
{
    $f = app(Fuentes99::class);
    $fila = ['sucursal' => C99_SUCURSAL, 'numero_guia' => $guia, 'valor_comercial' => $vc, 'flete' => $flete, 'consignado' => '0', 'fecha_consignacion' => '2026-12-11', 'estado_pago' => $estado];
    $d = $f->analizarCartera([1 => $fila])[1];
    $r = $f->registrarCartera((object) ($d + $fila + ['cg_fila_origen' => 1]), 0);
    app(Clasificador99::class)->clasificar($r['id']);

    return DB::table('bylopez_lg_99_cartera')->where('id', $r['id'])->first();
}

function c99_saldo(array $p): float
{
    return app(CarteraConsultaService::class)->saldosDePedidos([(int) $p['pedido']->id])[(int) $p['pedido']->id]->saldo;
}

function c99_motivos(array $p): array
{
    return array_values(array_filter(app(ElegibilidadComisionService::class)->dePedido((int) $p['pedido']->id)['motivos'],
        fn ($m) => str_starts_with($m, 'recaudo_') || str_contains($m, 'custodia') || str_contains($m, 'liquidacion')));
}

function c99_retiro(string $solicitado, string $fecha = '2026-12-12', string $estado = 'pagado'): object
{
    $f = app(Fuentes99::class);
    $fila = ['fecha_solicitud' => $fecha, 'valor_solicitado' => $solicitado, 'estado' => $estado];
    $d = $f->analizarRetiros([1 => $fila], C99_SUCURSAL)[1];
    $r = $f->registrarRetiro((object) ($d + $fila + ['cg_fila_origen' => 1]), 0);

    return DB::table('bylopez_lg_99_retiros')->where('id', $r['id'])->first();
}

function c99_comprobante(string $nombre = 'abono.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($nombre, '%PDF-1.4 comprobante '.Str::uuid());
}

/** Custodia viva de la cuenta 99ENVIOS, en pesos. */
function c99f_custodia(array $c): float
{
    return round((float) DB::table('bylopez_lg_cuenta_movimientos')->where('transportadora_id', $c['cuenta']->id)->where('estado', 'abierto')->sum('importe'), 2);
}

function c99f_recaudo(array $p): MovimientoCuenta
{
    return MovimientoCuenta::query()->where('guia_id', $p['guia']->id)->where('concepto', 'recaudo')->sole();
}

/** [efectivo, compensado] conciliados del recaudo de la guía. */
function c99f_conciliado(array $p): array
{
    $r = DB::table('bylopez_lg_conciliaciones_movimiento')->where('movimiento_id', c99f_recaudo($p)->id)->selectRaw('COALESCE(SUM(efectivo),0) e, COALESCE(SUM(compensado),0) c')->first();

    return [round((float) $r->e, 2), round((float) $r->c, 2)];
}

/** Pedido 99 entregado + extracto + cartera, ya aprobado (motivo si hace falta). */
function c99f_aprobado(array $c, float $total, string $acreditado, string $vc, string $servicio, ?float $esperado = null): array
{
    $p = c99_pedido($c, $total);

    if ($esperado !== null) {
        DB::table('bylopez_lg_guias')->where('id', $p['guia']->id)->update(['recaudo_esperado' => $esperado]);
    }

    c99_extracto([['numero_guia' => $p['numero'], 'valor' => $acreditado]]);
    $fila = c99_cartera($p['numero'], $vc, $servicio);
    app(Propuestas99Service::class)->aprobar($c['admin'], (int) $fila->id, 'Revisado contra el detalle de la guía en 99');

    return $p + ['fila' => DB::table('bylopez_lg_99_cartera')->where('id', $fila->id)->first()];
}

function c99f_recibido(array $c, string $solicitado, string $recibido, string $comision = '0'): object
{
    $f = app(Fuentes99::class);
    $fila = ['fecha_solicitud' => '2026-12-12', 'valor_solicitado' => $solicitado, 'comision' => $comision, 'estado' => 'pagado', 'id_externo' => 'R'.random_int(10000, 99999)];
    $d = $f->analizarRetiros([1 => $fila], C99_SUCURSAL)[1];
    $r = $f->registrarRetiro((object) ($d + $fila + ['cg_fila_origen' => 1]), 0);

    return app(Retiros99Service::class)->registrarRecepcion($c['admin'], (int) $r['id'], ['valor' => $recibido, 'fecha' => '2026-12-13'], c99_comprobante());
}

/** Otro administrador con el MISMO rol administrador configurado (dos personas distintas con permiso de aprobar). */
function c99_otro_admin(array $c): Admin
{
    return Admin::factory()->create(['role_id' => (int) $c['admin']->role_id]);
}

/** Código del rechazo de conciliación (null si no hubo rechazo): las pruebas fijan el MOTIVO, no solo que algo falló. */
function c99_codigo(callable $operacion): ?string
{
    try {
        $operacion();
    } catch (Conciliacion99Exception $e) {
        if ($log = getenv('C99_CODIGOS_LOG')) {
            $t = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0];
            file_put_contents($log, basename($t['file']).':'.$t['line'].' => '.$e->codigo."\n", FILE_APPEND);
        }

        return $e->codigo;
    }

    return null;
}
