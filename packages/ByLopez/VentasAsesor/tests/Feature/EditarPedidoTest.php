<?php

use ByLopez\VentasAsesor\Enums\EstadoBorradorVenta;
use ByLopez\VentasAsesor\Exceptions\EdicionPedidoInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\BorradorVenta;
use ByLopez\VentasAsesor\Models\PedidoEdicion;
use ByLopez\VentasAsesor\Services\Cartera\RegistrarPagoService;
use ByLopez\VentasAsesor\Services\Edicion\EditarPedidoService;
use ByLopez\VentasAsesor\Services\Edicion\PoliticaEdicionPedido;
use ByLopez\VentasAsesor\Services\Edicion\ReemplazarPedidoService;
use ByLopez\VentasAsesor\Services\Edicion\RetencionStockEdicion;
use ByLopez\VentasAsesor\Services\Edicion\TrasladarPagosEdicionService;
use ByLopez\VentasAsesor\Services\Venta\ConfirmarVentaService;
use ByLopez\VentasAsesor\Services\Venta\NuevaVentaService;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor as Autz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;
use Webkul\Sales\Models\Order;

require_once __DIR__.'/../helpersFase03f.php';
require_once __DIR__.'/../helpersD10.php';

uses(TestCase::class);

/*
| Editar pedido (doc 36). Pedidos REALES (ConfirmarVentaService), no filas armadas a mano: el stock, las reservas, la atribucion y los pagos
| son los del flujo de produccion. Cantidades esperadas calculadas a mano en cada caso. Base exclusiva.
*/

beforeEach(function () {
    Mail::fake();
    f03f_configurarBase();

    $this->permisosAsesor = ['ventas_asesor', 'ventas_asesor.operar_como_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.create', Autz::PERMISO_PEDIDOS_VER_PROPIOS];
    $this->asesor = f03b_admin('custom', $this->permisosAsesor);
    $this->cliente = f03b_cliente(f03b_grupo('ED'));
    $this->configurable = f03b_configurable(10000.0);
    [$this->a, $this->b, $this->c] = $this->configurable->variants()->get()->values()->all();
});

/** Pedido real de un asesor: lineas = [[variante, cantidad], ...]. Envio nacional + contra entrega: factura pendiente (se puede pagar). */
function ed_pedido($t, array $lineas, $asesor = null, $cliente = null): Order
{
    $asesor ??= $t->asesor;
    $borrador = f03f_borradorListo(($cliente ?? $t->cliente)->id, $asesor, array_map(fn ($l) => [$t->configurable, $l[0], $l[1]], $lineas), 'envio_nacional');
    $r = f03f_sinCommitPrematuro(fn () => app(ConfirmarVentaService::class)->confirmar($borrador->id, $asesor, f03f_total($borrador)));

    return Order::query()->findOrFail($r->orderId);
}

function ed_reservado(int $varianteId): int
{
    return (int) DB::table('product_ordered_inventories')->where('product_id', $varianteId)->sum('qty');
}

function ed_fisico(array $ids): int
{
    return (int) DB::table('product_inventories')->whereIn('product_id', $ids)->sum('qty');
}

function ed_guardar($t, $actor, int $borradorId, ?string $motivo = 'El cliente cambió de talla'): array
{
    $total = app(NuevaVentaService::class)->estado($borradorId)->totalEsperado ?? 0; // borrador ya confirmado: sin carrito, sin total

    return f03f_sinCommitPrematuro(fn () => app(ReemplazarPedidoService::class)->guardar($actor, $borradorId, $total, $motivo));
}

function ed_error(callable $accion): ?string
{
    try {
        f03f_sinCommitPrematuro($accion);
    } catch (Invalida $e) {
        return $e->codigo;
    }

    return null;
}

