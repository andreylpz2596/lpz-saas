<?php

namespace ByLopez\Logistica\Support;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * E5 (2026-12-08): que tan urgente es agregar una guia pendiente, segun cuando salio el paquete (fecha local):
 *  - normal: salio hoy (la transportadora suele remitirla el mismo dia o al siguiente);
 *  - seguimiento: desde el dia siguiente;
 *  - prioritaria: pasadas 48 horas.
 * Es solo un aviso en pantalla: nada se notifica a transportadoras ni a clientes.
 */
final class NivelGuiaPendiente
{
    public const NORMAL = 'normal';

    public const SEGUIMIENTO = 'seguimiento';

    public const PRIORITARIA = 'prioritaria';

    public const HORAS_PRIORITARIA = 48;

    public static function de(CarbonInterface|string|null $desde, ?CarbonInterface $ahora = null): string
    {
        if ($desde === null) {
            return self::NORMAL;
        }

        $desde = Carbon::parse($desde);
        $ahora ??= now();

        if ($desde->isSameDay($ahora)) {
            return self::NORMAL;
        }

        return $desde->diffInHours($ahora, true) >= self::HORAS_PRIORITARIA ? self::PRIORITARIA : self::SEGUIMIENTO;
    }

    /** Limite para la consulta: lo que salio antes de esto ya es prioritario. */
    public static function limitePrioritaria(?CarbonInterface $ahora = null): Carbon
    {
        return Carbon::parse($ahora ?? now())->subHours(self::HORAS_PRIORITARIA);
    }
}
