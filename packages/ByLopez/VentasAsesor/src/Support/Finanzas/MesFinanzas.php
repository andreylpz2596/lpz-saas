<?php

namespace ByLopez\VentasAsesor\Support\Finanzas;

use Carbon\CarbonImmutable;

/**
 * Doc. 38 — un MES de Finanzas ("2027-01"), en hora de Bogota. Es la unidad de todo: gastos, pagos a asesoras y las cuatro
 * preguntas (entra, sale, sobra, pierdo). El control arranca en `ventasasesor.finanzas.inicio` (enero de 2027).
 */
final class MesFinanzas
{
    public const ZONA = 'America/Bogota';

    private function __construct(
        public readonly string $clave,
        public readonly CarbonImmutable $inicio,
        public readonly CarbonImmutable $fin,
    ) {}

    /** El mes pedido o, si no es valido, el mes en curso. */
    public static function de(?string $clave, ?CarbonImmutable $ahora = null): self
    {
        if ($clave !== null && self::valido($clave)) {
            $inicio = CarbonImmutable::createFromFormat('!Y-m', $clave, self::ZONA);

            return new self($clave, $inicio, $inicio->addMonth());
        }

        return self::actual($ahora);
    }

    public static function actual(?CarbonImmutable $ahora = null): self
    {
        $inicio = ($ahora ?? CarbonImmutable::now(self::ZONA))->setTimezone(self::ZONA)->startOfMonth();

        return new self($inicio->format('Y-m'), $inicio, $inicio->addMonth());
    }

    public static function valido(string $clave): bool
    {
        return (bool) preg_match('/^(20\d{2})-(0[1-9]|1[0-2])$/', $clave);
    }

    /** Primer mes con control de gastos y pagos (configurable: VENTASASESOR_FINANZAS_INICIO). */
    public static function inicioControl(): string
    {
        $inicio = (string) config('ventasasesor.finanzas.inicio', '2027-01');

        return self::valido($inicio) ? $inicio : '2027-01';
    }

    public function dias(): int
    {
        return $this->inicio->daysInMonth;
    }

    public function etiqueta(): string
    {
        return ucfirst($this->inicio->locale('es')->translatedFormat('F \d\e Y'));
    }

    public function anterior(): self
    {
        return self::de($this->inicio->subMonth()->format('Y-m'));
    }

    public function siguiente(): self
    {
        return self::de($this->inicio->addMonth()->format('Y-m'));
    }

    public function esActual(): bool
    {
        return $this->clave === self::actual()->clave;
    }

    public function esFuturo(): bool
    {
        return $this->clave > self::actual()->clave;
    }

    public function antesDelControl(): bool
    {
        return $this->clave < self::inicioControl();
    }

    /** Limites del mes en la zona de la aplicacion, para filtrar `orders.created_at`. @return array{0: string, 1: string} */
    public function limitesApp(): array
    {
        $tz = (string) config('app.timezone');

        return [$this->inicio->setTimezone($tz)->toDateTimeString(), $this->fin->setTimezone($tz)->toDateTimeString()];
    }

    /**
     * Meses para el selector: desde el inicio del control (o un año atras si es anterior) hasta el mes siguiente al actual.
     *
     * @return array<string, string> clave => etiqueta, del mas reciente al mas antiguo
     */
    public static function opciones(): array
    {
        $actual = self::actual();
        $desde = min(self::inicioControl(), $actual->inicio->subMonths(11)->format('Y-m'));
        $mes = $actual->siguiente();
        $salida = [];

        while ($mes->clave >= $desde) {
            $salida[$mes->clave] = $mes->etiqueta();
            $mes = $mes->anterior();
        }

        return $salida;
    }

    /** Numero de meses entre dos claves (b − a). */
    public static function distancia(string $a, string $b): int
    {
        [$ya, $ma] = array_map('intval', explode('-', $a));
        [$yb, $mb] = array_map('intval', explode('-', $b));

        return ($yb - $ya) * 12 + ($mb - $ma);
    }
}
