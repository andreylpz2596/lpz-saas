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
