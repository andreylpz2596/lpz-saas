<?php

namespace ByLopez\Logistica\Models;

use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use Illuminate\Database\Eloquent\Model;

/** Historial de una guia (correccion, incorporacion de guia posterior y cambio de envio). SOLO DE ADICION: no se edita ni se borra. Lo escriben CorregirGuiaService, AgregarGuiaService y CambiarEnvioService. */
class GuiaCorreccion extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'bylopez_lg_guia_correcciones';

    protected $fillable = [
        'guia_id', 'order_id', 'shipment_id', 'tipo', 'numero_anterior', 'numero_nuevo', 'transportadora_anterior',
        'transportadora_nueva', 'flete_anterior', 'flete_nuevo', 'detalle', 'motivo', 'actor_admin_id', 'actor_name_snapshot',
    ];

    protected $casts = [
        'detalle' => 'array',
        'guia_id' => 'integer',
        'order_id' => 'integer',
        'shipment_id' => 'integer',
        'flete_anterior' => 'decimal:2',
        'flete_nuevo' => 'decimal:2',
        'actor_admin_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::updating(fn (self $c) => throw new Invalida(Invalida::REGISTRO_INMUTABLE, ['correccion' => $c->getKey()]));
        static::deleting(fn (self $c) => throw new Invalida(Invalida::REGISTRO_INMUTABLE, ['correccion' => $c->getKey()]));
    }
}
