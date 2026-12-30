<?php

namespace ByLopez\VentasAsesor\Support\Finanzas;

use ByLopez\VentasAsesor\Exceptions\FinanzasInvalidaException as Invalida;
use Carbon\CarbonImmutable;

/**
 * Doc. 38 — lectura y validacion de lo que llega de los formularios de Finanzas. Los montos llegan CRUDOS desde la mascara
 * monetaria («1300000» o «1300000.50»); cualquier otra forma se rechaza con un mensaje claro.
 */
final class EntradaFinanzas
{
    public const MAXIMO = 999999999.99;

    /** Monto en pesos (> 0, o ≥ 0 si se permite cero). */
    public static function monto(mixed $valor, string $campo, bool $permitirCero = false): float
    {
        $texto = str_replace([' ', '$'], '', trim((string) $valor));
        $texto = str_contains($texto, ',') && ! str_contains($texto, '.') ? str_replace(',', '.', $texto) : $texto;

        if ($texto === '' || ! preg_match('/^\d{1,12}(\.\d{1,2})?$/', $texto)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "Escribe {$campo} en pesos (solo números).");
        }

        $numero = (float) $texto;

        if ($numero > self::MAXIMO || (! $permitirCero && $numero <= 0)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, $permitirCero ? "{$campo}: valor fuera de rango." : "{$campo} debe ser mayor que cero.");
        }

        return round($numero, 2);
    }

    /** Monto opcional: vacio = 0. */
    public static function montoOpcional(mixed $valor, string $campo): float
    {
        return trim((string) $valor) === '' ? 0.0 : self::monto($valor, $campo, true);
    }

    /** Porcentaje 0–100 con hasta 3 decimales (acepta coma). */
    public static function porcentaje(mixed $valor, string $campo, float $maximo = 100.0): string
    {
        $texto = str_replace(',', '.', trim((string) $valor));

        if ($texto === '') {
            return '0';
        }

        if (! preg_match('/^\d{1,3}(\.\d{1,3})?$/', $texto) || (float) $texto > $maximo) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "{$campo}: escribe un porcentaje entre 0 y ".(int) $maximo.'.');
        }

        return $texto;
    }

    public static function periodo(mixed $valor, string $campo = 'El mes'): string
    {
        $texto = trim((string) $valor);

        if (! MesFinanzas::valido($texto)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "{$campo} no es válido (formato AAAA-MM).");
        }

        return $texto;
    }

    /** Mes al que corresponde un gasto o abono: desde el inicio del control y hasta dos meses adelante. */
    public static function periodoControlado(mixed $valor, string $campo = 'El mes'): string
    {
        $periodo = self::periodo($valor, $campo);
        $inicio = MesFinanzas::inicioControl();

        if ($periodo < $inicio) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El control de finanzas empieza en '.MesFinanzas::de($inicio)->etiqueta().': no se registran meses anteriores.');
        }

        if (MesFinanzas::distancia(MesFinanzas::actual()->clave, $periodo) > 2) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "{$campo}: solo se registra hasta dos meses adelante.");
        }

        return $periodo;
    }

    /** Fecha Y-m-d; si `noFutura`, no puede ser posterior a hoy (Bogota). */
    public static function fecha(mixed $valor, string $campo, bool $noFutura = true): CarbonImmutable
    {
        $texto = trim((string) $valor);

        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $texto) || ! ($f = CarbonImmutable::createFromFormat('!Y-m-d', $texto, MesFinanzas::ZONA))
            || $f->format('Y-m-d') !== $texto) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "{$campo} no es una fecha válida.");
        }

        if ($f->year < 2020) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "{$campo} no es una fecha válida.");
        }

        if ($noFutura && $f->gt(CarbonImmutable::now(MesFinanzas::ZONA)->startOfDay())) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "{$campo} no puede ser una fecha futura.");
        }

        return $f;
    }

    public static function texto(mixed $valor, string $campo, int $maximo, bool $obligatorio = false, int $minimo = 1): ?string
    {
        // Las pantallas del admin se compilan como plantilla de Vue: unas llaves dobles se interpretarian. Se separan al guardar.
        $texto = str_replace(['{{', '}}'], ['{ {', '} }'], trim(preg_replace('/\s+/u', ' ', (string) $valor) ?? ''));

        if ($texto === '') {
            if ($obligatorio) {
                throw new Invalida(Invalida::DATOS_INVALIDOS, "Escribe {$campo}.");
            }

            return null;
        }

        if (mb_strlen($texto) < $minimo) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "{$campo}: escribe al menos {$minimo} caracteres.");
        }

        return mb_substr($texto, 0, $maximo);
    }

    /** @param  array<string, string>  $opciones */
    public static function opcion(mixed $valor, array $opciones, string $campo): string
    {
        $texto = (string) $valor;

        if (! array_key_exists($texto, $opciones)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, "Elige {$campo}.");
        }

        return $texto;
    }

    /** Clave anti doble clic que trae cada formulario. */
    public static function clave(mixed $valor): string
    {
        $texto = trim((string) $valor);

        if (! preg_match('/^[A-Za-z0-9\-]{8,64}$/', $texto)) {
            throw new Invalida(Invalida::DATOS_INVALIDOS, 'El formulario venció: recarga la página e inténtalo de nuevo.');
        }

        return $texto;
    }
}
