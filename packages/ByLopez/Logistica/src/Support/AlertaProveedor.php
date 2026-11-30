<?php

namespace ByLopez\Logistica\Support;

use Illuminate\Support\Carbon;

/**
 * Semaforo del estado que reporta el proveedor intermediario (99 Envios) para que la bandeja diga QUE HACER, no solo
 * el texto del proveedor. SOLO PRESENTACION: no registra entregas, no toca cifras ni Cartera.
 *
 *   accion     (rojo)   el envio esta detenido y depende de alguien: reclamar en oficina, novedad, devolucion, direccion...
 *   demorada   (ambar)  sigue en camino pero el proveedor no reporta movimiento hace DIAS_DEMORA dias o mas
 *   en_camino  (azul)   en camino y con movimiento reciente
 *   entregada  (verde)  el proveedor dice entregada; si ByLopez aun tiene unidades pendientes, falta registrar la entrega
 *
 * Los patrones son por palabra clave (minusculas, sin depender de tildes) porque el proveedor escribe estados libres
 * («Reclamo en oficina informado WhatsApp - Recordatorio 24h»). Un estado desconocido cae en en_camino/demorada.
 */
final class AlertaProveedor
{
    public const DIAS_DEMORA = 3;

    /** Detenido: requiere que alguien actue (cliente, asesor o transportadora). Se evalua ANTES que «entregada». */
    public const PATRON_ACCION = 'oficina|reclam|novedad|devol|rechaz|direcci|no entreg|siniestr|retenid|extravi|fallid|ausente|cerrad|incident|anulad';

    public const PATRON_ENTREGADA = 'entregad|confirmado por cliente';

    /**
     * @return array{nivel: string, dias: ?int, accion: ?string}
     *   accion = clave de traduccion de la sugerencia (logistica::app.entregas.alerta99-accion-*), o null
     */
    public static function clasificar(?string $estado, ?string $fechaEstado, int $pendientes): array
    {
        $texto = mb_strtolower(trim((string) $estado));
        $dias = $fechaEstado ? (int) Carbon::parse($fechaEstado)->startOfDay()->diffInDays(now()->startOfDay()) : null;

        if ($texto !== '' && preg_match('/'.self::PATRON_ACCION.'/u', $texto)) {
            return ['nivel' => 'accion', 'dias' => $dias, 'accion' => str_contains($texto, 'oficina') ? 'oficina' : 'novedad'];
        }

        if ($texto !== '' && preg_match('/'.self::PATRON_ENTREGADA.'/u', $texto)) {
            return ['nivel' => 'entregada', 'dias' => $dias, 'accion' => $pendientes > 0 ? 'registrar' : null];
        }

        if ($dias !== null && $dias >= self::DIAS_DEMORA) {
            return ['nivel' => 'demorada', 'dias' => $dias, 'accion' => 'demorada'];
        }

        return ['nivel' => 'en_camino', 'dias' => $dias, 'accion' => null];
    }

    /** Vias de un envio SIN reporte del proveedor (ver clasificarSinReporte). */
    public const VIA_LOCAL = 'local';

    public const VIA_99 = '99';

    public const VIA_NACIONAL = 'nacional';

    /** Un domicilio local se entrega el mismo dia: desde el dia siguiente sin entrega registrada ya pide seguimiento. */
    public const DIAS_LOCAL = 1;

    /**
     * Envios que 99 Envios no reporta (domicilio local, plataforma, guia directa o guia 99 aun sin reporte): solo se sabe
     * cuando se despacho y cuantas unidades siguen pendientes. Mismo formato que clasificar() + `via`; null si nada pendiente.
     *
     *   local    domiciliario / plataforma / reparto propio: ambar desde DIAS_LOCAL dia sin entrega registrada
     *   99       guia de 99 Envios sin reporte aplicado: ambar desde DIAS_DEMORA dias
     *   nacional otra guia nacional sin reporte: ambar desde DIAS_DEMORA dias
     *
     * @return array{nivel: string, dias: ?int, accion: ?string, via: string}|null
     */
    public static function clasificarSinReporte(string $via, ?string $despachadoEn, int $pendientes): ?array
    {
        if ($pendientes <= 0) {
            return null;
        }

        $dias = $despachadoEn ? (int) Carbon::parse($despachadoEn)->startOfDay()->diffInDays(now()->startOfDay()) : null;
        $umbral = $via === self::VIA_LOCAL ? self::DIAS_LOCAL : self::DIAS_DEMORA;

        if ($dias !== null && $dias >= $umbral) {
            $accion = match ($via) {
                self::VIA_LOCAL => 'local',
                self::VIA_99 => 'sin_reporte',
                default => 'rastrear',
            };

            return ['nivel' => 'demorada', 'dias' => $dias, 'accion' => $accion, 'via' => $via];
        }

        return ['nivel' => 'en_camino', 'dias' => $dias, 'accion' => null, 'via' => $via];
    }

    /** Color de la pastilla por nivel. */
    public static function clase(string $nivel): string
    {
        return match ($nivel) {
            'accion' => 'lg-pill--rojo',
            'demorada' => 'lg-pill--amarillo',
            'entregada' => 'lg-pill--verde',
            default => 'lg-pill--azul',
        };
    }
}
