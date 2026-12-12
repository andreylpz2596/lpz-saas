<?php

namespace ByLopez\Logistica\Support;

use ByLopez\Logistica\Contracts\AlcancePedidoLogistica;
use Webkul\User\Contracts\Admin;

/** Alcance por defecto (sin VentasAsesor): quien tiene el permiso de la acción opera sobre cualquier pedido. */
class AlcanceTodosLosPedidos implements AlcancePedidoLogistica
{
    public function alcanza(?Admin $actor, int $orderId): bool
    {
        return $actor !== null;
    }
}
