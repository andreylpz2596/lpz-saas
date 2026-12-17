<?php

use ByLopez\CorteConfeccion\Comprobantes\LectorTesseract;
use ByLopez\CorteConfeccion\Comprobantes\OrientacionExif;

/*
| Fotos con orientacion EXIF: el lector las endereza antes del OCR (respaldo del navegador). Sin EXIF, con orientacion 1, PNG o
| JPEG ya normalizado no se toca nada ni se gira a ciegas. Imagenes sinteticas; las «guardadas» se construyen pixel a pixel con
| la definicion del estandar EXIF (donde quedan la fila 0 y la columna 0), no con la tabla de giros que se prueba.
*/

/** Inserta un bloque APP1/EXIF con la orientacion dada justo despues del SOI de un JPEG. */
function exif_con_orientacion(string $jpeg, int $orientacion, bool $intel = false): string
{
    $tiff = $intel
        ? 'II*'."\0".pack('V', 8).pack('v', 1).pack('v', 0x0112).pack('v', 3).pack('V', 1).pack('v', $orientacion)."\0\0".pack('V', 0)
        : 'MM'."\0".'*'.pack('N', 8).pack('n', 1).pack('n', 0x0112).pack('n', 3).pack('N', 1).pack('n', $orientacion)."\0\0".pack('N', 0);
    $app1 = "Exif\0\0".$tiff;

    return substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);
}

function exif_jpeg($img): string
{
    ob_start();
    imagejpeg($img, null, 100);

    return (string) ob_get_clean();
}

/** Imagen «derecha» 60x40: bloque rojo arriba a la izquierda, azul arriba a la derecha, resto blanco. */
function exif_derecha()
{
    $d = imagecreatetruecolor(60, 40);
    imagefill($d, 0, 0, imagecolorallocate($d, 255, 255, 255));
    imagefilledrectangle($d, 0, 0, 19, 14, imagecolorallocate($d, 255, 0, 0));
    imagefilledrectangle($d, 40, 0, 59, 14, imagecolorallocate($d, 0, 0, 255));

    return $d;
}

/** Pixeles tal como los guardaria la camara para cada orientacion EXIF (S(x,y) = D(f(x,y))). */
function exif_guardada($d, int $o)
{
    $w = imagesx($d);
    $h = imagesy($d);
    $acostada = $o >= 5;
    $s = imagecreatetruecolor($acostada ? $h : $w, $acostada ? $w : $h);

    for ($y = 0; $y < imagesy($s); $y++) {
        for ($x = 0; $x < imagesx($s); $x++) {
            [$dx, $dy] = match ($o) {
                1 => [$x, $y],
                2 => [$w - 1 - $x, $y],
                3 => [$w - 1 - $x, $h - 1 - $y],
                4 => [$x, $h - 1 - $y],
                5 => [$y, $x],
                6 => [$w - 1 - $y, $x],
                7 => [$w - 1 - $y, $h - 1 - $x],
                8 => [$y, $h - 1 - $x],
            };
            imagesetpixel($s, $x, $y, imagecolorat($d, $dx, $dy));
        }
    }

    return $s;
}

function exif_color($img, int $x, int $y): string
{
    $c = imagecolorsforindex($img, imagecolorat($img, $x, $y));

    return match (true) {
        $c['red'] > 200 && $c['green'] < 80 && $c['blue'] < 80 => 'rojo',
        $c['blue'] > 200 && $c['red'] < 80 && $c['green'] < 80 => 'azul',
        $c['red'] > 200 && $c['green'] > 200 && $c['blue'] > 200 => 'blanco',
        default => 'otro',
    };
}

test('lee la orientacion EXIF en ambos ordenes de bytes y devuelve 0 sin EXIF o si no es JPEG', function () {
    $jpeg = exif_jpeg(exif_derecha());

    foreach ([1, 3, 6, 8] as $o) {
        expect(OrientacionExif::orientacion(exif_con_orientacion($jpeg, $o)))->toBe($o)
            ->and(OrientacionExif::orientacion(exif_con_orientacion($jpeg, $o, true)))->toBe($o);
    }

    ob_start();
    imagepng(exif_derecha());
    $png = (string) ob_get_clean();

    expect(OrientacionExif::orientacion($jpeg))->toBe(0)
        ->and(OrientacionExif::orientacion($png))->toBe(0)
        ->and(OrientacionExif::orientacion('no es una imagen'))->toBe(0)
        ->and(OrientacionExif::orientacion(substr(exif_con_orientacion($jpeg, 6), 0, 30)))->toBe(0);
});

