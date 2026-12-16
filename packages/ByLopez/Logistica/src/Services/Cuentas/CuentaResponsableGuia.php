<?php

namespace ByLopez\Logistica\Services\Cuentas;

use ByLopez\Logistica\Models\Transportadora;

/**
 * Quién custodia y liquida el dinero cobrado al destinatario de una guía (Cargues doc 21, D5).
 *
 *  - Guía de un INTERMEDIARIO de recaudo (`origen_guia` en `logistica.cuentas.intermediarios`, p. ej. 99 Envíos): la cuenta es la del
 *    intermediario y participa en cuenta corriente según la bandera ACTUAL del intermediario. La transportadora efectiva de la guía
 *    (Inter Rapidísimo, Coordinadora…) se conserva como dato logístico y nunca recibe ese recaudo.
 *  - Cualquier otra guía: la transportadora de la guía y su snapshot `liquida_cuenta_corriente` (comportamiento anterior, sin cambios).
 */
class CuentaResponsableGuia
{
    /** @param  object  $guia  fila o modelo con transportadora_codigo, liquida_cuenta_corriente y origen_guia */
    public function codigo(object $guia): ?string
    {
        return $this->codigoIntermediario($guia) ?? ($guia->transportadora_codigo ?? null);
    }

    public function transportadora(object $guia): ?Transportadora
    {
        $codigo = $this->codigo($guia);

        return $codigo === null ? null : Transportadora::query()->where('codigo', $codigo)->first();
    }

    public function liquida(object $guia): bool
    {
        if ($this->codigoIntermediario($guia) !== null) {
            return (bool) ($this->transportadora($guia)?->liquida_cuenta_corriente);
        }

        return (bool) ($guia->liquida_cuenta_corriente ?? false);
    }

    public function esIntermediada(object $guia): bool
    {
        return $this->codigoIntermediario($guia) !== null;
    }

    protected function codigoIntermediario(object $guia): ?string
    {
        $origen = $guia->origen_guia ?? null;
        // El modelo Guia castea origen_guia al enum OrigenGuia; una fila de consulta lo trae como texto.
        $origen = $origen instanceof \BackedEnum ? $origen->value : $origen;
        $mapa = (array) config('logistica.cuentas.intermediarios', []);

        return is_string($origen) && isset($mapa[$origen]) ? (string) $mapa[$origen] : null;
    }
}