test('ED-01 con stock justo: editar libera la reserva, rearma el borrador, guarda y deja reservas y stock fisico exactos', function () {
    f03b_stock($this->a, 1);  // la prenda que NO cambia: su unica unidad la tiene el pedido original
    f03b_stock($this->b, 5);  // talla a la que se cambia
    f03b_stock($this->c, 5);  // talla que se cambia
    $original = ed_pedido($this, [[$this->a, 1], [$this->c, 1]]);
    $ids = [$this->a->id, $this->b->id, $this->c->id];
    $fisico = ed_fisico($ids);

    expect(ed_reservado($this->a->id))->toBe(1)->and(ed_reservado($this->c->id))->toBe(1);

    $r = app(EditarPedidoService::class)->iniciar($this->asesor, $original->id);

    // La reserva se libero, el pedido NO cambio y el borrador quedo armado con las dos prendas (pese al stock justo).
    expect(ed_reservado($this->a->id))->toBe(0)->and(ed_reservado($this->c->id))->toBe(0)
        ->and($r['continua'])->toBeFalse()
        ->and($r['edicion']->estado)->toBe('en_edicion')
        ->and(DB::table('orders')->where('id', $original->id)->value('status'))->not->toBe('canceled')
        ->and((int) DB::table('order_items')->where('order_id', $original->id)->sum('qty_canceled'))->toBe(0)
        ->and(app(RetencionStockEdicion::class)->retenidoPorOtras([$this->a->id], (int) $original->channel_id))->toBe([$this->a->id => 1]);

    $estado = app(NuevaVentaService::class)->estado($r['borrador_id']);
    expect($estado->lineas)->toHaveCount(2)
        ->and($estado->edicion['pedido']['id'])->toBe((int) $original->id)
        ->and($estado->edicion['motivo_obligatorio'])->toBeTrue()
        ->and($estado->edicion['comparacion']['hay_cambios'])->toBeFalse();

    // Cambia la talla C por B y se ve en la comparacion.
    $estado = app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->c->id => 0, $this->b->id => 1], $this->asesor);
    $tipos = collect($estado->edicion['comparacion']['lineas'])->pluck('tipo', 'variante_id')->all();
    expect($tipos)->toBe([$this->c->id => 'quitada', $this->b->id => 'agregada']);

    $res = ed_guardar($this, $this->asesor, $r['borrador_id']);
    $nuevo = (int) $res['nuevo']['id'];

    expect($res['ya_existia'])->toBeFalse()
        ->and($res['original']['id'])->toBe((int) $original->id)
        ->and($nuevo)->not->toBe((int) $original->id)
        // El original queda retirado sin perder nada: cancelado, lineas intactas y SIN Refund en ninguno de los dos.
        ->and(DB::table('orders')->where('id', $original->id)->value('status'))->toBe('canceled')
        ->and(DB::table('order_items')->where('order_id', $original->id)->whereColumn('qty_canceled', '!=', 'qty_ordered')->count())->toBe(0)
        ->and(DB::table('refunds')->whereIn('order_id', [$original->id, $nuevo])->count())->toBe(0)
        // Reservas: A (conservada) y B (nueva) reservadas una vez; C liberada UNA sola vez (no se libero dos veces al retirar).
        ->and(ed_reservado($this->a->id))->toBe(1)->and(ed_reservado($this->b->id))->toBe(1)->and(ed_reservado($this->c->id))->toBe(0)
        ->and(ed_fisico($ids))->toBe($fisico)
        ->and(app(RetencionStockEdicion::class)->retenidoPorOtras($ids, (int) $original->channel_id))->toBe([])
        // La venta y su comision siguen siendo del asesor del original.
        ->and((int) DB::table('bylopez_va_order_attributions')->where('order_id', $nuevo)->value('advisor_id'))->toBe((int) $this->asesor->id)
        ->and(DB::table('bylopez_va_order_attributions')->where('order_id', $nuevo)->value('commercial_owner_type'))->toBe(\ByLopez\VentasAsesor\Enums\TipoPropiedadComercial::ASESOR->value);

    $e = PedidoEdicion::query()->where('original_order_id', $original->id)->sole();
    expect($e->estado)->toBe('completada')->and($e->activa_order_id)->toBeNull()->and((int) $e->nuevo_order_id)->toBe($nuevo)
        ->and($e->motivo)->toBe('El cliente cambió de talla')
        ->and(collect($e->comparacion['lineas'])->pluck('tipo')->sort()->values()->all())->toBe(['agregada', 'quitada']);
    expect(DB::table('bylopez_va_borradores_venta')->where('order_id', $nuevo)->value('estado'))->toBe(EstadoBorradorVenta::CONFIRMADO->value);
});

