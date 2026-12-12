<?php

namespace ByLopez\Logistica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Lo que SALE en un cambio: la prenda nueva, con el precio vigente del grupo del cliente congelado al registrar. */
class PosventaSalida extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'bylopez_lg_posventa_salidas';

    protected $guarded = [];

    protected $casts = [
        'posventa_id' => 'integer',
        'product_id' => 'integer',
        'cantidad' => 'integer',
        'customer_group_id' => 'integer',
        'order_item_id' => 'integer',
    ];

    public function posventa(): BelongsTo
    {
        return $this->belongsTo(Posventa::class, 'posventa_id');
    }
}
