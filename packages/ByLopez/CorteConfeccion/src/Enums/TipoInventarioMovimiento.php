<?php

namespace ByLopez\CorteConfeccion\Enums;

enum TipoInventarioMovimiento: string
{
    case EntradaConfeccion = 'entrada_confeccion';
    case AjusteManual = 'ajuste_manual';
    case ReingresoDevolucion = 'reingreso_devolucion';
    case ConteoFisico = 'conteo_fisico';
    case IntercambioTercero = 'intercambio_tercero';

    public function label(): string
    {
        return match ($this) {
            self::EntradaConfeccion => 'Entrada confeccion',
            self::AjusteManual => 'Ajuste manual',
            self::ReingresoDevolucion => 'Reingreso por devolucion',
            self::ConteoFisico => 'Conteo fisico (cargue)',
            self::IntercambioTercero => 'Intercambio con tercero',
        };
    }
}
