<?php

namespace ByLopez\VentasAsesor\Support\Logistica;

use ByLopez\Logistica\Contracts\AlcancePedidoLogistica;
use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * «Cambiar envío» (decisión de Camilo): administrador y asesora, cada una en los pedidos que VE. Mismo alcance que «Pedidos»:
 * `view_all` = todos, `view_own` = los atribuidos a esa asesora, ninguno = nada. El administrador (permisos «all») ve todos.
 */
class AlcancePedidoDelAsesor implements AlcancePedidoLogistica
{
    public function __construct(protected AutorizacionVentasAsesor $ventas) {}

    public function alcanza(?Admin $actor, int $orderId): bool
    {
        if ($actor === null) {
            return false;
        }

        $asesor = DB::table('bylopez_va_order_attributions')->where('order_id', $orderId)->value('advisor_id');

        return $this->ventas->puedeVerRegistroDe($actor, $asesor === null ? null : (int) $asesor);
    }
}
