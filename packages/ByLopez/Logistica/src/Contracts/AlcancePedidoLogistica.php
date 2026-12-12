<?php

namespace ByLopez\Logistica\Contracts;

use Webkul\User\Contracts\Admin;

/**
 * Sobre qué pedidos puede operar alguien que ya tiene el permiso de la acción (p. ej. «Cambiar envío»). Logistica no conoce
 * la propiedad comercial: por defecto alcanza a todos; VentasAsesor lo limita a los pedidos que esa persona ve (`view_own` /
 * `view_all`). Decide el backend: ocultar un botón no autoriza nada.
 */
interface AlcancePedidoLogistica
{
    public function alcanza(?Admin $actor, int $orderId): bool;
}
