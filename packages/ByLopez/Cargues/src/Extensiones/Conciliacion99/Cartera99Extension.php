<?php

namespace ByLopez\Cargues\Extensiones\Conciliacion99;

use ByLopez\Cargues\Models\Carga;
use ByLopez\Cargues\Support\Estados;
use ByLopez\Logistica\Services\Conciliacion99\Clasificador99;

/** «99 Envíos — Cartera completa»: estado de pago por guía + vínculo con ByLopez + propuesta de recaudo (sin pagos). */
class Cartera99Extension extends Fuente99Extension
{
    protected function analizar(Carga $carga, array $filas): array
    {
        return $this->fuentes->analizarCartera($filas);
    }

    protected function aplicarFila(Carga $carga, object $f): array
    {
        $r = $this->fuentes->registrarCartera($f, (int) $carga->id);
        $clasificacion = app(Clasificador99::class)->clasificar($r['id']);

        return $r['estado'] === 'aplicada'
            ? ['estado' => Estados::FILA_APLICADA, 'mensaje' => 'Guía registrada · '.$this->texto($clasificacion).'.']
            : ['estado' => Estados::FILA_SIN_CAMBIO, 'codigo' => 'GUIA_SIN_CAMBIO', 'mensaje' => 'Sin cambios del proveedor · '.$this->texto($clasificacion).'.'];
    }

    protected function texto(?string $c): string
    {
        return (string) trans('logistica::conciliacion99.clasificaciones.'.($c ?? 'sin_clasificar'));
    }
}
