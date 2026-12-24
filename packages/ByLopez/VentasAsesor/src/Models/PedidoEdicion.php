<?php

namespace ByLopez\VentasAsesor\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Edicion de un pedido (doc 36): el proceso que termina en un pedido corregido que reemplaza al original. Ver la migracion
 * `2026_12_23_000001` para el significado de cada estado y del candado `activa_order_id`.
 */
class PedidoEdicion extends Model
{
    public const EN_EDICION = 'en_edicion';

    public const COMPLETADA = 'completada';

    public const CANCELADA = 'cancelada';

    public const VENCIDA = 'vencida';

    protected $table = 'bylopez_va_pedido_ediciones';

    protected $fillable = [
        'original_order_id', 'activa_order_id', 'nuevo_order_id', 'borrador_id', 'estado', 'actor_tipo', 'actor_admin_id',
        'actor_name_snapshot', 'motivo', 'comparacion', 'vence_en', 'finalizada_en',
    ];

    protected $casts = [
        'original_order_id' => 'integer', 'activa_order_id' => 'integer', 'nuevo_order_id' => 'integer', 'borrador_id' => 'integer',
        'actor_admin_id' => 'integer', 'comparacion' => 'array', 'vence_en' => 'datetime', 'finalizada_en' => 'datetime',
    ];

    public function lineas(): HasMany
    {
        return $this->hasMany(PedidoEdicionLinea::class, 'edicion_id');
    }

    public function estaActiva(): bool
    {
        return $this->estado === self::EN_EDICION;
    }
}
