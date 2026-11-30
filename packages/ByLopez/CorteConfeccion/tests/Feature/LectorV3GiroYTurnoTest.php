<?php

use ByLopez\CorteConfeccion\Comprobantes\LectorTesseract;
use ByLopez\CorteConfeccion\Comprobantes\LecturaComprobanteException;

/*
| Analizador v3 en el lector: (1) giro de 90 grados SOLO cuando falta la plataforma, y solo se acepta el NOMBRE LEGAL de la entidad
| que emite («Banco X S.A.»), nunca la que recibe; (2) una lectura a la vez (turno). Imagenes sinteticas dibujadas aqui.
*/

function v3_lector(array $extra = []): LectorTesseract
{
    return new LectorTesseract(array_merge((array) config('corteconfeccion.comprobantes'), ['espera_ocupado' => 0], $extra));
}

/** Comprobante sin entidad en el texto horizontal y, opcionalmente, un texto vertical en el margen derecho. */
function v3_imagen(?string $vertical, array $lineas = ['Compra exitosa', 'Valor', '$ 74.900,00', 'Fecha y hora de la transacción', 'Noviembre 27 de 2026 - 09:18 a.m.', 'Número de aprobación', '111122223333']): ?string
{
    $fuente = 'C:\Windows\Fonts\arial.ttf';

    if (! function_exists('imagettftext') || ! is_file($fuente)) {
        return null;
    }

    $img = imagecreatetruecolor(860, 120 + count($lineas) * 70);
    imagefill($img, 0, 0, imagecolorallocate($img, 255, 255, 255));
    $negro = imagecolorallocate($img, 20, 10, 40);

    foreach ($lineas as $i => $l) {
        imagettftext($img, 30, 0, 40, 90 + $i * 70, $negro, $fuente, $l);
    }

    if ($vertical !== null) {
        imagettftext($img, 26, 90, 820, 60 + count($lineas) * 70, $negro, $fuente, $vertical);
    }

    ob_start();
    imagepng($img);

    return (string) ob_get_clean();
}

test('falta la plataforma y el margen dice «Banco Davivienda S.A.»: se completa como entidad emisora, con aviso', function () {
    $png = v3_imagen('Banco Davivienda S.A.');

    if ($png === null || ! v3_lector()->disponible()) {
        $this->markTestSkipped('Tesseract o la fuente de pruebas no estan disponibles.');
    }

    $b = v3_lector()->leer($png, 'image/png', 'c.png')[0];

    expect($b->medio)->toBe('Davivienda')
        ->and(implode(' | ', $b->advertencias))->toContain('plataforma tomada del texto vertical');
});

test('una mención suelta de la entidad (sin la forma legal «Banco … S.A.») no basta: queda por verificar', function () {
    $png = v3_imagen('Davivienda');

    if ($png === null || ! v3_lector()->disponible()) {
        $this->markTestSkipped('Tesseract o la fuente de pruebas no estan disponibles.');
    }

    $b = v3_lector()->leer($png, 'image/png', 'c.png')[0];

    expect($b->medio)->toBeNull()->and($b->advertencias)->toContain('medio no identificado');
});

test('si el texto vertical nombra a la entidad que RECIBE, no se toma como plataforma', function () {
    $png = v3_imagen('Banco Bancolombia S.A.', ['Transferencia exitosa', 'Valor', '$ 50.000,00', 'Banco destino', 'Bancolombia', 'Fecha', '27/11/2026', 'Comprobante No. 0000777']);

    if ($png === null || ! v3_lector()->disponible()) {
        $this->markTestSkipped('Tesseract o la fuente de pruebas no estan disponibles.');
    }

    $b = v3_lector()->leer($png, 'image/png', 'c.png')[0];

    expect($b->bancoDestino)->toBe('Bancolombia')->and($b->medio)->toBeNull();
});

test('con el giro desactivado no se intenta', function () {
    $png = v3_imagen('Banco Davivienda S.A.');

    if ($png === null || ! v3_lector()->disponible()) {
        $this->markTestSkipped('Tesseract o la fuente de pruebas no estan disponibles.');
    }

    expect(v3_lector(['girar' => false])->leer($png, 'image/png', 'c.png')[0]->medio)->toBeNull();
});

test('turno ocupado: con otra lectura en curso responde «ocupado» sin leer (el registro sigue a mano)', function () {
    if (! v3_lector()->disponible()) {
        $this->markTestSkipped('Tesseract no esta instalado.');
    }

    $ocupado = fopen(v3_lector()->rutaTurno(1), 'c');
    flock($ocupado, LOCK_EX);

    try {
        expect(fn () => v3_lector(['concurrencia' => 1])->leer('x', 'image/png', 'c.png'))
            ->toThrow(LecturaComprobanteException::class, 'ocupado');
    } finally {
        flock($ocupado, LOCK_UN);
        fclose($ocupado);
    }
});

test('el turno vive dentro del sitio, no en /tmp; si su carpeta no se puede usar, lee sin turno', function () {
    expect(v3_lector()->rutaTurno(1))->toStartWith(storage_path('framework'))
        ->and(v3_lector()->rutaTurno(1))->not->toContain(sys_get_temp_dir().DIRECTORY_SEPARATOR.'bylopez-lector');

    // Un archivo (no carpeta) en la ruta de turnos: fopen falla y no debe quedar «ocupado» para siempre.
    $bloqueo = tempnam(sys_get_temp_dir(), 'turnos');
    $lector = v3_lector(['turnos' => $bloqueo.DIRECTORY_SEPARATOR.'no-es-carpeta', 'espera_ocupado' => 2]);
    $metodo = new ReflectionMethod($lector, 'ocuparTurno');
    $metodo->setAccessible(true);

    try {
        $inicio = microtime(true);
        expect($metodo->invoke($lector))->toBeNull()->and(microtime(true) - $inicio)->toBeLessThan(1.0);
    } finally {
        @unlink($bloqueo);
    }
});
