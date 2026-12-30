<?php

namespace ByLopez\VentasAsesor\Services\Cartera;

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ComprobanteLector;
use ByLopez\CorteConfeccion\Comprobantes\LecturaComprobanteException;
use ByLopez\VentasAsesor\Exceptions\RegistroPagoInvalidoException as Rechazo;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use ByLopez\VentasAsesor\Support\Cartera\AlcanceDePagos;
use ByLopez\VentasAsesor\Support\Cartera\MediosCobro;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin as AdminContract;

/**
 * Lectura asistida del comprobante al REGISTRAR UN PAGO (borrador para autocompletar el formulario).
 *
 * Reutiliza, sin modificarla, la lectura local de CorteConfeccion (ComprobanteLector: OCR Tesseract en el propio servidor; el archivo
 * no sale de el ni va a ningun servicio externo). Solo LEE: no guarda el archivo, no crea soportes, no registra ni confirma nada ni toca
 * saldos. El archivo se adjunta despues, por el mismo campo `comprobante` y con las mismas reglas de siempre, cuando el usuario pulsa
 * «Registrar pago». La lectura es una AYUDA: no verifica autenticidad ni que el dinero entro al banco.
 *
 * Autorizacion igual que registrar: `cartera.registrar` + alcance de lectura de cartera sobre el pedido. Si el lector no esta
 * disponible (sin Tesseract en el servidor) o falla, devuelve el estado y el pago se diligencia a mano.
 */