test('ED-02 cancelar y vencer restauran la reserva exacta, descartan el borrador y son repetibles', function () {
    f03b_stock($this->a, 1);
    f03b_stock($this->c, 5);
    $original = ed_pedido($this, [[$this->a, 1], [$this->c, 1]]);
    $servicio = app(EditarPedidoService::class);

    $r = $servicio->iniciar($this->asesor, $original->id);
    expect(ed_reservado($this->a->id))->toBe(0);

    // Repetir «Editar» (doble clic) continua la misma edicion: no retiene dos veces.
    $otra = $servicio->iniciar($this->asesor, $original->id);
    expect($otra['continua'])->toBeTrue()->and($otra['edicion']->id)->toBe($r['edicion']->id)->and($otra['borrador_id'])->toBe($r['borrador_id']);

    // Cancelar: todo vuelve a como estaba; segunda vez no hace nada.
    $servicio->cancelar($this->asesor, (int) $r['edicion']->id);
    $servicio->cancelar($this->asesor, (int) $r['edicion']->id);
    expect(ed_reservado($this->a->id))->toBe(1)->and(ed_reservado($this->c->id))->toBe(1)
        ->and(PedidoEdicion::query()->find($r['edicion']->id)->estado)->toBe('cancelada')
        ->and(PedidoEdicion::query()->find($r['edicion']->id)->activa_order_id)->toBeNull()
        ->and(BorradorVenta::query()->find($r['borrador_id'])->estado)->toBe(EstadoBorradorVenta::DESCARTADO)
        ->and(DB::table('orders')->where('id', $original->id)->value('status'))->not->toBe('canceled');

    // Se puede empezar de nuevo; si no se guarda, vence.
    $r2 = $servicio->iniciar($this->asesor, $original->id);
    expect($r2['edicion']->id)->not->toBe($r['edicion']->id)->and(ed_reservado($this->a->id))->toBe(0);

    expect($servicio->vencerVencidas())->toBe(0);   // aun vigente
    PedidoEdicion::query()->whereKey($r2['edicion']->id)->update(['vence_en' => now()->subMinute()]);
    expect($servicio->vencerVencidas())->toBe(1)
        ->and(ed_reservado($this->a->id))->toBe(1)->and(ed_reservado($this->c->id))->toBe(1)
        ->and(PedidoEdicion::query()->find($r2['edicion']->id)->estado)->toBe('vencida')
        ->and(BorradorVenta::query()->find($r2['borrador_id'])->estado)->toBe(EstadoBorradorVenta::DESCARTADO);

    // Eliminar la venta en curso de una edicion = cancelarla.
    $r3 = $servicio->iniciar($this->asesor, $original->id);
    expect($servicio->alDescartarBorrador($this->asesor, $r3['borrador_id']))->toBeTrue()
        ->and(ed_reservado($this->a->id))->toBe(1)
        ->and(PedidoEdicion::query()->find($r3['edicion']->id)->estado)->toBe('cancelada');
});

test('ED-03 mientras se edita, nadie mas puede vender lo retenido (cerco) y el despacho del original queda bloqueado', function () {
    f03b_stock($this->a, 1);
    $original = ed_pedido($this, [[$this->a, 1]]);
    $r = app(EditarPedidoService::class)->iniciar($this->asesor, $original->id);

    // Otro cliente intenta vender esa unica unidad: el carrito de Bagisto la ve libre, pero el cerco la cuenta como retenida.
    $otroCliente = f03b_cliente(f03b_grupo('OT'));
    $otroAsesor = f03b_admin('custom', $this->permisosAsesor);
    $borradorAjeno = f03f_borradorListo($otroCliente->id, $otroAsesor, [[$this->configurable, $this->a, 1]], 'envio_nacional');
    $error = f03f_error(fn () => app(ConfirmarVentaService::class)->confirmar($borradorAjeno->id, $otroAsesor, f03f_total($borradorAjeno)));

    expect($error?->codigo)->toBe('stock_insuficiente')->and($error->detalles['fase'] ?? null)->toBe('cerco')
        ->and($error->detalles['variantes'][0]['stock_vendible'] ?? null)->toBe(0);

    // El despacho del original esta bloqueado mientras dura la edicion (la reserva ya no es suya).
    $despachos = app(\ByLopez\Logistica\Services\Despachos\DespachoService::class);
    $exigir = new ReflectionMethod($despachos, 'exigirDespachable');
    $exigir->setAccessible(true);
    $motivo = null;

    try {
        $exigir->invoke($despachos, Order::query()->find($original->id));
    } catch (\ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException $e) {
        $motivo = $e->detalles['motivo'] ?? $e->getMessage();
    }

    expect($motivo)->toBe('pedido_en_edicion');

    // La propia edicion si puede volver a pedir esa unidad: agrega una prenda y guarda.
    f03b_stock($this->b, 3);
    app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->b->id => 1], $this->asesor);
    $res = ed_guardar($this, $this->asesor, $r['borrador_id'], 'Agregó una prenda');

    expect(ed_reservado($this->a->id))->toBe(1)->and(ed_reservado($this->b->id))->toBe(1)
        ->and(DB::table('orders')->where('id', $res['nuevo']['id'])->value('status'))->not->toBe('canceled');
});

