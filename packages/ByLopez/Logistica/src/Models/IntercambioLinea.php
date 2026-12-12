<?php

namespace ByLopez\Logistica\Models;

use Illuminate\Database\Eloquent\Model;

/** Una variante que SALE (entregamos) o ENTRA (recibimos) en un intercambio con un tercero. */
class IntercambioLinea extends Model
{
    public const SALE = 'sale';

    public const ENTRA = 'entra';

    public const UPDATED_AT = null;

    protected $table = 'bylopez_lg_intercambio_lineas';

    protected $guarded = [];

    protected $casts = [
        'intercambio_id' => 'integer',
        'product_id' => 'integer',
        'cantidad' => 'integer',
        'movimiento_inventario_id' => 'integer',
        'movimiento_reverso_id' => 'integer',
    ];
}
