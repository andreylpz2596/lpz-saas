<?php

use Tests\TestCase;

require_once __DIR__.'/../helpersPagB.php';

uses(TestCase::class);

/*
| PAG-M · bandeja de pagos: el medio de cobro se distingue por color (efectivo / transferencia) y quien registro
| se ve con sus iniciales. Solo visual; datos ficticios.
*/

test('la bandeja pinta cada pago con el color de su medio y las iniciales de quien lo registró', function () {
    pag_linea_base();
    pagb_corte('2000-01-01');

    $revisor = pagb_asesor(['ventas_asesor', 'ventas_asesor.cartera', 'ventas_asesor.cartera.revisar', 'ventas_asesor.cartera.view_all']);
    $registra = pagb_asesor(['ventas_asesor']);
    $registra->forceFill(['name' => 'ANA PRUEBA VISUAL'])->save();

    $cliente = pagb_cliente();
    $pedido = pagb_pedido($cliente, 500000);
    $efectivo = pagb_pago($cliente, ['monto' => 212500, 'medio_cobro' => 'efectivo', 'referencia' => null, 'referencia_normalizada' => null, 'registrado_por_admin_id' => $registra->id]);
    $transferencia = pagb_pago($cliente, ['monto' => 200000, 'plataforma' => 'nequi', 'referencia' => 'M00000001', 'referencia_normalizada' => 'M00000001', 'registrado_por_admin_id' => $registra->id]);
    pagb_aplicar($efectivo, $pedido, 212500);
    pagb_aplicar($transferencia, $pedido, 200000);

    $html = $this->actingAs($revisor, 'admin')->get(route('admin.ventas_asesor.cartera.index', ['registrador' => $registra->id]))->assertOk()->getContent();

    if ($ruta = env('PAGM_VOLCAR_HTML')) {
        file_put_contents($ruta, $html);
    }

    expect($html)
        ->toContain('data-pago-card="'.$efectivo->id.'"')
        ->toMatch('#va-pago-card--efectivo[^>]*data-pago-card="'.$efectivo->id.'"#')
        ->toMatch('#va-pago-card--transferencia[^>]*data-pago-card="'.$transferencia->id.'"#')
        ->toContain('class="va-medio va-medio--efectivo" data-medio="efectivo"')
        ->toContain('class="va-medio va-medio--transferencia" data-medio="transferencia"')
        ->toContain('<span class="va-plataforma">Nequi</span>')
        ->toContain('>AV</span>')
        ->toContain('Ana Prueba Visual');
});