test('ED-04 quien puede editar, con que motivo y cuando no se puede (asesor propio/ajeno, cliente, despacho, ya reemplazado)', function () {
    f03b_stock($this->a, 5);
    f03b_stock($this->b, 5);
    $original = ed_pedido($this, [[$this->a, 1]]);
    $servicio = app(EditarPedidoService::class);
    $politica = app(PoliticaEdicionPedido::class);

    // Otro asesor con solo «ver propios»: el pedido no es suyo.
    $otro = f03b_admin('custom', $this->permisosAsesor);
    expect(ed_error(fn () => $servicio->iniciar($otro, $original->id)))->toBe(Invalida::NO_ES_SUYO)
        ->and($politica->evaluar($otro, $original->id)['puede'])->toBeFalse();

    // Sin permiso de vender: nada.
    $sinPermiso = f03b_admin('custom', [Autz::PERMISO_PEDIDOS_VER_PROPIOS]);
    expect(ed_error(fn () => $servicio->iniciar($sinPermiso, $original->id)))->toBe(Invalida::SIN_PERMISO);

    // Un asesor con «ver todos» SI puede editar el de otro (D-EP-3), pero el motivo es obligatorio.
    $coordinador = f03b_admin('custom', array_merge($this->permisosAsesor, [Autz::PERMISO_PEDIDOS_VER_TODOS]));
    $r = $servicio->iniciar($coordinador, $original->id);
    expect($r['edicion']->actor_tipo)->toBe('asesor')
        ->and($politica->evaluar($coordinador, $original->id)['motivo_obligatorio'])->toBeTrue();
    app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->b->id => 1], $coordinador);
    expect(ed_error(fn () => ed_guardar($this, $coordinador, $r['borrador_id'], '  ab ')))->toBe(Invalida::MOTIVO_REQUERIDO);

    // Mientras el coordinador edita, el asesor dueño no puede abrirla (otra persona la edita); el administrador autorizado si (la toma).
    expect(ed_error(fn () => $servicio->iniciar($this->asesor, $original->id)))->toBe(Invalida::EN_EDICION_POR_OTRO);
    $admin = d10_admin();
    $tomada = $servicio->iniciar($admin, $original->id);
    expect($tomada['edicion']->actor_tipo)->toBe('administrador')
        ->and(PedidoEdicion::query()->find($r['edicion']->id)->estado)->toBe('cancelada')
        ->and(ed_reservado($this->a->id))->toBe(0);   // una sola retencion activa

    // Sin cambios no se guarda.
    expect(ed_error(fn () => ed_guardar($this, $admin, $tomada['borrador_id'], 'Sin tocar nada')))->toBe(Invalida::SIN_CAMBIOS);

    // Con cambios y el motivo, guarda; luego el original ya esta reemplazado y no admite otra edicion.
    app(NuevaVentaService::class)->aplicarTallas($tomada['borrador_id'], $this->configurable->id, [$this->b->id => 2], $admin);
    $res = ed_guardar($this, $admin, $tomada['borrador_id'], 'Cambio acordado con el cliente');
    expect(ed_error(fn () => $servicio->iniciar($admin, $original->id)))->toBe(Invalida::YA_REEMPLAZADO)
        ->and($politica->evaluar($admin, $original->id)['razon'])->toBe(Invalida::YA_REEMPLAZADO);

    // El corregido (vigente de la cadena) se puede volver a editar; con un despacho ya no.
    $nuevo = (int) $res['nuevo']['id'];
    expect($politica->evaluar($admin, $nuevo)['puede'])->toBeTrue();
    DB::table('order_items')->where('order_id', $nuevo)->update(['qty_shipped' => 1]);
    expect($politica->evaluar($admin, $nuevo)['razon'])->toBe(Invalida::CON_DESPACHO);
});

