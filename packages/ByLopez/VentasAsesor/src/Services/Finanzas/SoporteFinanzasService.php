<?php

namespace ByLopez\VentasAsesor\Services\Finanzas;

use ByLopez\VentasAsesor\Exceptions\ComprobanteFinancieroException;
use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Webkul\User\Contracts\Admin;

/**
 * Doc. 38 — soporte (foto o PDF de la factura, del recibo o de la transferencia) de un gasto o de un pago a una asesora. Se
 * guarda en el disco PRIVADO y solo se descarga por una ruta autorizada. El tipo real del contenido manda, no la extension.
 *
 * El soporte pasa por el REGISTRO GLOBAL de comprobantes (ComprobanteFinancieroService), igual que Cartera, credito, comisiones
 * y prestadores: un mismo archivo respalda UN solo movimiento de dinero en todo el sistema. Aqui solo se conecta Finanzas con
 * ese registro (cerrojo, verificacion, alta y liberacion al anular); la regla vive alla.
 */
class SoporteFinanzasService
{
    public const DISCO = 'private';

    /** Tipos admitidos: mime real => extension con la que se guarda. */
    public const TIPOS = [
        'image/jpeg' => 'jpg',
        'image/png' => 'png',
        'image/webp' => 'webp',
        'application/pdf' => 'pdf',
    ];

    public function __construct(protected ComprobanteFinancieroService $central) {}

    /** @return ?array{soporte_ruta: string, soporte_nombre: string, soporte_mime: string} */
    public function guardar(?UploadedFile $archivo, string $carpeta): ?array
    {
        if ($archivo === null) {
            return null;
        }

        $mime = $this->validar($archivo);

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

    /** Valida tamano y tipo real del archivo; devuelve el mime. */
    public function validar(UploadedFile $archivo): string
    {
        if (! $archivo->isValid()) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El soporte no se pudo subir: inténtalo de nuevo.');
        }

        if ($archivo->getSize() > $this->maximoBytes()) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El soporte pesa más de '.round($this->maximoBytes() / 1048576).' MB.');
        }

        $mime = (string) $archivo->getMimeType();

        if (! isset(self::TIPOS[$mime])) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El soporte debe ser una foto (JPG, PNG, WEBP) o un PDF.');
        }

        return $mime;
    }

    public function maximoBytes(): int
    {
        return (int) config('ventasasesor.finanzas.soporte_max_kb', 8192) * 1024;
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

    // ---------------------------------------------------------------- Registro global de comprobantes

    /** Huella (sha256 del contenido) del archivo; null sin archivo. */
    public function huella(?UploadedFile $archivo): ?string
    {
        return $archivo !== null && $archivo->isValid() ? ComprobanteFinancieroService::huella($archivo) : null;
    }

    /**
     * Ejecuta $accion con el cerrojo global de ese comprobante tomado (el MISMO cerrojo de todos los modulos) y traduce el
     * rechazo del registro global a un error de Finanzas, con el mensaje de siempre («Este comprobante ya fue registrado...»).
     *
     * @template T
     *
     * @param  callable(): T  $accion
     * @return T
     */
    public function conComprobante(?string $sha, callable $accion): mixed
    {
        try {
            return $this->central->conCerrojo([$sha], $accion);
        } catch (ComprobanteFinancieroException $e) {
            throw new Invalida(Invalida::COMPROBANTE_USADO, $e->getMessage());
        }
    }

    /** Dentro de la transaccion y con el cerrojo tomado: el archivo no puede respaldar otro movimiento (de aqui ni de otro modulo). */
    public function exigirLibre(?string $sha, string $ambito, ?Admin $actor, array $contexto = []): void
    {
        $this->central->exigirLibre([$sha], $ambito, $actor, $contexto);
    }

    /** Dentro de la misma transaccion, despues de crear el registro: deja el comprobante respaldando este movimiento. */
    public function registrarHuella(?string $sha, string $ambito, int $registroId, ?Admin $actor): void
    {
        $this->central->registrar($sha, $ambito, $registroId, $ambito.':'.$registroId, $actor?->id);
    }

    /**
     * Al anular un gasto o un pago: liberacion administrativa del comprobante (la del registro global: permiso propio,
     * administrador autorizado, motivo y operacion ya inactiva) para poder registrarlo de nuevo con los datos correctos. Si no
     * procede, el comprobante sigue bloqueado y se puede liberar despues; la anulacion no se deshace.
     */
    public function liberarAlAnular(?Admin $actor, string $ambito, int $registroId, string $motivo): bool
    {
        $sha = $this->huellaActiva($ambito, $registroId);

        if ($sha === null || ! $this->central->puedeLiberar($actor)) {
            return false;
        }

        try {
            $this->central->liberar($actor, (string) $sha, 'Anulado en Finanzas: '.$motivo);

            return true;
        } catch (ComprobanteFinancieroException $e) {
            Log::warning('ventas_asesor.finanzas.comprobante_no_liberado', ['ambito' => $ambito, 'registro_id' => $registroId, 'motivo' => $e->getMessage()]);

            return false;
        }
    }

    /** sha256 del comprobante que HOY respalda ese registro en el registro global; null si no tiene o ya se libero. */
    public function huellaActiva(string $ambito, int $registroId): ?string
    {
        $sha = DB::table('bylopez_va_comprobantes_huellas')->where('ambito', $ambito)->where('registro_id', $registroId)
            ->whereNotNull('activa_sha')->value('sha256');

        return $sha === null ? null : (string) $sha;
    }
}
