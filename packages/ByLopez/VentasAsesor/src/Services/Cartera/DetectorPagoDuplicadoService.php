<?php

namespace ByLopez\VentasAsesor\Services\Cartera;

use ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService;
use ByLopez\VentasAsesor\Support\Cartera\MediosCobro;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * UNICO lugar que decide si un pago de cliente (Cartera: pago de pedido, combinado, abono, abono combinado) ya existe.
 * Lo usan el registro (autoridad, dentro del cerrojo y la transaccion), la vista previa del formulario y la lectura del
 * comprobante: no hay otra copia de estas reglas en controladores ni en JavaScript.
 *
 * Niveles (de mayor a menor):
 *  - EXACTO (bloquea): el MISMO archivo (sha256 del contenido) ya respalda un pago. Da igual el nombre, la referencia escrita
 *    o el pedido/cliente: la busqueda es global.
 *  - MUY_PROBABLE (bloquea): misma referencia normalizada (>= 4 caracteres), mismo medio y plataforma, mismo monto y fecha a
 *    +/- 3 dias. Global (una referencia de transferencia identifica UNA operacion).
 *  - POSIBLE (avisa, no bloquea): misma referencia con otro monto/plataforma/fecha; o, para el MISMO cliente, mismo monto,
 *    fecha y plataforma con referencia distinta o vacia. Monto y fecha solos NO bloquean: pagar varias veces el mismo valor el
 *    mismo dia es normal.
 *
 * Estados: cuenta CUALQUIER pago (sin revisar, confirmado, rechazado o reversado). Un comprobante de un pago rechazado o
 * reversado no se reutiliza sin una decision explicita (V1: no hay excepcion; ver informe).
 *
 * Un mismo dinero repartido en varios pedidos es UN pago con varias aplicaciones (abono a varios pedidos): este detector no
 * lo toca, porque se registra una sola vez.
 */
class DetectorPagoDuplicadoService
{
    public const EXACTO = 'exacto';

    public const MUY_PROBABLE = 'muy_probable';

    public const POSIBLE = 'posible';

    public const AMBITO = ComprobanteFinancieroService::INGRESO_CLIENTE;

    /** Dias alrededor de la fecha en que una misma referencia con el mismo monto se considera la misma operacion. */
    public const VENTANA_DIAS = 3;

    /** Referencias mas cortas no identifican una operacion: solo pueden avisar. */
    public const MIN_REFERENCIA = 4;

    public function __construct(protected MediosCobro $medios) {}

