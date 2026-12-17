<?php

namespace ByLopez\CorteConfeccion\Comprobantes;

/**
 * Endereza una foto JPEG segun su orientacion EXIF ANTES del OCR.
 *
 * Los telefonos guardan muchas fotos con los pixeles «acostados» y una marca EXIF que indica como mostrarlas (orientacion 6 =
 * girar 90 grados). Tesseract y GD leen los pixeles e ignoran esa marca: el texto queda de lado y la lectura sale sin datos
 * (benchmark 16-dic-2026: 22 de 34 fotos reales tenian orientacion 6; enderezadas, 32 de 34 dieron datos).
 *
 * El formulario normalmente ya envia la foto derecha (el navegador aplica EXIF al reducirla en canvas). Esto es el RESPALDO
 * del servidor para cuando llega el original: reintentar la lectura de un soporte guardado, o una reduccion fallida.
 *
 *  - Solo actua con una orientacion EXIF explicita que pida girar o voltear (2 a 8). Sin EXIF, con orientacion 1, PNG, PDF o
 *    un JPEG ya normalizado por el navegador (canvas no conserva EXIF), devuelve null y el contenido original sigue intacto.
 *  - No adivina giros: sin informacion EXIF confiable no se toca la imagen.
 *  - Al enderezar, reduce a 2200 px de lado mayor (lo mismo que hace el navegador; medido como lo mejor para Tesseract) y
 *    entrega PNG, sin perdida: recomprimir en JPEG puede borrar un digito (pago 168).
 */
class OrientacionExif
{
    /** Lado mayor tras enderezar, igual al de la copia que prepara el navegador. */
    public const LADO_MAX = 2200;

    /** Por encima de estos pixeles no se decodifica (memoria de GD: ~5 bytes por pixel). */
    public const MAX_PIXELES = 40_000_000;

    /**
     * Imagen enderezada (PNG), o null si no hay nada que corregir o no se puede (se usa el original).
     *
     * @return ?array{contenido: string, mime: string, orientacion: int}
     */
    public static function normalizar(string $contenido, string $mime): ?array
    {
        if (! in_array(strtolower($mime), ['image/jpeg', 'image/jpg', 'image/pjpeg'], true)) {
            return null;
        }

        $orientacion = self::orientacion($contenido);

        if ($orientacion < 2 || $orientacion > 8 || ! function_exists('imagecreatefromstring')) {
            return null;
        }

        $tam = @getimagesizefromstring($contenido);

        if (! $tam || $tam[0] * $tam[1] > self::MAX_PIXELES) {
            return null;
        }

        $img = @imagecreatefromstring($contenido);

        if (! $img) {
            return null;
        }

        // imagerotate gira en sentido ANTIHORARIO: 270 = 90 grados horario.
        $img = match ($orientacion) {
            2 => self::voltear($img),
            3 => imagerotate($img, 180, 0),
            4 => self::voltear(imagerotate($img, 180, 0)),
            5 => self::voltear(imagerotate($img, 270, 0)),
            6 => imagerotate($img, 270, 0),
            7 => self::voltear(imagerotate($img, 90, 0)),
            8 => imagerotate($img, 90, 0),
        };

        if (! $img) {
            return null;
        }

        $escala = self::LADO_MAX / max(imagesx($img), imagesy($img));

        if ($escala < 1) {
            $reducida = imagescale($img, max(1, (int) round(imagesx($img) * $escala)), max(1, (int) round(imagesy($img) * $escala)), IMG_BICUBIC);
            $img = $reducida ?: $img;
        }

        ob_start();
        imagepng($img, null, 1);

        return ['contenido' => (string) ob_get_clean(), 'mime' => 'image/png', 'orientacion' => $orientacion];
    }

    /**
     * Orientacion EXIF (etiqueta 0x0112) de un JPEG: 1 a 8, o 0 si no tiene o no se puede leer.
     * Lectura directa de los bytes: no depende de la extension exif de PHP.
     */
    public static function orientacion(string $contenido): int
    {
        $n = strlen($contenido);

        if ($n < 4 || substr($contenido, 0, 2) !== "\xFF\xD8") {
            return 0;
        }

        $p = 2;

        while ($p + 4 <= $n) {
            if ($contenido[$p] !== "\xFF") {
                return 0;
            }

            $marcador = ord($contenido[$p + 1]);

            // Relleno o inicio de la imagen comprimida: ya no hay mas metadatos.
            if ($marcador === 0xFF) {
                $p++;

                continue;
            }

            if ($marcador === 0xDA || $marcador === 0xD9) {
                return 0;
            }

            $largo = unpack('n', substr($contenido, $p + 2, 2))[1];

            if ($largo < 2) {
                return 0;
            }

            if ($marcador === 0xE1 && substr($contenido, $p + 4, 6) === "Exif\0\0") {
                return self::orientacionTiff(substr($contenido, $p + 10, $largo - 8));
            }

            $p += 2 + $largo;
        }

        return 0;
    }

    /** Busca la orientacion en el primer IFD del bloque TIFF del EXIF. */
    protected static function orientacionTiff(string $tiff): int
    {
        $orden = substr($tiff, 0, 2);

        if ($orden !== 'II' && $orden !== 'MM') {
            return 0;
        }

        $le = $orden === 'II';
        $u16 = fn (int $o) => $o + 2 <= strlen($tiff) ? unpack($le ? 'v' : 'n', substr($tiff, $o, 2))[1] : null;
        $u32 = fn (int $o) => $o + 4 <= strlen($tiff) ? unpack($le ? 'V' : 'N', substr($tiff, $o, 4))[1] : null;

        $ifd = $u32(4);
        $entradas = $ifd === null ? null : $u16($ifd);

        if ($entradas === null) {
            return 0;
        }

        for ($i = 0; $i < $entradas; $i++) {
            $e = $ifd + 2 + 12 * $i;

            if ($u16($e) === 0x0112) {
                $valor = (int) $u16($e + 8);

                return $valor >= 1 && $valor <= 8 ? $valor : 0;
            }
        }

        return 0;
    }

    protected static function voltear($img)
    {
        if ($img) {
            imageflip($img, IMG_FLIP_HORIZONTAL);
        }

        return $img;
    }
}
