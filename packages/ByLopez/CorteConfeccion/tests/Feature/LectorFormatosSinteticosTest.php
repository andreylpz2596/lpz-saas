<?php

use ByLopez\CorteConfeccion\Comprobantes\ParserTextoComprobante;

/*
| Regresion del analizador con los formatos reales REPRODUCIDOS con datos ficticios (Fixtures/ComprobantesSinteticos.php).
| Cada campo correcto hoy queda fijado; los de `brechas_v2` quedan como `todo` (objetivo del analizador v3). La referencia es
| un campo de primera clase: un comprobante con el importe bien y la referencia mal NO cuenta como reconocido.
*/

$casos = require __DIR__.'/../Fixtures/ComprobantesSinteticos.php';

function lfs_campo($b, string $k): ?string
{
    return match ($k) {
        'medio' => $b->medio, 'valor' => $b->valor, 'fecha' => $b->fecha, 'hora' => $b->hora,
        'referencia' => $b->referencia ?? $b->autorizacion, 'origen' => $b->bancoOrigen, 'destino' => $b->bancoDestino,
    };
}

foreach ($casos as $nombre => $caso) {
    test("formato {$nombre}: campos que el v2 ya resuelve", function () use ($caso) {
        $b = (new ParserTextoComprobante)->parsear($caso['texto']);

        foreach ($caso['esperado'] as $campo => $esperado) {
            if (in_array($campo, $caso['brechas_v2'], true)) {
                continue;
            }

            $leido = lfs_campo($b, $campo);

            if (in_array($campo, ['medio', 'origen', 'destino'], true) && $esperado !== null) {
                expect(mb_strtolower((string) $leido))->toContain(mb_strtolower($esperado));
            } elseif ($campo === 'hora' && $esperado !== null) {
                expect(str_starts_with($esperado, (string) $leido) && $leido !== null)->toBeTrue("hora: {$leido}");
            } else {
                expect($leido)->toBe($esperado, $campo);
            }
        }
    });

    foreach ($caso['brechas_v2'] as $campo) {
        test("v3 · formato {$nombre}: {$campo}")->todo();
    }
}