    /**
     * @param  array{medio?: ?string, plataforma?: ?string, referencia?: ?string, monto?: mixed, fecha?: ?string, huellas?: list<?string>, cliente_id?: ?int}  $s
     * @return array{duplicado: bool, nivel: ?string, regla: ?string, bloquea: bool, mensaje: ?string, coincidencias: list<array<string, mixed>>}
     */
    public function detectar(array $s): array
    {
        $huellas = array_values(array_unique(array_filter(array_map(
            fn ($h) => is_string($h) && preg_match('/^[a-f0-9]{64}$/', strtolower($h)) ? strtolower($h) : null,
            $s['huellas'] ?? [],
        ))));
        $referencia = MediosCobro::normalizarReferencia($s['referencia'] ?? null);
        $plataforma = ($s['plataforma'] ?? null) ?: null;
        $medio = ($s['medio'] ?? null) ?: null;
        $monto = $this->monto($s['monto'] ?? null);
        $fecha = $this->fecha($s['fecha'] ?? null);
        $clienteId = isset($s['cliente_id']) && (int) $s['cliente_id'] > 0 ? (int) $s['cliente_id'] : null;

        // 1) EXACTO: el mismo archivo, en CUALQUIER modulo (registro global de comprobantes: pagos, reembolsos, comisiones,
        //    cartera de prestadores). La regla vive en ComprobanteFinancieroService; aqui solo se traduce a este formulario.
        if ($huellas !== []) {
            $global = app(ComprobanteFinancieroService::class)->verificar($huellas, self::AMBITO);

            if ($global['bloquea']) {
                $pagos = collect($global['coincidencias'])->whereIn('ambito', [ComprobanteFinancieroService::INGRESO_CLIENTE, ComprobanteFinancieroService::RECAUDO_TRANSPORTADORA]);
                $otros = collect($global['coincidencias'])->whereNotIn('ambito', [ComprobanteFinancieroService::INGRESO_CLIENTE, ComprobanteFinancieroService::RECAUDO_TRANSPORTADORA]);
                $c = array_merge(
                    $pagos->isEmpty() ? [] : $this->coincidencias($pagos->pluck('registro_id')->map(fn ($id) => (int) $id)->all(), 'mismo_comprobante'),
                    $otros->map(fn ($o) => ['otra_operacion' => true] + $o)->values()->all(),
                );

                return $this->resultado(self::EXACTO, 'mismo_comprobante', true, 'Este comprobante ya está registrado en otra operación financiera. No puedes registrarlo nuevamente.', $c);
            }
        }

        $porReferencia = [];

        // 2) MUY PROBABLE: misma referencia + medio/plataforma + monto + fecha cercana.
        if ($referencia !== null) {
            $porReferencia = DB::table('bylopez_va_pagos')->where('referencia_normalizada', $referencia)->orderByDesc('id')->limit(10)
                ->get(['id', 'medio_cobro', 'plataforma', 'monto', 'fecha_pago'])->all();

            if (strlen($referencia) >= self::MIN_REFERENCIA && $monto !== null && $fecha !== null) {
                $fuertes = array_values(array_filter($porReferencia, fn ($p) => (string) $p->medio_cobro === (string) $medio
                    && (string) ($p->plataforma ?? '') === (string) ($plataforma ?? '')
                    && bccomp((string) $p->monto, $monto, 2) === 0
                    && abs(CarbonImmutable::parse($p->fecha_pago)->diffInDays($fecha, false)) <= self::VENTANA_DIAS));

                if ($fuertes !== []) {
                    return $this->resultado(self::MUY_PROBABLE, 'misma_referencia', true, 'Ya existe un pago con la referencia '.trim((string) $s['referencia']).'. No puedes registrarlo nuevamente.',
                        $this->coincidencias(array_map(fn ($p) => (int) $p->id, $fuertes), 'misma_referencia'));
                }
            }
        }

        // 3) POSIBLE: misma referencia con otros datos, o mismo cliente + monto + fecha + plataforma con otra referencia.
        $posibles = array_map(fn ($p) => (int) $p->id, $porReferencia);

        if ($clienteId !== null && $monto !== null && $fecha !== null) {
            $q = DB::table('bylopez_va_pagos')->where('customer_id', $clienteId)->where('monto', $monto)->whereDate('fecha_pago', $fecha->toDateString());
            $plataforma === null ? $q->whereNull('plataforma') : $q->where('plataforma', $plataforma);
            $posibles = array_merge($posibles, $q->orderByDesc('id')->limit(5)->pluck('id')->map(fn ($id) => (int) $id)->all());
        }

        $posibles = array_values(array_unique($posibles));

        if ($posibles !== []) {
            return $this->resultado(self::POSIBLE, $porReferencia !== [] ? 'referencia_repetida' : 'mismo_monto_fecha', false,
                'Encontramos un pago similar. Revísalo antes de continuar.', $this->coincidencias(array_slice($posibles, 0, 5), 'parcial'));
        }

        return $this->resultado(null, null, false, null, []);
    }

    /** Registra la huella del comprobante de un pago recien creado en el registro GLOBAL (el indice unico detiene la carrera). */
    public function registrarHuella(string $sha256, int $pagoId, ?int $adminId, bool $recaudoTransportadora = false): void
    {
        app(ComprobanteFinancieroService::class)->registrar($sha256, $recaudoTransportadora ? ComprobanteFinancieroService::RECAUDO_TRANSPORTADORA : self::AMBITO, $pagoId, 'pago:'.$pagoId, $adminId);
    }

    /**
     * Mensaje para ESTE usuario: nombra el pago original solo si puede verlo (la deteccion es global, lo que se muestra no).
     *
     * @param  array<string, mixed>  $r  resultado de detectar()
     */
    public function mensajePara(?\Webkul\User\Contracts\Admin $actor, array $r, ?string $referenciaEscrita = null): ?string
    {
        if (! $r['duplicado']) {
            return null;
        }

        $primera = $r['coincidencias'][0] ?? null;
        $ve = $actor && $primera && ! isset($primera['otra_operacion']) && app(\ByLopez\VentasAsesor\Support\Cartera\AlcanceDePagos::class)->incluye($actor, (int) $primera['pago_id']);

        return match ($r['nivel']) {
            self::EXACTO => $ve ? 'Este comprobante ya fue registrado como Pago #'.$primera['pago_id'].'. No puedes registrarlo nuevamente.'
                : (isset($primera['otra_operacion']) ? app(ComprobanteFinancieroService::class)->mensajePara($actor, $primera) : $r['mensaje']),
            self::MUY_PROBABLE => 'Ya existe un pago con la referencia '.trim((string) $referenciaEscrita).($ve ? ' (Pago #'.$primera['pago_id'].')' : '').'. No puedes registrarlo nuevamente.',
            default => $r['mensaje'],
        };
    }

