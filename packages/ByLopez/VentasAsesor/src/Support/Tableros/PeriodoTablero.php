<?php

namespace ByLopez\VentasAsesor\Support\Tableros;

use Carbon\CarbonImmutable;
use Throwable;

/**
 * Doc. 37: periodo de los tableros gerenciales, en hora de Bogota. `fin` es EXCLUSIVO. `anterior` es el periodo inmediatamente
 * previo de la misma duracion (para la variacion). `agrupar` decide la tendencia: dia (hasta 45 dias), semana (hasta 190) o mes.
 */
final class PeriodoTablero
{
    public const ZONA = 'America/Bogota';

    public const OPCIONES = ['mes', 'mes_anterior', '7d', '30d', '90d', 'anio', 'todo', 'rango'];

    private function __construct(
        public readonly string $clave,
        public readonly CarbonImmutable $inicio,
        public readonly CarbonImmutable $fin,
        public readonly CarbonImmutable $inicioAnterior,
        public readonly CarbonImmutable $finAnterior,
        public readonly string $agrupar,
    ) {}

    public static function desde(?string $clave, ?string $desde = null, ?string $hasta = null, ?CarbonImmutable $ahora = null, ?CarbonImmutable $primerPedido = null): self
    {
        $ahora = ($ahora ?? CarbonImmutable::now(self::ZONA))->setTimezone(self::ZONA);
        $hoy = $ahora->startOfDay();
        $manana = $hoy->addDay();
        $clave = in_array($clave, self::OPCIONES, true) ? $clave : 'mes';

        [$inicio, $fin] = match ($clave) {
            'mes_anterior' => [$hoy->startOfMonth()->subMonth(), $hoy->startOfMonth()],
            '7d' => [$hoy->subDays(6), $manana],
            '30d' => [$hoy->subDays(29), $manana],
            '90d' => [$hoy->subDays(89), $manana],
            'anio' => [$hoy->startOfYear(), $manana],
            'todo' => [($primerPedido ?? $hoy)->setTimezone(self::ZONA)->startOfDay(), $manana],
            'rango' => self::rango($desde, $hasta, $hoy),
            default => [$hoy->startOfMonth(), $manana],
        };

        if ($clave === 'mes_anterior' || $clave === 'mes') {
            // Mes contra mes: el anterior es el mes calendario previo (completo si se mira un mes cerrado; hasta el mismo dia si es el actual).
            $inicioAnterior = $inicio->subMonthNoOverflow();
            $finAnterior = $clave === 'mes' ? $inicioAnterior->addDays($inicio->diffInDays($fin)) : $inicio;
            $finAnterior = $finAnterior->gt($inicio) ? $inicio : $finAnterior;
        } else {
            $dias = max(1, (int) round($inicio->diffInDays($fin)));
            $inicioAnterior = $inicio->subDays($dias);
            $finAnterior = $inicio;
        }

        $dias = $inicio->diffInDays($fin);

        return new self($clave, $inicio, $fin, $inicioAnterior, $finAnterior, $dias <= 45 ? 'dia' : ($dias <= 190 ? 'semana' : 'mes'));
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private static function rango(?string $desde, ?string $hasta, CarbonImmutable $hoy): array
    {
        try {
            $a = $desde ? CarbonImmutable::createFromFormat('!Y-m-d', $desde, self::ZONA) : null;
            $b = $hasta ? CarbonImmutable::createFromFormat('!Y-m-d', $hasta, self::ZONA) : null;
        } catch (Throwable) {
            $a = $b = null;
        }

        $a = $a ?: $hoy->startOfMonth();
        $b = $b ?: $hoy;

        if ($b->lt($a)) {
            [$a, $b] = [$b, $a];
        }

        return [$a->startOfDay(), $b->startOfDay()->addDay()];
    }

    /** Ultimo dia incluido (para mostrar y para el formulario). */
    public function ultimoDia(): CarbonImmutable
    {
        return $this->fin->subDay();
    }

    public function dias(): int
    {
        return max(1, (int) round($this->inicio->diffInDays($this->fin)));
    }

    /** Limites en la zona de la aplicacion (orders.created_at se guarda en esa zona). @return array{0: string, 1: string} */
    public function limites(bool $anterior = false): array
    {
        $tz = (string) config('app.timezone');

        return $anterior
            ? [$this->inicioAnterior->setTimezone($tz)->toDateTimeString(), $this->finAnterior->setTimezone($tz)->toDateTimeString()]
            : [$this->inicio->setTimezone($tz)->toDateTimeString(), $this->fin->setTimezone($tz)->toDateTimeString()];
    }

    /** Clave del cubo de tendencia para una fecha (en Bogota). */
    public function cubo(CarbonImmutable $fecha): string
    {
        $f = $fecha->setTimezone(self::ZONA);

        return match ($this->agrupar) {
            'dia' => $f->format('Y-m-d'),
            'semana' => $f->startOfWeek()->format('Y-m-d'),
            default => $f->format('Y-m'),
        };
    }

    /** Cubo de una marca de tiempo (segundos). */
    public function cuboDeMarca(int $ts): string
    {
        return $this->cubo(CarbonImmutable::createFromTimestamp($ts, self::ZONA));
    }

    /** Todos los cubos del periodo, en orden (para que la tendencia muestre tambien los dias sin ventas). @return list<string> */
    public function cubos(): array
    {
        $cubos = [];
        $f = match ($this->agrupar) {
            'dia' => $this->inicio,
            'semana' => $this->inicio->startOfWeek(),
            default => $this->inicio->startOfMonth(),
        };

        while ($f->lt($this->fin) && count($cubos) < 400) {
            $cubos[] = $this->cubo($f);
            $f = match ($this->agrupar) {
                'dia' => $f->addDay(),
                'semana' => $f->addWeek(),
                default => $f->addMonthNoOverflow(),
            };
        }

        return array_values(array_unique($cubos));
    }
}