test('cada orientacion EXIF (2 a 8) queda derecha: tamaño y esquinas como la imagen original', function (int $o) {
    $guardada = exif_con_orientacion(exif_jpeg(exif_guardada(exif_derecha(), $o)), $o);

    $r = OrientacionExif::normalizar($guardada, 'image/jpeg');

    expect($r)->not->toBeNull()
        ->and($r['mime'])->toBe('image/png')
        ->and($r['orientacion'])->toBe($o);

    $img = imagecreatefromstring($r['contenido']);

    expect([imagesx($img), imagesy($img)])->toBe([60, 40])
        ->and(exif_color($img, 9, 7))->toBe('rojo')
        ->and(exif_color($img, 50, 7))->toBe('azul')
        ->and(exif_color($img, 30, 30))->toBe('blanco');
})->with([2, 3, 4, 5, 6, 7, 8]);

test('sin nada que corregir no se toca la imagen: orientacion 1, sin EXIF, PNG, PDF o JPEG ya normalizado por el navegador', function () {
    $jpeg = exif_jpeg(exif_derecha());

    ob_start();
    imagepng(exif_derecha());
    $png = (string) ob_get_clean();

    expect(OrientacionExif::normalizar(exif_con_orientacion($jpeg, 1), 'image/jpeg'))->toBeNull()
        ->and(OrientacionExif::normalizar($jpeg, 'image/jpeg'))->toBeNull()
        ->and(OrientacionExif::normalizar($png, 'image/png'))->toBeNull()
        // Una foto acostada SIN EXIF no se gira a ciegas.
        ->and(OrientacionExif::normalizar(exif_jpeg(exif_guardada(exif_derecha(), 6)), 'image/jpeg'))->toBeNull()
        // Un PNG con bytes raros o un PDF tampoco.
        ->and(OrientacionExif::normalizar(exif_con_orientacion($jpeg, 6), 'application/pdf'))->toBeNull();
});

test('una foto grande enderezada se reduce a 2200 px de lado mayor, como la copia del navegador', function () {
    $acostada = imagecreatetruecolor(3000, 4000);
    imagefill($acostada, 0, 0, imagecolorallocate($acostada, 255, 255, 255));

    $r = OrientacionExif::normalizar(exif_con_orientacion(exif_jpeg($acostada), 6), 'image/jpeg');
    $tam = getimagesizefromstring($r['contenido']);

    expect([$tam[0], $tam[1]])->toBe([2200, 1650]);
});

test('lectura real: una foto acostada con EXIF 6 se lee igual que la derecha', function () {
    $fuente = 'C:\Windows\Fonts\arial.ttf';
    $lector = new LectorTesseract(array_merge((array) config('corteconfeccion.comprobantes'), ['espera_ocupado' => 0]));

    if (! function_exists('imagettftext') || ! is_file($fuente) || ! $lector->disponible()) {
        $this->markTestSkipped('Tesseract o la fuente de pruebas no estan disponibles.');
    }

    $lineas = ['Transferencia exitosa', 'Valor', '$ 74.900,00', 'Fecha', '27/11/2026', 'Comprobante No. 0000777'];
    $d = imagecreatetruecolor(860, 120 + count($lineas) * 70);
    imagefill($d, 0, 0, imagecolorallocate($d, 255, 255, 255));

    foreach ($lineas as $i => $l) {
        imagettftext($d, 30, 0, 40, 90 + $i * 70, imagecolorallocate($d, 20, 10, 40), $fuente, $l);
    }

    // Pixeles «acostados» como los guarda el telefono (orientacion 6 = la vista correcta es girarla 90 grados a la derecha).
    $acostada = exif_con_orientacion(exif_jpeg(imagerotate($d, 90, 0)), 6);

    $derecha = $lector->leer(exif_jpeg($d), 'image/jpeg', 'c.jpg')[0];
    $girada = $lector->leer($acostada, 'image/jpeg', 'c.jpg')[0] ?? null;

    expect($girada)->not->toBeNull()
        ->and($girada->valor)->toBe($derecha->valor)
        ->and((float) $girada->valor)->toBe(74900.0)
        ->and($girada->fecha)->toBe('2026-11-27')
        ->and($girada->referenciaNormalizada())->toBe($derecha->referenciaNormalizada());
});
