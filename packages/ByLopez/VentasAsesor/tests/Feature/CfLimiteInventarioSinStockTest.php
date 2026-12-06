<?php

use ByLopez\VentasAsesor\Support\Autoservicio\LimiteInventarioCliente;

// Alerta «talla sin stock» del resumen en autoservicio: el cliente recibe la marca, nunca las cifras internas.

test('CF-SS-1 linea con faltante: marca sinStockSuficiente y disponibilidad limitada, sin abastecimiento', function () {
    $linea = LimiteInventarioCliente::sanear([
        'cartItemId' => 9, 'cantidad' => 3, 'stockVendible' => 0,
        'abastecimiento' => ['solicitado' => 3, 'disponibleInmediato' => 0, 'faltanteInmediato' => 3, 'enProduccion' => null, 'porFabricar' => null],
    ]);

    expect($linea['sinStockSuficiente'])->toBeTrue()
        ->and($linea)->not->toHaveKey('abastecimiento')
        ->and($linea['disponibilidad']['nivel'])->toBe('agotado');
});

test('CF-SS-2 linea cubierta: marca en false; stock alto sigue tope 10', function () {
    $linea = LimiteInventarioCliente::sanear([
        'cantidad' => 2, 'stockVendible' => 40,
        'abastecimiento' => ['solicitado' => 2, 'disponibleInmediato' => 2, 'faltanteInmediato' => 0, 'enProduccion' => null, 'porFabricar' => null],
    ]);

    expect($linea['sinStockSuficiente'])->toBeFalse()
        ->and($linea['stockVendible'])->toBe(11)
        ->and($linea['disponibilidad']['nivel'])->toBe('mas_de_10');
});

test('CF-SS-3 sin abastecimiento no se inventa la marca', function () {
    expect(LimiteInventarioCliente::sanear(['cantidad' => 1, 'stockVendible' => 5]))->not->toHaveKey('sinStockSuficiente');
});
