<?php

namespace ByLopez\Cargues\Extensiones\Conciliacion99;

use ByLopez\Cargues\Models\Carga;
use ByLopez\Cargues\Support\Estados;
use ByLopez\Logistica\Services\Conciliacion99\Formato99;

/** «99 Envíos — Historial de retiros»: registra y actualiza retiros existentes. El aplicativo nunca ejecuta retiros. */
class Retiros99Extension extends Fuente99Extension
{
    protected function analizar(Carga $carga, array $filas): array
    {
        return $this->fuentes->analizarRetiros($filas, Formato99::sucursalDeArchivo($carga->archivo_nombre));
    }

    protected function aplicarFila(Carga $carga, object $f): array
    {
        $r = $this->fuentes->registrarRetiro($f, (int) $carga->id);

        return $r['estado'] === 'aplicada'
            ? ['estado' => Estados::FILA_APLICADA, 'mensaje' => 'Retiro #'.$r['id'].' registrado o actualizado (estado: '.$f->estado_norm.').']
            : ['estado' => Estados::FILA_SIN_CAMBIO, 'codigo' => 'RETIRO_SIN_CAMBIO', 'mensaje' => 'El retiro ya estaba registrado con ese estado.'];
    }
}
