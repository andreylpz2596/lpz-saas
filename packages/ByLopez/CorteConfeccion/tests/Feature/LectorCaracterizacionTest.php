<?php

use ByLopez\CorteConfeccion\Comprobantes\ParserTextoComprobante;

/*
| Fase B1 del lector centralizado (docs/LECTOR_COMPROBANTES_CENTRALIZADO.md §2 y §13). Caracteriza lo que el parser YA hace bien,
| como red de seguridad antes de cualquier cambio (analizadores por proveedor, candidatos de referencia). Textos sinteticos.
| Las brechas de la Fase A se resolvieron en el analizador v3 y se prueban en LectorFormatosSinteticosTest.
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

test('interbancaria: CUS como referencia; origen y destino en la misma linea (v3)', function () {
    $b = lc_parsear("Transferencia interbancaria\nBanco origen Davivienda\nBanco destino Bancolombia\nValor \$ 300.000\nCUS 2026112901234\nFecha 29/11/2026");

    expect($b->referencia)->toBe('2026112901234')->and($b->medio)->toBe('Davivienda')
        ->and($b->bancoOrigen)->toBe('Davivienda')->and($b->bancoDestino)->toBe('Bancolombia');
});

test('varios importes: saldo y costo no son el valor; el importe repetido cuenta una vez', function () {
    $b = lc_parsear("Nequi\nSaldo disponible\n\$ 9.999.999\nValor\n\$ 181.100\nCosto de la transacción\n\$ 0\nTotal\n\$ 181.100\nReferencia\nM00112233");

    expect($b->valor)->toBe('181100.00')->and($b->referencia)->toBe('M00112233');
});

test('v3 · codigo M sin etiqueta en un comprobante Nequi: se propone con aviso', function () {
    $b = lc_parsear("Nequi\nComprobante de pago\n\$ 50.000\nM98765432\n29 de noviembre de 2026");

    expect($b->referencia)->toBe('M98765432')->and($b->advertencias)->toContain('referencia tomada sin etiqueta: verifica');
});


test('v3 · «p. m.» leido por el OCR como «p.n» o «p.rn» sigue siendo de la tarde; «a nombre» no es a. m.', function () {
    expect(lc_parsear("Nequi\nFecha\n14 de noviembre de 2026 a las 03:25 p.n\nReferencia\nM0012345")->hora)->toBe('15:25')
        ->and(lc_parsear("Nequi\nFecha\n14 de noviembre de 2026 a las 03:25 p.rn.\nReferencia\nM0012345")->hora)->toBe('15:25')
        ->and(lc_parsear("Nequi\nFecha\n14 de noviembre de 2026 a las 12:10 a. m.\nReferencia\nM0012345")->hora)->toBe('00:10')
        ->and(lc_parsear("Nequi\nFecha 14/11/2026 03:25 a nombre de Persona\nReferencia\nM0012345")->hora)->toBe('03:25');
});
