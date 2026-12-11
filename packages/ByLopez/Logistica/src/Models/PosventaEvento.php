<?php

namespace ByLopez\Logistica\Models;

use Illuminate\Database\Eloquent\Model;

/** Historial de acciones de una posventa. Solo se agrega: nunca se edita ni se borra. */
class PosventaEvento extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'bylopez_lg_posventa_eventos';

    protected $guarded = [];

    protected $casts = ['detalle' => 'array', 'posventa_id' => 'integer', 'actor_admin_id' => 'integer'];
}
