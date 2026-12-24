<?php

namespace ByLopez\VentasAsesor\Support\Tableros;

use ByLopez\Logistica\Support\Moneda;

/** Doc. 37: formato de cifras de los tableros (pesos colombianos, punto de miles y coma decimal). Solo presentacion. */
final class FormatoTablero
{
    /** Pesos enteros (un tablero no necesita centavos) y con signo solo si es negativo: «$ 8.500», «-$ 3.000». */
    public static function dinero(float|int|null $v): string
    {
        $v = round((float) $v);

        return Moneda::formatear($v, $v < 0);
    }

    /** $ 66,6 M · $ 950 mil · $ 8.500 */
    public static function corto(float|int|null $v): string
    {
        $v = (float) $v;
        $a = abs($v);
        $signo = $v < 0 ? '-' : '';

        return match (true) {
            $a >= 1_000_000 => $signo.'$ '.number_format($a / 1_000_000, $a >= 100_000_000 ? 0 : 1, ',', '.').' M',
            $a >= 10_000 => $signo.'$ '.number_format($a / 1000, 0, ',', '.').' mil',
            default => self::dinero($v),
        };
    }

    /** Mayor valor de un campo en una lista de filas (minimo 1, para dividir sin riesgo). */
    public static function maximo(array $filas, string $campo): float
    {
        return max(1.0, ...array_values(array_map(fn ($f) => (float) $f[$campo], $filas ?: [[$campo => 0]])));
    }

    public static function numero(float|int|null $v, int $decimales = 0): string
    {
        return number_format((float) $v, $decimales, ',', '.');
    }

    public static function pct(float|int|null $v, int $decimales = 1): string
    {
        return $v === null ? '—' : number_format((float) $v, $decimales, ',', '.').' %';
    }

    /**
     * Variacion contra el periodo anterior. null si el anterior no tiene datos (no hay con que comparar).
     *
     * @return array{pct: float, sube: bool}|null
     */
    public static function variacion(float|int|null $actual, float|int|null $anterior): ?array
    {
        if ((float) $anterior == 0.0) {
            return null;
        }

        $pct = ((float) $actual - (float) $anterior) / abs((float) $anterior) * 100;

        return ['pct' => round($pct, 1), 'sube' => $pct >= 0];
    }

    /** Color aproximado de la camiseta para la muestra visual (solo decorativo). */
    public static function colorHex(string $color): string
    {
        $c = mb_strtolower($color);
        $mapa = [
            'blanco' => '#ffffff', 'negro' => '#111827', 'rojo' => '#dc2626', 'verde cali' => '#15803d', 'verde botella' => '#14532d',
            'verde pistacho' => '#a3c585', 'verde' => '#16a34a', 'marfil' => '#f3ead3', 'azul oscuro' => '#1e3a8a', 'azul rey' => '#1d4ed8',
            'azul bebé' => '#bfdbfe', 'azul bebe' => '#bfdbfe', 'azul cielo' => '#7dd3fc', 'azul' => '#2563eb', 'rosado' => '#f9a8d4',
            'fucsia' => '#d946ef', 'lila' => '#c4b5fd', 'vino tinto' => '#7f1d1d', 'beige claro' => '#e7d8bd', 'beige oscuro' => '#c8b08a',
            'beige' => '#e5d3b3', 'amarillo pastel' => '#fde68a', 'amarillo' => '#facc15', 'mostaza' => '#ca8a04', 'terracota' => '#c2410c',
            'naranja' => '#f97316', 'gris' => '#9ca3af', 'piel' => '#f1c9a5', 'durazno' => '#fdba8c', 'morado' => '#7c3aed',
        ];
        foreach ($mapa as $nombre => $hex) {
            if (str_starts_with($c, $nombre)) {
                return $hex;
            }
        }

        return '#cbd5e1';
    }

    /** «16 nov 2026» */
    public static function fecha(\DateTimeInterface $d): string
    {
        $meses = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

        return (int) $d->format('j').' '.$meses[(int) $d->format('n')].' '.$d->format('Y');
    }

    public static function etiquetaPeriodo(PeriodoTablero $p): string
    {
        return self::fecha($p->inicio).' – '.self::fecha($p->ultimoDia());
    }

    /** Etiqueta corta de un cubo de tendencia (dia, semana o mes). */
    public static function etiquetaCubo(string $cubo, string $agrupar): string
    {
        $meses = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
        $partes = explode('-', $cubo);

        return match ($agrupar) {
            'mes' => $meses[(int) $partes[1]].' '.$partes[0],
            'semana' => 'sem. '.(int) $partes[2].' '.$meses[(int) $partes[1]],
            default => (int) $partes[2].' '.$meses[(int) $partes[1]],
        };
    }
}
