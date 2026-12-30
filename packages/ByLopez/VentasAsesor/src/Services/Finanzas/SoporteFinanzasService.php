<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Doc. 38 — soporte (foto o PDF de la factura, del recibo o de la transferencia) de un gasto o de un pago a una asesora. Se
 * guarda en el disco PRIVADO y solo se descarga por una ruta autorizada. El tipo real del contenido manda, no la extension.
 */
class SoporteFinanzasService
{
    public const DISCO = 'private';

    private const TIPOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    /** @return ?array{soporte_ruta: string, soporte_nombre: string, soporte_mime: string} */
    public function guardar(?UploadedFile $archivo, string $carpeta): ?array
    {
        if ($archivo === null) {
            return null;
        }

        if (! $archivo->isValid()) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El soporte no se pudo subir: inténtalo de nuevo.');
        }

        $maximoKb = (int) config('ventasasesor.finanzas.soporte_max_kb', 8192);

        if ($archivo->getSize() > $maximoKb * 1024) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El soporte pesa más de '.round($maximoKb / 1024).' MB.');
        }

        $mime = (string) $archivo->getMimeType();

        if (! isset(self::TIPOS[$mime])) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El soporte debe ser una foto (JPG, PNG, WEBP) o un PDF.');
        }

        $ruta = Storage::disk(self::DISCO)->putFileAs(
            'ventas-asesor/finanzas/'.$carpeta.'/'.now()->format('Y/m'),
            $archivo,
            Str::uuid().'.'.self::TIPOS[$mime],
        );

        if (! is_string($ruta) || $ruta === '') {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El soporte no se pudo guardar.');
        }

        return [
            'soporte_ruta' => $ruta,
            'soporte_nombre' => mb_substr($archivo->getClientOriginalName() ?: 'soporte.'.self::TIPOS[$mime], 0, 191),
            'soporte_mime' => $mime,
        ];
    }

    /** Borra un archivo recien guardado cuando la operacion que lo usaba fallo. */
    public function descartar(?array $soporte): void
    {
        if (! empty($soporte['soporte_ruta'])) {
            Storage::disk(self::DISCO)->delete($soporte['soporte_ruta']);
        }
    }

    public function descargar(?string $ruta, ?string $nombre, ?string $mime): StreamedResponse
    {
        abort_if($ruta === null || $ruta === '' || ! Storage::disk(self::DISCO)->exists($ruta), 404);

        return Storage::disk(self::DISCO)->response($ruta, $nombre ?: basename($ruta), [
            'Content-Type' => $mime ?: 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ], 'inline');
    }
}