test('ED-05 los pagos pasan al pedido corregido: verificado (con su Transaction) y sin revisar; el total sube y queda saldo por cobrar', function () {
    pagb_corte('2000-01-01');
    f03b_stock($this->a, 5);
    f03b_stock($this->b, 5);
    $admin = d10_admin();
    $original = ed_pedido($this, [[$this->a, 1]]);
    $totalOriginal = round((float) $original->grand_total, 2);

    $verificado = d10_pagar($admin, $original->id, '4000');
    $sinRevisar = app(RegistrarPagoService::class)->registrar($admin, $original->id, [
        'monto' => '3000', 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'fecha_pago' => now()->toDateString(), 'referencia' => 'TRX-'.Str::random(6),
    ], 'ed-pago-'.Str::uuid())->pagoId;

    $r = app(EditarPedidoService::class)->iniciar($admin, $original->id);
    app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->b->id => 1], $admin);
    $res = ed_guardar($this, $admin, $r['borrador_id'], 'Agrego una prenda');
    $nuevo = (int) $res['nuevo']['id'];

    $apps = fn (int $orderId, bool $activas) => DB::table('bylopez_va_aplicaciones_pago')->where('order_id', $orderId)
        ->when($activas, fn ($q) => $q->whereNull('anulada_en'), fn ($q) => $q->whereNotNull('anulada_en'))->orderBy('pago_id')->get();

    // Original: las aplicaciones quedan anuladas (no borradas). Corregido: las mismas, activas, por el mismo monto.
    expect($apps($original->id, true))->toHaveCount(0)
        ->and($apps($original->id, false)->pluck('monto', 'pago_id')->map(fn ($m) => (float) $m)->all())->toBe([$verificado => 4000.0, $sinRevisar => 3000.0])
        ->and($apps($nuevo, true)->pluck('monto', 'pago_id')->map(fn ($m) => (float) $m)->all())->toBe([$verificado => 4000.0, $sinRevisar => 3000.0]);

    // El dinero verificado tiene SU Transaction en la factura del corregido; el pago sin revisar, ninguna.
    $nueva = $apps($nuevo, true)->keyBy('pago_id');
    expect($nueva[$verificado]->order_transaction_id)->not->toBeNull()
        ->and((float) DB::table('order_transactions')->where('order_id', $nuevo)->sum('amount'))->toBe(4000.0)
        ->and($nueva[$sinRevisar]->order_transaction_id)->toBeNull()
        ->and(DB::table('bylopez_va_pagos_eventos')->where('tipo', 'trasladado')->whereIn('pago_id', [$verificado, $sinRevisar])->count())->toBe(2)
        // Estados de los pagos intactos: lo verificado sigue verificado, lo pendiente sigue pendiente.
        ->and(DB::table('bylopez_va_pagos')->where('id', $verificado)->value('estado'))->toBe('confirmado')
        ->and(DB::table('bylopez_va_pagos')->where('id', $sinRevisar)->value('estado'))->toBe('sin_revisar');

    // Cartera: el total subio, queda saldo por cobrar = total nuevo − lo pagado (verificado 4.000 + sin revisar 3.000).
    $saldo = d10_saldo($nuevo);
    expect($saldo->total)->toBeGreaterThan($totalOriginal)
        ->and((float) $saldo->verificado)->toBe(4000.0)
        ->and((float) $saldo->sinRevisar)->toBe(3000.0)
        ->and(round((float) $saldo->saldo, 2))->toBe(round($saldo->total - 7000.0, 2));
});

