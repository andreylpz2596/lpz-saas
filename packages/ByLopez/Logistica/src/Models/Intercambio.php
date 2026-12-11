<?php

namespace ByLopez\Logistica\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Intercambio de prendas con un tercero (otro negocio). Solo inventario: sin cliente, pedido ni dinero. Lo escribe unicamente
 * `Services\Posventa\IntercambioTerceroService` (registrar y anular).
 */
class Intercambio extends Model
{
    public const APLICADO = 'aplicado';

    public const ANULADO = 'anulado';

    protected $table = 'bylopez_lg_intercambios';

    protected $guarded = [];

    protected $casts = [
        'inventory_source_id' => 'integer',
        'actor_admin_id' => 'integer',
        'fecha' => 'date',
        'anulada_en' => 'datetime',
    ];

    public function lineas(): HasMany
    {
        return $this->hasMany(IntercambioLinea::class, 'intercambio_id');
    }

    /** «Creaciones  Mati » y «creaciones mati» son el mismo tercero. */
    public static function clave(string $nombre): string
    {
        return mb_strtolower(preg_replace('/\s+/u', ' ', trim($nombre)) ?? '');
    }
}
