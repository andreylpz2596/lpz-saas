<?php

namespace ByLopez\Logistica\Models;

use ByLopez\Logistica\Enums\CategoriaPosventa;
use ByLopez\Logistica\Enums\EstadoPosventa;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * POSVENTA: devolucion o cambio de mercancia YA entregada. Cabecera y fuente de trazabilidad. La escriben unicamente los
 * servicios de `Services\Posventa` (registrar, aprobar, recibir, anular).
 */
class Posventa extends Model
{
    public const TIPO_DEVOLUCION = 'devolucion';

    public const TIPO_CAMBIO = 'cambio';

    public const CANAL_MOSTRADOR = 'mostrador';

    public const CANAL_ENVIO = 'envio';

    protected $table = 'bylopez_lg_posventas';

    protected $guarded = [];

    protected $casts = [
        'customer_id' => 'integer',
        'categoria' => CategoriaPosventa::class,
        'estado' => EstadoPosventa::class,
        'inventory_source_id' => 'integer',
        'fuera_de_plazo' => 'boolean',
        'requiere_aprobacion' => 'boolean',
        'order_cambio_id' => 'integer',
        'actor_admin_id' => 'integer',
        'fecha_solicitud' => 'date',
        'fecha_recepcion' => 'date',
        'recibida_en' => 'datetime',
        'decidida_en' => 'datetime',
        'anulada_en' => 'datetime',
        'financiero' => 'array',
    ];

    public function lineas(): HasMany
    {
        return $this->hasMany(PosventaLinea::class, 'posventa_id');
    }

    public function salidas(): HasMany
    {
        return $this->hasMany(PosventaSalida::class, 'posventa_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(PosventaEvento::class, 'posventa_id');
    }

    public function esCambio(): bool
    {
        return $this->tipo === self::TIPO_CAMBIO;
    }
}
