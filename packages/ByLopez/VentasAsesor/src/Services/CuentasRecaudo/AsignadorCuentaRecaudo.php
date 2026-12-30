<?php

namespace ByLopez\VentasAsesor\Services\CuentasRecaudo;

use ByLopez\CorteConfeccion\Comprobantes\BorradorOperacion;
use ByLopez\CorteConfeccion\Comprobantes\ComprobanteLector;
use ByLopez\CorteConfeccion\Comprobantes\DestinoComprobante;
use ByLopez\CorteConfeccion\Comprobantes\ParserTextoComprobante;
use ByLopez\VentasAsesor\Enums\TipoEventoPago;
use ByLopez\VentasAsesor\Models\CuentaRecaudo;
use ByLopez\VentasAsesor\Models\Pago;
use ByLopez\VentasAsesor\Models\PagoEvento;
use ByLopez\VentasAsesor\Support\Cartera\MediosCobro;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Doc. 38: decide a que cuenta de recaudo entro una transferencia, SOLO con lo que muestra el comprobante (nadie elige la cuenta al
 * registrar). Nunca cambia el estado, el monto ni las aplicaciones del pago: solo llena las columnas `cuenta_*`.
 *
 * Reglas (en orden; la primera que decide, decide):
 *   1. numero o llave de destino = cuenta activa → `numero`. Si se leyo un numero que no esta registrado → sin_identificar.
 *   2. ultimos 4 digitos (filtrando por plataforma si se conoce) con UNA sola cuenta → `ultimos4`; varias o ninguna → sin_identificar.
 *   3. titular de destino (2+ palabras, igual al normalizado) con UNA sola cuenta → `titular`.
 *   4. Nada de lo anterior → sin_identificar. La plataforma sola nunca asigna (D-CR-3).
 * Lo manual (`manual`) nunca se pisa.
 */
class AsignadorCuentaRecaudo
{
    public const PENDIENTE = 'pendiente';

    public const NUMERO = 'numero';

    public const ULTIMOS4 = 'ultimos4';

    public const TITULAR = 'titular';

    public const MANUAL = 'manual';

    public const SIN_IDENTIFICAR = 'sin_identificar';

    /** Asignaciones que ya no se recalculan solas. */
    public const DEFINITIVAS = [self::NUMERO, self::ULTIMOS4, self::TITULAR, self::MANUAL];

    /** @var array<int, true> pagos ya enviados a leer al terminar esta peticion */
    protected static array $programados = [];

    public function __construct(protected MediosCobro $medios) {}