class LecturaComprobantePagoService
{
    public const MIMES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected ComprobanteLector $lector,
        protected MediosCobro $medios,
        protected AlcanceDePagos $alcance,
    ) {}

    /**
     * @return array{estado: string, mensaje: ?string, lectura: ?array<string, mixed>, posibles_duplicados: list<array<string, mixed>>}
     *
     * @throws Rechazo
     */
    public function leer(AdminContract $actor, int $orderId, UploadedFile $archivo): array
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionVentasAsesor::PERMISO_CARTERA_REGISTRAR)) {
            throw new Rechazo(Rechazo::SIN_PERMISO, 'No tienes permiso para registrar pagos.');
        }

        $asesorId = DB::table('bylopez_va_order_attributions')->where('order_id', $orderId)->value('advisor_id');

        if (! DB::table('orders')->where('id', $orderId)->exists()
            || ! $this->autorizacion->puedeVerCarteraDe($actor, $asesorId === null ? null : (int) $asesorId)) {
            throw new Rechazo(Rechazo::PEDIDO_INEXISTENTE, 'El pedido no existe o no esta disponible para ti.');
        }

        // El contenido real manda sobre la extension.
        $mime = (string) $archivo->getMimeType();

        if (! in_array($mime, self::MIMES, true)) {
            return $this->respuesta('no_leible', 'Solo se leen imágenes (JPG, PNG, WEBP) o PDF.');
        }

        if (! $this->lector->disponible()) {
            return $this->respuesta('no_disponible', 'La lectura automática no está disponible en este servidor. Completa los datos mirando el comprobante.');
        }

        try {
            @set_time_limit((int) config('corteconfeccion.comprobantes.tiempo_max', 120) + 30);
            $borradores = $this->lector->leer((string) file_get_contents($archivo->getRealPath()), $mime, (string) $archivo->getClientOriginalName());
        } catch (LecturaComprobanteException) {
            return $this->respuesta('error', 'No se pudo leer el comprobante. Completa los datos mirando la imagen o vuelve a intentarlo.');
        }

        $borrador = $borradores[0] ?? null;

        if ($borrador === null) {
            return $this->respuesta('sin_datos', 'No se encontraron datos legibles. Completa los datos mirando el comprobante.');
        }

        $borrador->direccion = BorradorOperacion::INGRESO;

        // Doc. 38: el destino leido se guarda por la huella del archivo; al registrar el pago, su cuenta se asigna sin volver a leer.
        try {
            app(\ByLopez\VentasAsesor\Services\CuentasRecaudo\AsignadorCuentaRecaudo::class)
                ->guardarLectura((string) hash_file('sha256', $archivo->getRealPath()), $borrador);
        } catch (\Throwable) {
            // Solo es una ayuda para asignar la cuenta: nunca impide autocompletar.
        }

        return [
            'estado' => 'leida',
            'mensaje' => null,
            'lectura' => $this->aLectura($borrador),
            'posibles_duplicados' => $this->posiblesDuplicados($actor, $borrador),
        ];
    }

    /** @return array<string, mixed> */
    protected function aLectura(BorradorOperacion $b): array
    {
        $plataforma = $this->plataformaDe($b->bancoDestino) ?? $this->plataformaDe($b->medio);

        return [
            'monto' => $b->valor === null ? null : rtrim(rtrim(number_format((float) $b->valor, 2, '.', ''), '0'), '.'),
            'fecha' => $b->fecha,
            'hora' => self::horaCorta($b->hora),
            'plataforma' => $plataforma,
            'medio' => $b->medio,
            'banco_origen' => $b->bancoOrigen,
            'banco_destino' => $b->bancoDestino,
            'referencia' => $b->referencia ?? $b->autorizacion,
            'autorizacion' => $b->autorizacion,
            'remitente' => $b->remitente,
            'advertencias' => $b->advertencias,
        ];
    }

    /** Codigo de la plataforma activa cuyo codigo o etiqueta aparece en el texto leido (sin tildes ni mayusculas). */
    protected function plataformaDe(?string $texto): ?string
    {
        $t = $this->plano($texto);

        if ($t === '') {
            return null;
        }

        foreach ($this->medios->plataformasActivas() as $codigo => $etiqueta) {
            foreach ([$codigo, $etiqueta] as $nombre) {
                $n = $this->plano($nombre);

                if ($n !== '' && str_contains($t, $n)) {
                    return (string) $codigo;
                }
            }
        }

        return null;
    }

    protected function plano(?string $texto): string
    {
        return strtolower((string) preg_replace('/[^A-Za-z0-9]+/', '', (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', (string) $texto)));
    }

    /**
     * Pagos YA registrados con la referencia leida, segun el detector central (DetectorPagoDuplicadoService): no hay otra copia de
     * las reglas aqui. Es solo un adelanto: el formulario consulta el detector completo (con el archivo, el monto y la fecha finales)
     * y el registro vuelve a decidir con el cerrojo tomado.
     *
     * @return list<array<string, mixed>>
     */
    protected function posiblesDuplicados(AdminContract $actor, BorradorOperacion $b): array
    {
        $referencia = MediosCobro::normalizarReferencia($b->referencia ?? $b->autorizacion);
        $hora = self::horaCorta($b->hora);

        // Con referencia: el detector central decide (misma regla que el registro).
        if ($referencia !== null && strlen($referencia) >= 4) {
            $r = app(DetectorPagoDuplicadoService::class)->detectar(['referencia' => $referencia]);

            // Misma forma de respuesta de siempre (monto como texto sin decimales sobrantes).
            return array_map(fn ($c) => [
                'pago_id' => $c['pago_id'], 'fecha' => $c['fecha'], 'estado' => $c['estado'], 'hora' => null, 'por' => 'referencia',
                'monto' => rtrim(rtrim(number_format((float) $c['monto'], 2, '.', ''), '0'), '.'),
            ], $r['coincidencias']);
        }

        // Sin referencia (p. ej. pago recibido a una llave): mismo valor, mismo dia y misma hora del comprobante. Solo avisa.
        if ($b->valor === null || $b->fecha === null || $hora === null) {
            return [];
        }

        $consulta = DB::table('bylopez_va_pagos as p')->whereNotIn('p.estado', ['rechazado', 'reversado'])
            ->where('p.monto', number_format((float) $b->valor, 2, '.', ''))
            ->where('p.fecha_pago', $b->fecha)
            ->where('p.hora_pago', $hora.':00');

        return $this->alcance->restringir($consulta, $actor)
            ->orderByDesc('p.id')->limit(3)
            ->get(['p.id', 'p.fecha_pago', 'p.hora_pago', 'p.monto', 'p.estado'])
            ->map(fn ($f) => [
                'pago_id' => (int) $f->id,
                'fecha' => (string) $f->fecha_pago,
                'hora' => self::horaCorta($f->hora_pago),
                'monto' => rtrim(rtrim(number_format((float) $f->monto, 2, '.', ''), '0'), '.'),
                'estado' => (string) $f->estado,
                'por' => 'hora',
            ])->all();
    }

    /** «8:52», «08:52:10» → «08:52»; cualquier otra cosa → null. */
    public static function horaCorta(?string $hora): ?string
    {
        return $hora !== null && preg_match('/^(\d{1,2}):(\d{2})/', trim($hora), $m) && (int) $m[1] < 24 && (int) $m[2] < 60
            ? sprintf('%02d:%02d', (int) $m[1], (int) $m[2])
            : null;
    }

    /** @return array{estado: string, mensaje: ?string, lectura: null, posibles_duplicados: list<never>} */
    protected function respuesta(string $estado, string $mensaje): array
    {
        return ['estado' => $estado, 'mensaje' => $mensaje, 'lectura' => null, 'posibles_duplicados' => []];
    }
}
