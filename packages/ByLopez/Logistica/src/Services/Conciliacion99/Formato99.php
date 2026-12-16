<?php

namespace ByLopez\Logistica\Services\Conciliacion99;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Normalización PURA (sin base de datos) de los valores que exporta 99 Envíos (Cargues doc 21). Los importes se manejan en CENTAVOS
 * enteros: nunca se compara dinero con FLOAT. El valor original se conserva aparte (concepto, estado) para trazabilidad.
 */
class Formato99
{
    public const PROVEEDOR = '99envios';

    /** «89834.22», «17976.940000000002», «$ 89.834,22», «1.234.567» → centavos; null si no es un importe. */
    public static function centavos(mixed $v): ?int
    {
        if ($v === null) {
            return null;
        }

        if (is_int($v)) {
            return $v * 100;
        }

        if (is_float($v)) {
            return (int) round($v * 100);
        }

        $s = trim(str_replace(['$', ' ', "\u{00A0}"], '', (string) $v));

        if ($s === '') {
            return null;
        }

        $negativo = str_starts_with($s, '-');
        $s = ltrim($s, '+-');

        // Formato colombiano «1.234.567,89» (coma decimal) frente al de la exportación «1234567.89» (punto decimal).
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/', $s) || preg_match('/^\d+,\d+$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        }

        if (! preg_match('/^\d+(\.\d+)?$/', $s)) {
            return null;
        }

        [$entero, $fraccion] = array_pad(explode('.', $s, 2), 2, '');
        $fraccion = str_pad($fraccion, 3, '0');
        $c = (int) $entero * 100 + (int) substr($fraccion, 0, 2) + ((int) $fraccion[2] >= 5 ? 1 : 0);

        return $negativo ? -$c : $c;
    }

    public static function decimal(?int $centavos): ?string
    {
        if ($centavos === null) {
            return null;
        }

        $a = abs($centavos);

        return ($centavos < 0 ? '-' : '').intdiv($a, 100).'.'.str_pad((string) ($a % 100), 2, '0', STR_PAD_LEFT);
    }

    /** Fecha u hora de la exportación (texto «Y-m-d H:i:s», «Y-m-d», «d/m/Y H:i», o número de serie de Excel). */
    public static function fecha(mixed $v): ?CarbonImmutable
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }

        $s = trim((string) $v);

        if (is_numeric($s) && (float) $s > 20000 && (float) $s < 80000) {
            return CarbonImmutable::create(1899, 12, 30)->addSeconds((int) round((float) $s * 86400));
        }

        foreach (['Y-m-d H:i:s', 'Y-m-d H:i', 'Y-m-d', 'd/m/Y, H:i:s', 'd/m/Y, H:i', 'd/m/Y H:i:s', 'd/m/Y H:i', 'd/m/Y', 'Y/m/d H:i:s', 'Y/m/d'] as $f) {
            try {
                $d = CarbonImmutable::createFromFormat('!'.$f, $s);

                if ($d !== false && $d->format($f) === $s) {
                    return $d;
                }
            } catch (Throwable) {
            }
        }

        return null;
    }

    public static function guia(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }

        $s = preg_replace('/\s+/', '', (string) $v);

        // Un número grande leído como 2.40066076615E+11 o 240066076615.0 se devuelve a su forma entera.
        if (preg_match('/^\d+\.0+$/', $s)) {
            $s = explode('.', $s)[0];
        } elseif (preg_match('/^\d(\.\d+)?E\+\d+$/i', $s)) {
            $s = number_format((float) $s, 0, '', '');
        }

        return $s === '' || strtoupper($s) === 'N/A' || $s === '-' ? null : mb_substr($s, 0, 40);
    }

    public static function texto(mixed $v, int $max = 191): ?string
    {
        $s = $v === null ? '' : trim((string) $v);

        return $s === '' ? null : mb_substr($s, 0, $max);
    }

    public static function minusculas(?string $s): string
    {
        $s = mb_strtolower(trim((string) $s));

        return strtr($s, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ñ' => 'n']);
    }

    /** Concepto del extracto → categoría estable. El texto original se guarda siempre. */
    public static function concepto(?string $concepto): string
    {
        $c = self::minusculas($concepto);

        return match (true) {
            str_contains($c, 'preenvio') && str_contains($c, 'pagado') => 'preenvio_pagado',
            str_contains($c, 'retiro') => 'retiro',
            str_contains($c, 'reintegr') => 'reintegro',
            str_contains($c, 'sin contrapago') => 'envio_sin_contrapago',
            str_contains($c, 'devol') => 'devolucion',
            str_contains($c, 'recarga') => 'recarga',
            str_contains($c, 'indemniz') => 'indemnizacion',
            str_contains($c, 'ajuste') => 'ajuste',
            default => 'otro',
        };
    }

    public static function tipoMovimiento(?string $tipo): ?string
    {
        $t = self::minusculas($tipo);

        return match (true) {
            str_starts_with($t, 'entrada') || $t === 'credito' || $t === 'ingreso' => 'entrada',
            str_starts_with($t, 'salida') || $t === 'debito' || $t === 'egreso' => 'salida',
            default => null,
        };
    }

    /** Estado de pago de la Cartera de 99 → categoría. «pagado» = acreditado en la cuenta de 99 (no es dinero en el banco). */
    public static function estadoPago(?string $estado): string
    {
        $e = self::minusculas($estado);

        return match (true) {
            $e === 'pagado' => 'pagado',
            // «Seguro Antidevoluciones» contiene «devol»: el seguro se evalúa ANTES que la devolución.
            str_contains($e, 'seguro') => 'seguro',
            str_contains($e, 'devol') => 'devolucion',
            str_contains($e, 'descont') => 'descontado',
            $e === '' => 'sin_estado',
            default => 'otro',
        };
    }

    public static function estadoRetiro(?string $estado): string
    {
        $e = self::minusculas($estado);

        return match (true) {
            str_contains($e, 'pagad') || str_contains($e, 'aprobad') || str_contains($e, 'exitos') => 'pagado',
            str_contains($e, 'parcial') => 'parcial',
            str_contains($e, 'rechaz') || str_contains($e, 'fallid') => 'rechazado',
            str_contains($e, 'anulad') || str_contains($e, 'cancel') => 'anulado',
            str_contains($e, 'reintegr') || str_contains($e, 'devuelt') => 'reintegrado',
            str_contains($e, 'pendient') || str_contains($e, 'proces') || str_contains($e, 'solicitad') => 'pendiente',
            default => 'otro',
        };
    }

    /** Sucursal leída del nombre del archivo del extracto («extracto_cartera_sucursal_668099.xlsx») o la configurada. */
    public static function sucursalDeArchivo(?string $nombre): ?string
    {
        return $nombre !== null && preg_match('/sucursal[_\- ]?(\d{3,})/i', $nombre, $m) ? $m[1] : null;
    }
}
