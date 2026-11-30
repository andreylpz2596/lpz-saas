<?php

use ByLopez\CorteConfeccion\Comprobantes\ParserTextoComprobante;

/*
| Regresion del analizador v3 con los formatos reales REPRODUCIDOS con datos ficticios (Fixtures/ComprobantesSinteticos.php).
| La referencia es un campo de primera clase: un comprobante con el importe bien y la referencia mal NO cuenta como reconocido.
*/

$casos = require __DIR__.'/../Fixtures/ComprobantesSinteticos.php';

function lfs_campo($b, string $k): ?string
{
    return match ($k) {
        'medio' => $b->medio, 'valor' => $b->valor, 'fecha' => $b->fecha, 'hora' => $b->hora, 'red' => $b->red,
        'referencia' => $b->referencia ?? $b->autorizacion, 'origen' => $b->bancoOrigen, 'destino' => $b->bancoDestino,
    };
}

foreach ($casos as $nombre => $caso) {
    test("formato {$nombre}", function () use ($caso) {
        $b = (new ParserTextoComprobante)->parsear($caso['texto']);

        foreach ($caso['esperado'] as $campo => $esperado) {
            $leido = lfs_campo($b, $campo);

            if (in_array($campo, ['medio', 'origen', 'destino'], true) && $esperado !== null) {
                expect(mb_strtolower((string) $leido))->toContain(mb_strtolower($esperado));
            } elseif ($campo === 'hora' && $esperado !== null) {
                expect($leido !== null && str_starts_with($esperado, $leido))->toBeTrue("hora leida: {$leido}");
            } else {
                expect($leido)->toBe($esperado, $campo);
            }
        }

        if (isset($caso['debe_avisar'])) {
            expect(implode(' | ', $b->advertencias))->toContain($caso['debe_avisar']);
        }

        // El original leido por el OCR se conserva en los candidatos (nunca se convierte a entero).
        foreach ($b->candidatos as $c) {
            expect($c['original'])->toBeString()->and($c['normalizado'])->toBeString();
        }
    });
}
