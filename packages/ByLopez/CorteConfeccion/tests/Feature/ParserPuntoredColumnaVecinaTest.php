<?php

use ByLopez\CorteConfeccion\Comprobantes\ParserTextoComprobante;

/*
| v3.4: comprobante de corresponsal Puntored / DaviPlata fotografiado sobre una pantalla con otra columna al lado. Texto OCR
| real ANONIMIZADO (nombre, telefonos, codigos y numeros cambiados). Dos errores de lectura: el «$» pegado se lee «5»
| («$380,000» → «5380,000») y el OCR antepone numeros de la columna vecina a las etiquetas.
*/

function puntored_texto(): string
{
    return <<<'TXT'
DVplatao
1234509876
1037365 Puntored no te cobra por esta transacción
Puntored
Corresponsal Bancario Daviplata
321456456 TRANSACCIÓN EXITOSA
Fecha 2026-12-23
Hora 13:27:55
Comercio 400001
3001234567 Pto. Venta 200002
Operación Depósito Daviplata
Número T278
Daviplata
5380,000 Valor 5380,000
Costo so
20 Transacción
Total 5380,000
380,001 Aprobación 1234509876
Usuario de ANA PEREZ
Venta
Talón 260001
Linea de atención personalizada 4688 |
Mensaje de texto: 855888 |
BANCO DAVIVIENDA S.A.
VIGILADO SUPERINTENDENCIA
FINANCIERA DE COLOMBIA
TXT;
}

test('Puntored/DaviPlata con columna vecina y «$» leído como «5»: valor, fecha, hora, plataforma y aprobación correctos', function () {
    $b = (new ParserTextoComprobante)->parsear(puntored_texto());

    expect((float) $b->valor)->toBe(380000.0)
        ->and($b->fecha)->toBe('2026-12-23')
        ->and(substr((string) $b->hora, 0, 5))->toBe('13:27')
        ->and($b->medio)->toBe('DaviPlata')
        ->and($b->referencia ?? $b->autorizacion)->toBe('1234509876')
        ->and(implode(' | ', $b->advertencias))->toContain('se leyó como «5» o «S»');
});

test('importes legítimos no se tocan: $5,380,000, 5380 sin separador, $ 380.000 y 1.500.000', function (string $linea, float $esperado) {
    $b = (new ParserTextoComprobante)->parsear("Transferencia exitosa\nValor {$linea}\nFecha 2026-12-23");

    expect((float) $b->valor)->toBe($esperado)
        ->and(implode(' | ', $b->advertencias))->not->toContain('se leyó como');
})->with([
    ['$5,380,000', 5380000.0],
    ['5380', 5380.0],
    ['$ 380.000', 380000.0],
    ['1.500.000', 1500000.0],
    ['$ 5.380.000,00', 5380000.0],
]);

test('el «$» leído como «S» también se corrige y se avisa', function () {
    $b = (new ParserTextoComprobante)->parsear("Transferencia exitosa\nValor S380.000\nFecha 2026-12-23");

    expect((float) $b->valor)->toBe(380000.0)
        ->and(implode(' | ', $b->advertencias))->toContain('se leyó como «5» o «S»');
});

test('un número suelto al inicio solo se descarta si lo sigue una etiqueta conocida', function () {
    $b = (new ParserTextoComprobante)->parsear("Pago exitoso\n77 Valor $ 50.000\n3001234567 Pto. Venta 200002\nFecha 2026-12-23\n99 Aprobación 445566");

    expect((float) $b->valor)->toBe(50000.0)
        ->and($b->referencia ?? $b->autorizacion)->toBe('445566');
});
