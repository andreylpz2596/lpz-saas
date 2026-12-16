<?php

namespace ByLopez\Cargues\Extensiones\Conciliacion99;

use ByLopez\Cargues\Models\Carga;
use ByLopez\Cargues\Support\Estados;
use ByLopez\Logistica\Services\Conciliacion99\Clasificador99;
use ByLopez\Logistica\Services\Conciliacion99\Formato99;
use Illuminate\Support\Facades\DB;

/** «99 Envíos — Extracto»: movimientos de la cuenta (entradas, salidas, retiros…), sin duplicar archivos repetidos o superpuestos. */
class Extracto99Extension extends Fuente99Extension
{
    protected function analizar(Carga $carga, array $filas): array
    {
        return $this->fuentes->analizarExtracto($filas, Formato99::sucursalDeArchivo($carga->archivo_nombre));
    }

    protected function aplicarFila(Carga $carga, object $f): array
    {
        $r = $this->fuentes->registrarMovimiento($f, (int) $carga->id);

        return $r === 'aplicada'
            ? ['estado' => Estados::FILA_APLICADA, 'mensaje' => 'Movimiento registrado ('.$f->concepto_norm.', '.$f->importe_norm.').', 'ref' => $f->guia_norm]
            : ['estado' => Estados::FILA_SIN_CAMBIO, 'codigo' => 'MOVIMIENTO_YA_REGISTRADO', 'mensaje' => 'El movimiento ya estaba registrado (archivo repetido o superpuesto). No se duplicó.'];
    }

    /** Las guías con acreditaciones nuevas se reclasifican (puede nacer su propuesta); nunca las ya aprobadas. */
    protected function despues(Carga $carga, array $tocadas): void
    {
        $clasificador = app(Clasificador99::class);

        foreach (array_chunk(array_values(array_unique($tocadas)), 300) as $lote) {
            foreach (DB::table('bylopez_lg_99_cartera')->whereIn('numero_guia', $lote)->where('propuesta_estado', '<>', 'aprobada')->pluck('id') as $id) {
                $clasificador->clasificar((int) $id);
            }
        }
    }
}
