<?php

use ByLopez\Logistica\DataObjects\SolicitudEventoEnvio;
use ByLopez\Logistica\DataObjects\SolicitudPosventa;
use ByLopez\Logistica\Enums\FuenteEventoLogistico as Fuente;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Services\Entregas\RegistrarEntregaService;
use ByLopez\Logistica\Services\Posventa\RegistrarPosventaService;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Cartera\ConfirmarPagoService;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Webkul\Sales\Repositories\ShipmentRepository;

require_once __DIR__.'/../../VentasAsesor/tests/helpersRt04b1a.php';
require_once __DIR__.'/../../VentasAsesor/tests/helpersFase03b.php';
require_once __DIR__.'/../../VentasAsesor/tests/helpersPagB.php';

/*
| Ayudantes compartidos de las pruebas de POSVENTA (devoluciones despues de la entrega). Pedido real: 44 u. a 10.000 = 440.000,
| despachado por ShipmentRepository y ENTREGADO. Solo base exclusiva (lpz_cf_*) o lpz_saas_testing.
*/

defined('PV_PERMISOS_ENTREGA') || define('PV_PERMISOS_ENTREGA', ['logistica', 'logistica.entregas', 'logistica.entregas.registrar']);
defined('PV_BODEGA') || define('PV_BODEGA', ['logistica', 'logistica.posventa', 'logistica.posventa.ver', 'logistica.posventa.registrar']);
defined('PV_ADMIN') || define('PV_ADMIN', [...PV_BODEGA, 'logistica.posventa.aprobar', 'logistica.posventa.anular']);

/** Pedido real de `$qty` u. a `$precio`, despachado por ShipmentRepository (descuenta stock) y ENTREGADO (entrega confirmada). */
function pv_entregado(int $qty = 44, float $precio = 10000.0, ?int $entregar = null): array
{
    Mail::fake();
    pagb_corte('2000-01-01');
    ['cliente' => $cliente, 'pedido' => $pedido, 'item' => $item] = rt04b1a_pedido();
    $total = $precio * $qty;

    $item->update([
        'qty_ordered' => $qty, 'qty_shipped' => 0, 'qty_canceled' => 0, 'qty_refunded' => 0, 'price' => $precio, 'base_price' => $precio,
        'total' => $total, 'base_total' => $total, 'discount_amount' => 0, 'base_discount_amount' => 0, 'tax_amount' => 0, 'base_tax_amount' => 0,
    ]);
    $pedido->update(['grand_total' => $total, 'base_grand_total' => $total, 'status' => 'processing']);
    DB::table('order_payment')->where('order_id', $pedido->id)->update(['method' => 'moneytransfer']);
    pagb_factura($pedido, 'pending', $total);

    $atributo = (int) DB::table('attributes')->where('code', 'manage_stock')->value('id');
    $clave = ['product_id' => $item->product_id, 'attribute_id' => $atributo, 'channel' => 'default'];

    if (DB::table('product_attribute_values')->where($clave)->exists()) {
        DB::table('product_attribute_values')->where($clave)->update(['boolean_value' => 1]);
    } else {
        DB::table('product_attribute_values')->insert($clave + ['unique_id' => 'default|'.$item->product_id.'|'.$atributo, 'locale' => null, 'boolean_value' => 1]);
    }

    DB::table('product_inventories')->updateOrInsert(['product_id' => $item->product_id, 'inventory_source_id' => 1, 'vendor_id' => 0], ['qty' => 100]);

    $envio = app(ShipmentRepository::class)->create(['order_id' => $pedido->id, 'shipment' => [
        'carrier_title' => 'BYLOPEZ', 'track_number' => 'GUIA-'.uniqid(), 'source' => 1, 'items' => [$item->id => [1 => $qty]],
    ]]);

    $si = (int) DB::table('shipment_items')->where('shipment_id', $envio->id)->value('id');

    app(RegistrarEntregaService::class)->registrar(f03b_admin('custom', PV_PERMISOS_ENTREGA), new SolicitudEventoEnvio(
        shipmentId: (int) $envio->id, orderId: (int) $pedido->id, fecha: now()->toDateString(), items: [$si => $entregar ?? $qty],
        fuente: Fuente::BODEGA_MANUAL, idempotencyKey: 'pv-ent-'.Str::uuid(),
    ));

    return ['cliente' => $cliente, 'pedido' => $pedido, 'item' => $item, 'envio' => $envio, 'producto' => (int) $item->product_id, 'total' => $total];
}

function pv_stock(array $e): int
{
    return (int) DB::table('product_inventories')->where('product_id', $e['producto'])->where('inventory_source_id', 1)->where('vendor_id', 0)->value('qty');
}

function pv_cartera(array $e): object
{
    return app(CarteraConsultaService::class)->saldosDePedidos([(int) $e['pedido']->id])[(int) $e['pedido']->id];
}

function pv_credito(array $e): array
{
    return app(CreditoClienteService::class)->dePedido((int) $e['pedido']->id);
}

/** Pago de transferencia registrado y CONFIRMADO por Cartera (como lo haria el flujo real). */
function pv_pagar(array $e, string $monto): void
{
    $admin = f03b_admin('all');
    $pago = app(RegistrarPagoService::class)->registrar($admin, (int) $e['pedido']->id, [
        'monto' => $monto, 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(), 'referencia' => 'TRX-'.Str::random(6),
    ], 'pv-pago-'.Str::uuid())->pagoId;
    app(ConfirmarPagoService::class)->confirmar($admin, $pago);
}

function pv_solicitud(array $e, int $unidades = 6, array $extra = []): SolicitudPosventa
{
    return new SolicitudPosventa(...$extra + [
        'customerId' => (int) $e['cliente']->id, 'tipo' => Posventa::TIPO_DEVOLUCION, 'categoria' => 'devolucion_comercial', 'canal' => Posventa::CANAL_MOSTRADOR,
        'lineas' => [(int) $e['item']->id => $unidades], 'motivo' => 'El cliente no necesita la prenda', 'idempotencyKey' => 'pv-'.Str::uuid(),
    ]);
}

function pv_registrar(array $e, int $unidades = 6, array $extra = [], array $permisos = PV_BODEGA): Posventa
{
    $extra += ['idempotencyKey' => 'pv-'.Str::uuid(), 'recibirAhora' => true];

    return app(RegistrarPosventaService::class)->registrar(f03b_admin('custom', $permisos), new SolicitudPosventa(...$extra + [
        'customerId' => (int) $e['cliente']->id, 'tipo' => Posventa::TIPO_DEVOLUCION, 'categoria' => 'devolucion_comercial', 'canal' => Posventa::CANAL_MOSTRADOR,
        'lineas' => [(int) $e['item']->id => $unidades], 'motivo' => 'El cliente no necesita la prenda',
    ]))->posventa;
}

function pv_error(callable $accion): ?string
{
    try {
        $accion();
    } catch (Invalida $e) {
        return $e->codigo;
    }

    return null;
}
