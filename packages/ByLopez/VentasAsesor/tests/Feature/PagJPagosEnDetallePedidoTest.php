<?php

use ByLopez\VentasAsesor\Services\Cartera\BandejaPagosService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| PAG-J · detalle del pedido: lista de pagos registrados (medio y plataforma, referencia, estado, quién lo registró) con la
| miniatura del comprobante, que se abre en otra pestaña (en línea). Solo lectura y con el alcance de Cartera. Imágenes sintéticas.
*/

const PAGJ_PERMISOS = ['ventas_asesor', 'ventas_asesor.pedidos', 'ventas_asesor.pedidos.view_all', 'ventas_asesor.cartera', 'ventas_asesor.cartera.registrar', 'ventas_asesor.cartera.view_all'];

beforeEach(function () {
    pag_linea_base();
    pagb_corte('2000-01-01');
    Storage::fake('private');
});

function pagj_registrar($prueba, object $admin, int $pedidoId, array $extra = []): int
{
    return (int) $prueba->actingAs($admin, 'admin')->post(
        route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedidoId]),
        array_merge([
            'monto' => '100000', 'medio_cobro' => 'transferencia', 'plataforma' => 'nequi', 'referencia' => 'M0012345',
            'fecha_pago' => now()->toDateString(), 'idempotency_key' => 'pagj-'.uniqid(),
            'comprobante' => UploadedFile::fake()->image('comprobante-20261130-150515.png', 40, 60),
        ], $extra),
        ['Accept' => 'application/json'],
    )->assertCreated()->json('pago_id');
}

test('el detalle del pedido lista el pago con medio, plataforma, referencia, estado, quién lo registró y la miniatura del comprobante', function () {
    $admin = pagb_asesor(PAGJ_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    $pagoId = pagj_registrar($this, $admin, $pedido->id);

    $pagos = app(BandejaPagosService::class)->delPedido($admin, $pedido->id);

    expect($pagos)->toHaveCount(1)
        ->and($pagos[0]['id'])->toBe($pagoId)
        ->and($pagos[0]['aplicado'])->toBe(100000.0)
        ->and($pagos[0]['medio'])->toContain('Nequi')
        ->and($pagos[0]['referencia'])->toBe('M0012345')
        ->and($pagos[0]['comprobantes'])->toHaveCount(1)
        ->and($pagos[0]['comprobantes'][0]['es_imagen'])->toBeTrue()
        ->and($pagos[0]['comprobantes'][0]['url_ver'])->toContain('ver=1');

    $html = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]))->assertOk()->getContent();

    expect($html)->toContain('data-pagos-pedido')
        ->toContain('data-pago-pedido="'.$pagoId.'"')
        ->toContain('data-pago-miniatura')
        ->toContain('data-pago-estado="sin_revisar"')
        ->toContain('M0012345')
        ->toContain('Nequi')
        ->toContain('target="_blank"');

    // Los estilos van en el <head>: Vue monta el panel sobre el contenido y descarta las etiquetas <style> que hay dentro
    // (en producción la lista salió sin estilos). Una sola vez aunque el parcial se incluya varias veces.
    $head = substr($html, 0, (int) strpos($html, '</head>'));
    $cuerpo = substr($html, (int) strpos($html, '</head>'));
    expect($head)->toContain('.vpp-pago {')
        ->and($cuerpo)->not->toContain('.vpp-pago {')
        ->and(substr_count($html, '.vpp__cab {'))->toBe(1);
});

test('«Ver comprobante» lo muestra en el navegador (en línea); sin «ver» se descarga como antes', function () {
    $admin = pagb_asesor(PAGJ_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    pagj_registrar($this, $admin, $pedido->id);

    $comprobante = app(BandejaPagosService::class)->delPedido($admin, $pedido->id)[0]['comprobantes'][0];

    $enLinea = $this->actingAs($admin, 'admin')->get($comprobante['url_ver'])->assertOk();
    expect($enLinea->headers->get('Content-Type'))->toBe('image/png')
        ->and((string) $enLinea->headers->get('Content-Disposition'))->toStartWith('inline')
        ->and($enLinea->headers->get('X-Content-Type-Options'))->toBe('nosniff');

    $descarga = $this->actingAs($admin, 'admin')->get($comprobante['url_descargar'])->assertOk();
    expect((string) $descarga->headers->get('Content-Disposition'))->toStartWith('attachment');
});

test('quien solo ve su cartera no recibe pagos de pedidos ajenos ni puede abrir su comprobante', function () {
    $admin = pagb_asesor(PAGJ_PERMISOS);
    $otra = pagb_asesor(['ventas_asesor', 'ventas_asesor.view_own', 'ventas_asesor.cartera', 'ventas_asesor.cartera.view_own']);
    $pedido = pagb_pedido(pagb_cliente(), 500000);
    pagb_atribuir($pedido, $admin);
    pagj_registrar($this, $admin, $pedido->id);

    $comprobante = app(BandejaPagosService::class)->delPedido($admin, $pedido->id)[0]['comprobantes'][0];

    expect(app(BandejaPagosService::class)->delPedido($otra, $pedido->id))->toBe([]);
    $this->actingAs($otra, 'admin')->get($comprobante['url_ver'])->assertNotFound();
});

test('un pedido sin pagos no muestra la lista', function () {
    $admin = pagb_asesor(PAGJ_PERMISOS);
    $pedido = pagb_pedido(pagb_cliente(), 500000);

    expect(app(BandejaPagosService::class)->delPedido($admin, $pedido->id))->toBe([]);

    $html = $this->actingAs($admin, 'admin')->get(route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]))->assertOk()->getContent();
    expect($html)->not->toContain('data-pagos-pedido');
});
