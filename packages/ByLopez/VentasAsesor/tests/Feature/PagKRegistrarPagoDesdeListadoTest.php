<?php

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| PAG-K · botón «Registrar pago» en el listado de pedidos (tabla y tarjetas) y en la cabecera del detalle. Abre el MISMO modal
| <v-registrar-pago escuchar> (uno por página). Solo decide qué botones se ofrecen; la autoridad sigue siendo RegistrarPagoService.
*/

const PAGK_PERMISOS = ['ventas_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_all', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');
});

function pagk_pagar($prueba, object $admin, int $pedidoId, string $monto): void
{
    $prueba->actingAs($admin, 'admin')->post(
        route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedidoId]),
        [
            'monto' => $monto, 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'referencia' => 'K'.uniqid(),
            'fecha_pago' => now()->toDateString(), 'idempotency_key' => 'pagk-'.uniqid(),
            'comprobante' => UploadedFile::fake()->image('comprobante.png', 40, 60),
        ],
        ['Accept' => 'application/json'],
    )->assertCreated();
}

function pagk_listado($prueba, object $admin): string
{
    return $prueba->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index'))->assertOk()->getContent();
}

test('el listado ofrece «Registrar pago» en la tabla y en la tarjeta de un pedido con saldo, con un solo modal y los estilos en el <head>', function () {
    $admin = pagb_asesor(PAGK_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    $html = pagk_listado($this, $admin);

    // Tabla de escritorio + tarjeta del celular.
    expect(substr_count($html, 'data-pedido-pago="'.$pedido->id.'"'))->toBe(2)
        ->and(substr_count($html, '<v-registrar-pago'))->toBe(1)
        ->and($html)->toContain('escuchar');

    $head = substr($html, 0, (int) strpos($html, '</head>'));
    expect($head)->toContain('.vpb {')
        ->and(substr_count($html, '.vpb:hover {'))->toBe(1)
        ->and(substr_count($html, "closest('[data-registrar-pago]')"))->toBe(1);

    // El botón lleva lo que necesita el modal: saldo, saldo formateado, URL de ESTE pedido y número.
    preg_match('/data-registrar-pago="([^"]+)"[^>]*data-pedido-pago="'.$pedido->id.'"/', $html, $m);
    $datos = json_decode(html_entity_decode($m[1] ?? '', ENT_QUOTES), true);

    expect($datos)->toBeArray()
        ->and((float) $datos['saldo'])->toBe(500000.0)
        ->and($datos['url'])->toBe(route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedido->id]))
        ->and($datos['numero'])->toBe((string) $pedido->increment_id);
});

test('sin «cartera.registrar» no hay botón ni modal', function () {
    $admin = pagb_asesor(['ventas_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_all', 'ventas_asesor.cartera', 'ventas_asesor.cartera.view_all']);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    $html = pagk_listado($this, $admin);

    expect($html)->not->toContain('data-pedido-pago="'.$pedido->id.'"')
        ->and($html)->not->toContain('<v-registrar-pago');
});

test('un pedido ya cubierto no ofrece el botón; uno con saldo parcial sí, con su saldo', function () {
    $admin = pagb_asesor(PAGK_PERMISOS);
    $cubierto = pagb_pedido(pagb_cliente(), 200000);
    $parcial = pagb_pedido(pagb_cliente(), 300000);
    pagk_pagar($this, $admin, $cubierto->id, '200000');
    pagk_pagar($this, $admin, $parcial->id, '100000');

    $html = pagk_listado($this, $admin);

    expect($html)->not->toContain('data-pedido-pago="'.$cubierto->id.'"')
        ->and($html)->toContain('data-pedido-pago="'.$parcial->id.'"');

    preg_match('/data-registrar-pago="([^"]+)"[^>]*data-pedido-pago="'.$parcial->id.'"/', $html, $m);
    expect((float) json_decode(html_entity_decode($m[1] ?? '', ENT_QUOTES), true)['saldo'])->toBe(200000.0);
});

test('con cartera propia, el botón solo aparece en sus pedidos', function () {
    $asesora = pagb_asesor(['ventas_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_all', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_own']);
    $otra = pagb_asesor(PAGK_PERMISOS);
    $suyo = pagb_pedido(pagb_cliente(), 100000);
    $ajeno = pagb_pedido(pagb_cliente(), 100000);
    pagb_atribuir($suyo, $asesora);
    pagb_atribuir($ajeno, $otra);

    $html = pagk_listado($this, $asesora);

    expect($html)->toContain('data-pedido-pago="'.$suyo->id.'"')
        ->and($html)->not->toContain('data-pedido-pago="'.$ajeno->id.'"');
});

test('el detalle ofrece el botón en la cabecera y en el bloque Pago / Cartera, con un solo modal', function () {
    $admin = pagb_asesor(PAGK_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    $html = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]))->assertOk()->getContent();

    expect(substr_count($html, 'data-pedido-pago="'.$pedido->id.'"'))->toBe(2)
        ->and(substr_count($html, '<v-registrar-pago'))->toBe(1)
        ->and($html)->toContain('data-bloque-cartera');

    // Pedido cubierto: ni botón ni modal.
    pagk_pagar($this, $admin, $pedido->id, '500000');
    $cubierto = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]))->assertOk()->getContent();

    expect($cubierto)->not->toContain('data-pedido-pago=')
        ->and($cubierto)->not->toContain('<v-registrar-pago');
});