test('ED-06 doble clic y caida a mitad de camino: el segundo intento termina lo que falto y no crea otro pedido', function () {
    f03b_stock($this->a, 5);
    f03b_stock($this->b, 5);
    $original = ed_pedido($this, [[$this->a, 1]]);
    $r = app(EditarPedidoService::class)->iniciar($this->asesor, $original->id);
    app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->b->id => 1], $this->asesor);
    $pedidosAntes = DB::table('orders')->where('customer_id', $this->cliente->id)->count();

    // El traspaso de pagos falla UNA vez (simula una caida despues de crear el pedido corregido).
    $falla = new class extends TrasladarPagosEdicionService
    {
        public bool $fallar = true;

        public function __construct() {}

        public function trasladar(PedidoEdicion $edicion, \Webkul\User\Contracts\Admin $actor): array
        {
            if ($this->fallar) {
                $this->fallar = false;

                throw new RuntimeException('caida simulada');
            }

            return ['trasladados' => 0, 'monto' => 0.0, 'verificado' => 0.0, 'sin_revisar' => 0.0];
        }
    };
    app()->instance(TrasladarPagosEdicionService::class, $falla);
    app()->forgetInstance(ReemplazarPedidoService::class);

    expect(ed_error(fn () => ed_guardar($this, $this->asesor, $r['borrador_id'])))->toBe(Invalida::PAGOS_NO_TRASLADABLES);

    $e = PedidoEdicion::query()->find($r['edicion']->id);
    // El pedido corregido YA existe y el original sigue sin retirar (todo o nada en el traspaso): la edicion sigue activa.
    expect($e->estado)->toBe('en_edicion')->and($e->nuevo_order_id)->not->toBeNull()
        ->and(DB::table('orders')->where('id', $original->id)->value('status'))->not->toBe('canceled')
        ->and(DB::table('orders')->where('customer_id', $this->cliente->id)->count())->toBe($pedidosAntes + 1);

    // Repetir «Guardar»: completa el traspaso con el MISMO pedido corregido.
    $res = ed_guardar($this, $this->asesor, $r['borrador_id']);
    expect($res['ya_existia'])->toBeFalse()->and((int) $res['nuevo']['id'])->toBe((int) $e->nuevo_order_id)
        ->and(DB::table('orders')->where('id', $original->id)->value('status'))->toBe('canceled')
        ->and(PedidoEdicion::query()->find($e->id)->estado)->toBe('completada');

    // Un tercer clic devuelve lo mismo sin tocar nada.
    $otra = ed_guardar($this, $this->asesor, $r['borrador_id']);
    expect($otra['ya_existia'])->toBeTrue()->and($otra['nuevo']['id'])->toBe($res['nuevo']['id'])
        ->and(DB::table('orders')->where('customer_id', $this->cliente->id)->count())->toBe($pedidosAntes + 1)
        ->and(ed_reservado($this->a->id))->toBe(1)->and(ed_reservado($this->b->id))->toBe(1);
});

test('ED-07 HTTP del asesor: empezar, ver el contexto de la edicion en el estado, guardar con motivo y cancelar; sin permiso 403', function () {
    f03b_stock($this->a, 5);
    f03b_stock($this->b, 5);
    $original = ed_pedido($this, [[$this->a, 1]]);

    $sinPermiso = f03b_admin('custom', ['ventas_asesor.pedidos', Autz::PERMISO_PEDIDOS_VER_PROPIOS]);
    expect($this->actingAs($sinPermiso, 'admin')->postJson(route('admin.ventas_asesor.pedidos.editar.iniciar', $original->id))->getStatusCode())->toBeIn([401, 403]);

    $r = $this->actingAs($this->asesor, 'admin')->postJson(route('admin.ventas_asesor.pedidos.editar.iniciar', $original->id))->assertOk()->json();
    expect($r['url'])->toContain('nueva-venta/pantalla')->toContain('editar='.$r['borrador_id']);

    $this->withoutVite();
    $this->actingAs($this->asesor, 'admin')->get($r['url'])->assertOk()->assertSee('data-edicion-id', false);

    $estado = $this->actingAs($this->asesor, 'admin')->getJson(route('admin.ventas_asesor.nueva_venta.estado', $r['borrador_id']))->assertOk()->json();
    expect($estado['edicion']['pedido']['id'])->toBe((int) $original->id)->and($estado['edicion']['motivo_obligatorio'])->toBeTrue();

    app(NuevaVentaService::class)->aplicarTallas($r['borrador_id'], $this->configurable->id, [$this->b->id => 1], $this->asesor);
    $total = $this->actingAs($this->asesor, 'admin')->getJson(route('admin.ventas_asesor.nueva_venta.estado', $r['borrador_id']))->json('total_esperado');

    // Sin motivo, no guarda; con motivo, si, y la respuesta trae lo de Nueva venta mas lo de la edicion.
    $sinMotivo = $this->actingAs($this->asesor, 'admin')->postJson(route('admin.ventas_asesor.nueva_venta.confirmar', $r['borrador_id']), ['total_esperado' => $total]);
    expect($sinMotivo->status())->toBe(422)->and($sinMotivo->json('codigo'))->toBe('motivo_requerido');

    $ok = f03f_sinCommitPrematuro(fn () => $this->actingAs($this->asesor, 'admin')->postJson(route('admin.ventas_asesor.nueva_venta.confirmar', $r['borrador_id']), ['total_esperado' => $total, 'motivo_edicion' => 'El cliente pidió otra talla']));
    $ok->assertOk();
    expect($ok->json('increment_id'))->not->toBeNull()->and($ok->json('edicion.original.id'))->toBe((int) $original->id)
        ->and($ok->json('edicion.nuevo.id'))->toBe($ok->json('order_id'));

    // Cancelar una edicion ajena: otro asesor no puede.
    $segundo = ed_pedido($this, [[$this->a, 1]]);
    $r2 = $this->actingAs($this->asesor, 'admin')->postJson(route('admin.ventas_asesor.pedidos.editar.iniciar', $segundo->id))->assertOk()->json();
    $otro = f03b_admin('custom', $this->permisosAsesor);
    expect($this->actingAs($otro, 'admin')->postJson(route('admin.ventas_asesor.ediciones.cancelar', $r2['edicion_id']))->status())->toBe(403);
    $this->actingAs($this->asesor, 'admin')->postJson(route('admin.ventas_asesor.ediciones.cancelar', $r2['edicion_id']))->assertOk()->assertJson(['estado' => 'cancelada']);
});

