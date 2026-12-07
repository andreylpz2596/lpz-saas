<?php

namespace ByLopez\VentasAsesor\Support\Logistica;

use ByLopez\Logistica\Contracts\FotoFinancieraPedido;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use Illuminate\Support\Facades\DB;

/**
 * E1: total del pedido segun Cartera y los pagos con aplicacion ACTIVA (no anulada), con el monto aplicado a ESTE pedido, su medio y
 * su estado al momento. Solo lectura. Se lee dentro de la transaccion del despacho, con el pedido ya bloqueado.
 */
class FotoFinancieraDesdeCartera implements FotoFinancieraPedido
{
    public function __construct(protected CarteraConsultaService $cartera) {}

    public function dePedido(int $orderId): array
    {
        $saldo = $this->cartera->saldosDePedidos([$orderId])[$orderId] ?? null;

        $pagos = DB::table('bylopez_va_aplicaciones_pago as a')->join('bylopez_va_pagos as p', 'p.id', '=', 'a.pago_id')
            ->where('a.order_id', $orderId)->whereNull('a.anulada_en')->orderBy('p.id')
            ->groupBy('p.id', 'p.medio_cobro', 'p.estado')
            ->selectRaw('p.id, p.medio_cobro, p.estado, SUM(a.monto) AS monto')
            ->get()
            ->map(fn ($p) => ['pago_id' => (int) $p->id, 'monto' => round((float) $p->monto, 2), 'medio' => (string) $p->medio_cobro, 'estado' => (string) $p->estado])
            ->all();

        return ['total' => $saldo === null ? null : round((float) $saldo->total, 2), 'pagos' => $pagos];
    }
}
