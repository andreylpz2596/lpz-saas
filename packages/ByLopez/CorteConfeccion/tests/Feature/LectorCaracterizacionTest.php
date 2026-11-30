<?php

use ByLopez\CorteConfeccion\Comprobantes\ParserTextoComprobante;

/*
| Fase B1 del lector centralizado (docs/LECTOR_COMPROBANTES_CENTRALIZADO.md §2 y §13). Caracteriza lo que el parser YA hace bien,
| como red de seguridad antes de cualquier cambio (analizadores por proveedor, candidatos de referencia). Textos sinteticos.
| Las brechas conocidas quedan como `todo`: NO se fijan como comportamiento esperado.
*/

function lc_parsear(string $texto)
{
    return (new ParserTextoComprobante)->parsear($texto);
}

test('Nequi: referencia con M y celular etiquetado no se confunden', function () {
    $b = lc_parsear("Envío Realizado\nPara\nMaria Prueba\n¿Cuánto?\n\$ 181.100,00\nNúmero Nequi\n3001234567\nFecha\n29 de noviembre de 2026 a las 05:51 p. m.\nReferencia\nM12345678");

    expect($b->valor)->toBe('181100.00')->and($b->fecha)->toBe('2026-11-29')->and($b->hora)->toBe('17:51')
        ->and($b->medio)->toBe('Nequi')->and($b->referencia)->toBe('M12345678');
});

test('Bancolombia: comprobante con ceros iniciales se conserva como texto', function () {
    $b = lc_parsear("Bancolombia\nTransferencia exitosa\nComprobante No. 0000123456\nValor transferido: \$ 1.250.000,50\nFecha: 15/10/2026 04:20 p. m.\nCuenta destino 123-456789-01");

    expect($b->referencia)->toBe('0000123456')->and($b->valor)->toBe('1250000.50')->and($b->medio)->toBe('Bancolombia');
});

test('interbancaria: CUS como referencia; el medio sale de la primera entidad mencionada', function () {
    $b = lc_parsear("Transferencia interbancaria\nBanco origen Davivienda\nBanco destino Bancolombia\nValor \$ 300.000\nCUS 2026112901234\nFecha 29/11/2026");

    expect($b->referencia)->toBe('2026112901234')->and($b->medio)->toBe('Davivienda');
});

test('varios importes: saldo y costo no son el valor; el importe repetido cuenta una vez', function () {
    $b = lc_parsear("Nequi\nSaldo disponible\n\$ 9.999.999\nValor\n\$ 181.100\nCosto de la transacción\n\$ 0\nTotal\n\$ 181.100\nReferencia\nM00112233");

    expect($b->valor)->toBe('181100.00')->and($b->referencia)->toBe('M00112233');
});

test('codigo M sin etiqueta: hoy no se propone (se marca ilegible en vez de inventar)', function () {
    $b = lc_parsear("Nequi\nComprobante de pago\n\$ 50.000\nM98765432\n29 de noviembre de 2026");

    expect($b->referencia)->toBeNull()->and($b->advertencias)->toContain('referencia ilegible');
});

test('brecha: un celular sin etiqueta tras «Referencia» no debe tomarse como referencia')->todo();
test('brecha: Bre-B y «Código de la transacción» deben reconocerse (requiere formato real)')->todo();
test('brecha: «Banco origen X» / «Banco destino Y» en la misma linea deben llenar origen y destino (hoy quedan vacios)')->todo();
test('brecha: una fecha ambigua (ambos campos <= 12) debe advertirse')->todo();