test('ED-11 una edicion abandonada se cierra sola al vender o despachar, sin esperar al comando programado', function () {
    f03b_stock($this->a, 1);
    $original = ed_pedido($this, [[$this->a, 1]]);
    $servicio = app(EditarPedidoService::class);

    // (a) Se empieza a editar y se abandona (pasaron las 2 h). Otra venta de esa unica unidad: al confirmar se cierra la edicion,
    // la unidad vuelve al pedido original (reserva restaurada) y la venta ajena se rechaza por stock, no por la edicion.
    $r = $servicio->iniciar($this->asesor, $original->id);
    expect(ed_reservado($this->a->id))->toBe(0);
    PedidoEdicion::query()->whereKey($r['edicion']->id)->update(['vence_en' => now()->subMinute()]);

    $otroCliente = f03b_cliente(f03b_grupo('OT'));
    $otroAsesor = f03b_admin('custom', $this->permisosAsesor);
    $ajeno = f03f_borradorListo($otroCliente->id, $otroAsesor, [[$this->configurable, $this->a, 1]], 'envio_nacional');
    $error = f03f_error(fn () => app(NuevaVentaService::class)->confirmar($ajeno->id, $otroAsesor, f03f_total($ajeno)));

    expect($error?->codigo)->toBe('stock_insuficiente')
        ->and(PedidoEdicion::query()->find($r['edicion']->id)->estado)->toBe('vencida')
        ->and(ed_reservado($this->a->id))->toBe(1)
        ->and(BorradorVenta::query()->find($r['borrador_id'])->estado)->toBe(EstadoBorradorVenta::DESCARTADO);

    // (b) Lo mismo al despachar: con la edicion vencida el despacho ya no queda bloqueado.
    $r2 = $servicio->iniciar($this->asesor, $original->id);
    PedidoEdicion::query()->whereKey($r2['edicion']->id)->update(['vence_en' => now()->subMinute()]);
    $despachos = app(\ByLopez\Logistica\Services\Despachos\DespachoService::class);
    $exigir = new ReflectionMethod($despachos, 'exigirDespachable');
    $exigir->setAccessible(true);
    $motivo = 'sin_error';

    try {
        $exigir->invoke($despachos, Order::query()->find($original->id));
    } catch (\ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException $e) {
        $motivo = $e->detalles['motivo'] ?? $e->getMessage();
    }

    expect($motivo)->not->toBe('pedido_en_edicion')
        ->and(PedidoEdicion::query()->find($r2['edicion']->id)->estado)->toBe('vencida')
        ->and(ed_reservado($this->a->id))->toBe(1);
});
