<?php

namespace ByLopez\VentasAsesor\Models;

use Illuminate\Database\Eloquent\Model;

/** Unidades cuya reserva se libero al empezar a editar (por linea del pedido original y producto). Ver PedidoEdicion. */
class PedidoEdicionLinea extends Model
{
    public $timestamps = false;

    protected $table = 'bylopez_va_pedido_edicion_lineas';

    protected $fillable = ['edicion_id', 'order_item_id', 'product_id', 'channel_id', 'cantidad'];

    protected $casts = ['edicion_id' => 'integer', 'order_item_id' => 'integer', 'product_id' => 'integer', 'channel_id' => 'integer', 'cantidad' => 'integer'];
}
