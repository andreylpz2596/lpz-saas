<?php

namespace ByLopez\Logistica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que ENTRA en una posventa: una fila por linea del pedido original. `valor_devuelto` solo existe una vez recibida. */
class PosventaLinea extends Model
{
    public const UPDATED_AT = null;

    public const REINGRESADO = 'reingresado';

    public const SIN_APTAS = 'sin_aptas';

    public const NO_APLICA = 'no_aplica';

    protected $table = 'bylopez_lg_posventa_lineas';

    protected $guarded = [];

    protected $casts = [
        'posventa_id' => 'integer',
        'order_id' => 'integer',
        'order_item_id' => 'integer',
        'product_id' => 'integer',
        'cantidad' => 'integer',
        'recibidas' => 'integer',
        'aptas' => 'integer',
        'novedad' => 'integer',
        'reingresado_en' => 'datetime',
    ];

    public function posventa(): BelongsTo
    {
        return $this->belongsTo(Posventa::class, 'posventa_id');
    }
}
