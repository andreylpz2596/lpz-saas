<?php

namespace ByLopez\Logistica\Support;

use ByLopez\Logistica\Contracts\FotoFinancieraPedido;

/** Implementacion por defecto: sin Cartera no hay pagos que fotografiar. */
class SinFotoFinanciera implements FotoFinancieraPedido
{
    public function dePedido(int $orderId): array
    {
        return ['total' => null, 'pagos' => []];
    }
}