    /**
     * Punto de entrada tras crear el pago o adjuntarle el comprobante (ya confirmada la transaccion). Si la lectura del comprobante
     * ya existe (por su huella), asigna en el acto; si no, lo deja `pendiente` y lo lee al terminar la respuesta (o el programador).
     */
    public function programar(int $pagoId): void
    {
        try {
            $pago = Pago::query()->find($pagoId);

            if (! $pago || ! $this->aplica($pago)) {
                return;
            }

            $evidencia = $this->evidencia($pagoId);

            if ($evidencia === null) {
                $this->marcar($pagoId, self::SIN_IDENTIFICAR, null, 'El pago no tiene comprobante adjunto.');

                return;
            }

            if ($this->lecturaGuardada((string) ($evidencia['sha256'] ?? '')) !== null) {
                $this->asignar($pagoId);

                return;
            }

            $this->marcar($pagoId, self::PENDIENTE, null, 'Leyendo el comprobante…');

            // El pago y su comprobante disparan los dos ganchos: se lee una sola vez por peticion.
            if ((bool) config('ventasasesor.cuentas_recaudo.leer_tras_responder', true) && ! isset(self::$programados[$pagoId])) {
                self::$programados[$pagoId] = true;
                app()->terminating(fn () => $this->asignar($pagoId, true));
            }
        } catch (Throwable $e) {
            // La asignacion es informativa: nunca debe tumbar el registro de un pago.
            Log::warning('cuentas_recaudo.programar', ['pago_id' => $pagoId, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Calcula y guarda la cuenta del pago. `$leer` permite pasar el comprobante por el lector local si aun no hay lectura guardada.
     *
     * @return array{asignacion: string, cuenta_id: ?int, motivo: ?string}|null null si el pago no aplica o ya es manual.
     */
    public function asignar(int $pagoId, bool $leer = false, bool $guardar = true): ?array
    {
        $pago = Pago::query()->find($pagoId);

        if (! $pago || ! $this->aplica($pago)) {
            return null;
        }

        $evidencia = $this->evidencia($pagoId);

        if ($evidencia === null) {
            $r = ['asignacion' => self::SIN_IDENTIFICAR, 'cuenta_id' => null, 'motivo' => 'El pago no tiene comprobante adjunto.'];
        } else {
            $sha = (string) ($evidencia['sha256'] ?? '');
            $lectura = $this->lecturaGuardada($sha);

            if ($lectura === null && $leer) {
                $lectura = $this->leerEvidencia($evidencia);
            }

            $r = $lectura === null
                ? ['asignacion' => self::SIN_IDENTIFICAR, 'cuenta_id' => null, 'motivo' => 'No se pudo leer el comprobante.']
                : $this->coincidir($lectura, $pago->plataforma);
        }

        if ($guardar) {
            $this->marcar($pagoId, $r['asignacion'], $r['cuenta_id'], $r['motivo']);
        }

        return $r;
    }

    /**
     * La regla pura: con la lectura (numero/ultimos4/llave/banco/destinatario) y la plataforma del pago, devuelve la cuenta.
     *
     * @param  array{numero?: ?string, ultimos4?: ?string, llave?: ?string, banco_destino?: ?string, destinatario?: ?string}  $l
     * @return array{asignacion: string, cuenta_id: ?int, motivo: ?string}
     */
    public function coincidir(array $l, ?string $plataformaPago = null): array
    {
        $cuentas = CuentaRecaudo::query()->where('activa', true)->get();
        $plataforma = $plataformaPago ?: $this->plataformaDe($l['banco_destino'] ?? null);
        $porPlataforma = fn ($c) => $plataforma === null || $c->plataforma === null || $c->plataforma === $plataforma;

        // 1. Numero o llave exactos.
        $clave = ! empty($l['numero']) ? $l['numero'] : ($l['llave'] ?? null);

        if ($clave !== null && $clave !== '') {
            $norm = CuentaRecaudo::normalizarNumero((string) $clave);
            $hallo = $cuentas->filter(fn ($c) => $c->numero_normalizado === $norm)->values();

            if ($hallo->count() === 1) {
                return $this->resultado(self::NUMERO, $hallo[0]->id, null);
            }

            if ($hallo->count() > 1) {
                return $this->resultado(self::SIN_IDENTIFICAR, null, 'El número coincide con varias cuentas: '.$hallo->pluck('alias')->implode(', ').'.');
            }

            // Algunos comprobantes traen la llave Y la cuenta que recibio («a la cuenta *1234»): si la llave no esta, se prueba esa.
            if (empty($l['ultimos4']) || $l['ultimos4'] === substr($norm, -4)) {
                return $this->resultado(self::SIN_IDENTIFICAR, null, 'El destino '.self::enmascarar($norm).' no está registrado en las cuentas.');
            }
        }

        // 2. Ultimos 4 digitos.
        if (! empty($l['ultimos4'])) {
            $hallo = $cuentas->filter(fn ($c) => $c->ultimos4 === $l['ultimos4'])->filter($porPlataforma)->values();

            if ($hallo->count() === 1) {
                return $this->resultado(self::ULTIMOS4, $hallo[0]->id, null);
            }

            return $this->resultado(self::SIN_IDENTIFICAR, null, $hallo->isEmpty()
                ? 'Ninguna cuenta activa termina en '.$l['ultimos4'].'.'
                : 'Varias cuentas terminan en '.$l['ultimos4'].': '.$hallo->pluck('alias')->implode(', ').'.');
        }

        // 3. Titular de destino.
        $titular = CuentaRecaudo::normalizarTitular($l['destinatario'] ?? null);

        if ($titular !== null && str_word_count($titular) >= 2) {
            $hallo = $cuentas->filter(fn ($c) => $c->titular_normalizado === $titular)->filter($porPlataforma)->values();

            if ($hallo->count() === 1) {
                return $this->resultado(self::TITULAR, $hallo[0]->id, null);
            }

            if ($hallo->count() > 1) {
                return $this->resultado(self::SIN_IDENTIFICAR, null, 'El titular coincide con varias cuentas: '.$hallo->pluck('alias')->implode(', ').'.');
            }
        }

        return $this->resultado(self::SIN_IDENTIFICAR, null, 'El comprobante no muestra el número ni el titular de destino.');
    }

    /** Guarda el destino leido de un comprobante, por su huella, para no volver a leerlo. */
    public function guardarLectura(string $sha, BorradorOperacion $b): array
    {
        $fila = [
            'destino_numero' => $b->destino['numero'] ?? null,
            'destino_ultimos4' => $b->destino['ultimos4'] ?? null,
            'destino_llave' => $b->destino['llave'] ?? null,
            'banco_destino' => $b->bancoDestino === null ? null : mb_substr($b->bancoDestino, 0, 60),
            'destinatario' => $b->contraparte === null ? null : mb_substr($b->contraparte, 0, 160),
            'version_lector' => ParserTextoComprobante::VERSION,
        ];

        if (strlen($sha) === 64) {
            DB::table('bylopez_va_lecturas_comprobante')->updateOrInsert(['sha256' => $sha], $fila + ['updated_at' => now(), 'created_at' => now()]);
        }

        return $this->aLectura((object) $fila);
    }

    /** Asignacion manual del administrador (pagos sin identificar o para corregir). Queda como `manual` y no se recalcula. */
    public function asignarManual(int $adminId, Pago $pago, CuentaRecaudo $cuenta): void
    {
        DB::table('bylopez_va_pagos')->where('id', $pago->id)->update([
            'cuenta_recaudo_id' => $cuenta->id,
            'cuenta_asignacion' => self::MANUAL,
            'cuenta_motivo' => null,
            'cuenta_asignada_en' => now(),
            'cuenta_asignada_por_admin_id' => $adminId,
            'updated_at' => now(),
        ]);
    }

    /** Solo transferencias (medio con plataforma), no rechazadas ni reversadas, y que no tengan ya una asignacion manual. */
    public function aplica(Pago $pago): bool
    {
        return $this->medios->exigePlataforma((string) $pago->medio_cobro)
            && $pago->cuenta_asignacion !== self::MANUAL;
    }

    /** @return array<string, mixed>|null datos del primer comprobante (ruta, nombre, mime, sha256). */
    protected function evidencia(int $pagoId): ?array
    {
        $datos = PagoEvento::query()->where('pago_id', $pagoId)
            ->where('tipo', TipoEventoPago::EVIDENCIA_AGREGADA->value)->orderBy('id')->value('datos');

        $datos = is_string($datos) ? json_decode($datos, true) : $datos;

        return is_array($datos) && ! empty($datos['ruta']) ? $datos : null;
    }

    protected function lecturaGuardada(string $sha): ?array
    {
        if (strlen($sha) !== 64) {
            return null;
        }

        $f = DB::table('bylopez_va_lecturas_comprobante')->where('sha256', $sha)->first();

        return $f === null ? null : $this->aLectura($f);
    }

    /** Lectura LOCAL (Tesseract en el propio servidor; el archivo no sale de el). */
    protected function leerEvidencia(array $evidencia): ?array
    {
        try {
            $lector = app(ComprobanteLector::class);

            if (! $lector->disponible() || ! Storage::disk('private')->exists($evidencia['ruta'])) {
                return null;
            }

            $contenido = (string) Storage::disk('private')->get($evidencia['ruta']);
            $sha = (string) ($evidencia['sha256'] ?? '') ?: hash('sha256', $contenido);
            $borrador = $lector->leer($contenido, (string) ($evidencia['mime'] ?? 'image/jpeg'), (string) ($evidencia['nombre'] ?? 'comprobante'))[0] ?? null;

            return $borrador === null ? null : $this->guardarLectura($sha, $borrador);
        } catch (Throwable $e) {
            Log::warning('cuentas_recaudo.leer', ['error' => $e->getMessage()]);

            return null;
        }
    }

    protected function aLectura(object $f): array
    {
        return [
            'numero' => $f->destino_numero,
            'ultimos4' => $f->destino_ultimos4,
            'llave' => $f->destino_llave,
            'banco_destino' => $f->banco_destino,
            'destinatario' => $f->destinatario,
        ];
    }

    protected function marcar(int $pagoId, string $asignacion, ?int $cuentaId, ?string $motivo): void
    {
        // Nunca pisa una asignacion manual (pudo hacerse mientras se leia el comprobante).
        DB::table('bylopez_va_pagos')->where('id', $pagoId)
            ->where(fn ($q) => $q->whereNull('cuenta_asignacion')->orWhere('cuenta_asignacion', '!=', self::MANUAL))
            ->update([
                'cuenta_recaudo_id' => $cuentaId,
                'cuenta_asignacion' => $asignacion,
                'cuenta_motivo' => $motivo === null ? null : mb_substr($motivo, 0, 160),
                'cuenta_asignada_en' => $asignacion === self::PENDIENTE ? null : now(),
                'cuenta_asignada_por_admin_id' => null,
            ]);
    }

    /** Plataforma de la cuenta a partir del texto del banco de destino del comprobante. */
    protected function plataformaDe(?string $texto): ?string
    {
        $t = DestinoComprobante::plano((string) $texto);

        foreach (['daviplata', 'nequi', 'bancolombia', 'davivienda'] as $p) {
            if ($t !== '' && str_contains(str_replace(' ', '', $t), $p)) {
                return $p;
            }
        }

        return null;
    }

    /** @return array{asignacion: string, cuenta_id: ?int, motivo: ?string} */
    protected function resultado(string $asignacion, ?int $cuentaId, ?string $motivo): array
    {
        return ['asignacion' => $asignacion, 'cuenta_id' => $cuentaId, 'motivo' => $motivo];
    }

    public static function enmascarar(string $valor): string
    {
        return preg_match('/^\d{5,}$/', $valor) ? '•••• '.substr($valor, -4) : $valor;
    }
}