    /**
     * Coincidencias que ESTE usuario puede ver con detalle; las demas quedan como «otra operacion financiera» (sin cliente,
     * pedido ni monto). La deteccion no se filtra: solo la presentacion.
     *
     * @param  list<array<string, mixed>>  $coincidencias
     * @return list<array<string, mixed>>
     */
    public function presentar(?\Webkul\User\Contracts\Admin $actor, array $coincidencias): array
    {
        $central = app(ComprobanteFinancieroService::class);

        return array_map(function (array $c) use ($actor, $central) {
            if (isset($c['otra_operacion'])) {
                return $central->presentar($actor, [$c])[0];
            }

            if ($actor && app(\ByLopez\VentasAsesor\Support\Cartera\AlcanceDePagos::class)->incluye($actor, (int) $c['pago_id'])) {
                return $c + ['visible' => true];
            }

            return ['visible' => false, 'tipo' => $central->tipo(self::AMBITO), 'mensaje' => 'Este comprobante o esta referencia ya están registrados en otra operación financiera.'];
        }, $coincidencias);
    }

    /** Clave del cerrojo por referencia (null sin referencia util). */
    public static function claveReferencia(?string $medio, ?string $plataforma, ?string $referencia): ?string
    {
        $r = MediosCobro::normalizarReferencia($referencia);

        return $r === null ? null : ($medio ?? '').'|'.($plataforma ?? '').'|'.$r;
    }


    /**
     * Datos minimos de cada pago coincidente: numero, fecha, monto, plataforma, referencia, estado y pedidos. Nada mas.
     *
     * @param  list<int>  $ids
     * @return list<array<string, mixed>>
     */
    protected function coincidencias(array $ids, string $fuerza): array
    {
        $pagos = DB::table('bylopez_va_pagos')->whereIn('id', $ids)->orderByDesc('id')->limit(5)
            ->get(['id', 'fecha_pago', 'monto', 'medio_cobro', 'plataforma', 'referencia', 'estado']);
        $pedidos = DB::table('bylopez_va_aplicaciones_pago as a')->join('orders as o', 'o.id', '=', 'a.order_id')
            ->whereIn('a.pago_id', $pagos->pluck('id'))->orderBy('a.posicion')
            ->get(['a.pago_id', 'o.id', 'o.increment_id'])->groupBy('pago_id');

        return $pagos->map(fn ($p) => [
            'pago_id' => (int) $p->id,
            'fecha' => CarbonImmutable::parse($p->fecha_pago)->format('d/m/Y'),
            'monto' => (float) $p->monto,
            'medio' => $this->medios->etiqueta((string) $p->medio_cobro),
            'plataforma' => $this->medios->etiquetaPlataforma($p->plataforma),
            'referencia' => $p->referencia,
            'estado' => (string) $p->estado,
            'pedidos' => ($pedidos[$p->id] ?? collect())->take(3)->map(fn ($o) => ['id' => (int) $o->id, 'numero' => (string) $o->increment_id])->values()->all(),
            'fuerza' => $fuerza,
        ])->values()->all();
    }

    protected function resultado(?string $nivel, ?string $regla, bool $bloquea, ?string $mensaje, array $coincidencias): array
    {
        return ['duplicado' => $nivel !== null, 'nivel' => $nivel, 'regla' => $regla, 'bloquea' => $bloquea, 'mensaje' => $mensaje, 'coincidencias' => $coincidencias];
    }

    protected function monto(mixed $valor): ?string
    {
        $texto = trim((string) ($valor ?? ''));

        return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $texto) && (float) $texto > 0 ? number_format((float) $texto, 2, '.', '') : null;
    }

    protected function fecha(?string $valor): ?CarbonImmutable
    {
        try {
            return $valor && preg_match('/^\d{4}-\d{2}-\d{2}$/', $valor) ? CarbonImmutable::createFromFormat('!Y-m-d', $valor) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
