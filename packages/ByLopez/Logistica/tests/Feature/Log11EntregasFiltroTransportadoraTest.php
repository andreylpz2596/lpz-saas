<?php

use ByLopez\Logistica\Services\Entregas\ConsultaEntregaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use Webkul\Sales\Repositories\ShipmentRepository;

// Fixtures de pedido / admin reutilizados de VentasAsesor (solo datos de prueba, lpz_saas_testing).
require_once __DIR__.'/../../../VentasAsesor/tests/helpersRt04b1a.php';
require_once __DIR__.'/../../../VentasAsesor/tests/helpersFase03b.php';

uses(TestCase::class);

/*
| LOG-11 — bandeja de Entregas: filtro por transportadora, numero de pedido que abre el pedido en otra pestaña y
| antigüedad del despacho. Solo lectura; cada prueba compara SUS pedidos (ids de la corrida), no totales de la base.
*/

function log11_envio(string $transportadora): array
{
    Mail::fake();
    ['pedido' => $pedido, 'item' => $item] = rt04b1a_pedido();
    $item->update(['qty_ordered' => 2, 'qty_shipped' => 0]);
    $envio = app(ShipmentRepository::class)->create(['order_id' => $pedido->id, 'shipment' => [
        'carrier_title' => $transportadora, 'track_number' => 'GUIA-'.uniqid(), 'source' => 1,
        'items' => [$item->id => [1 => 2]],
    ]]);

    return ['pedido' => $pedido, 'envio' => $envio->fresh()];
}

test('LOG-11a el filtro por transportadora deja solo los envios de esa transportadora', function () {
    $propio = log11_envio('BYLOPEZ');
    $inter = log11_envio('INTER_RAPIDISIMO');
    $admin = f03b_admin('all');

    expect($propio['envio']->carrier_code)->toBe('BYLOPEZ')->and($inter['envio']->carrier_code)->toBe('INTER_RAPIDISIMO');

    $fila = fn ($e) => 'data-envio="'.$e['envio']->id.'"';

    $soloInter = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['transportadora' => 'INTER_RAPIDISIMO']))->assertOk()->getContent();
    expect($soloInter)->toContain($fila($inter))->and($soloInter)->not->toContain($fila($propio))
        ->and($soloInter)->toContain('data-filtro="transportadora"')
        ->and($soloInter)->toMatch('#<option value="INTER_RAPIDISIMO"\s+selected#');

    $soloPropio = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['transportadora' => 'BYLOPEZ']))->assertOk()->getContent();
    expect($soloPropio)->toContain($fila($propio))->and($soloPropio)->not->toContain($fila($inter));

    // Un codigo que no tiene despachos (o inventado) se ignora: se ve todo, nada se rompe.
    $todo = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['transportadora' => "X' OR 1=1"]))->assertOk()->getContent();
    expect($todo)->toContain($fila($propio))->and($todo)->toContain($fila($inter));
});

test('LOG-11b la lista de transportadoras del filtro cuenta envios con pendientes y agrupa los sin codigo', function () {
    log11_envio('INTER_RAPIDISIMO');
    $libre = log11_envio('Mensajero de confianza '.uniqid());

    expect($libre['envio']->carrier_code)->toBeNull();

    $lista = app(ConsultaEntregaService::class)->transportadorasConEnvios();
    expect($lista)->toHaveKey('INTER_RAPIDISIMO')->and($lista['INTER_RAPIDISIMO'])->toBeGreaterThan(0)
        ->and($lista)->toHaveKey(ConsultaEntregaService::SIN_TRANSPORTADORA);

    $admin = f03b_admin('all');
    $html = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['transportadora' => ConsultaEntregaService::SIN_TRANSPORTADORA]))->assertOk()->getContent();
    expect($html)->toContain('data-envio="'.$libre['envio']->id.'"');
});

test('LOG-11c el numero de pedido abre el detalle del pedido en otra pestaña y muestra la antigüedad del despacho', function () {
    $e = log11_envio('BYLOPEZ');
    DB::table('shipments')->where('id', $e['envio']->id)->update(['created_at' => now()->subDays(4)]);
    $admin = f03b_admin('all');

    $html = $this->actingAs($admin, 'admin')->get(route('admin.logistica.entregas.index', ['q' => $e['pedido']->increment_id]))->assertOk()->getContent();
    $url = e(route('admin.ventas_asesor.pedidos.index', ['pedido' => $e['pedido']->id]));

    expect($html)->toContain('href="'.$url.'" target="_blank" rel="noopener"')
        ->and($html)->toContain('data-logistica="abrir-pedido"')
        ->and($html)->toContain('data-antiguedad="4"')
        ->and($html)->toContain('lg-antiguedad--alerta');
});
