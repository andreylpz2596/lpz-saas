<?php

namespace ByLopez\VentasAsesor\Services\Edicion;

use ByLopez\VentasAsesor\Enums\EstadoPago;
use Illuminate\Support\Facades\DB;

/**
 * Que cambio entre el pedido original y el borrador de la edicion (doc 36 §2). Solo lectura. Es lo que la pantalla muestra en la
 * tarjeta «Qué cambió» y lo que queda guardado como foto al terminar la edicion.
 *
 * Una linea se identifica por su VARIANTE (la talla/color en un configurable; el propio producto en un simple). Tipos de cambio:
 * `quitada`, `agregada`, `cantidad` (misma prenda, otra cantidad) y `precio` (misma prenda y cantidad, otro precio unitario: el
 * borrador usa los precios vigentes hoy).
 */
class CompararEdicionService
{
    /**
     * @return array{
     *   lineas: list<array{tipo: string, variante_id: int, etiqueta: string, antes: int, despues: int, precio_antes: float, precio_despues: float}>,
     *   hay_cambios: bool, total_antes: float, total_despues: ?float, diferencia: ?float,
     *   pagado: array{verificado: float, sin_revisar: float, total: float}, saldo_despues: ?float, a_favor_despues: ?float
     * }
     */
    public function comparar(int $orderId, ?int $cartId): array
    {
        $antes = $this->lineasDePedido($orderId);
        $despues = $cartId === null ? [] : $this->lineasDeCarrito($cartId);
        $lineas = [];

        foreach ($antes + $despues as $varianteId => $_) {
            $a = $antes[$varianteId] ?? null;
            $d = $despues[$varianteId] ?? null;
            $etiqueta = (string) (($d ?? $a)['etiqueta']);

            $tipo = match (true) {
                $a !== null && $d === null => 'quitada',
                $a === null && $d !== null => 'agregada',
                $a['cantidad'] !== $d['cantidad'] => 'cantidad',
                abs($a['precio'] - $d['precio']) > 0.009 => 'precio',
                default => null,
            };

            if ($tipo !== null) {
                $lineas[] = [
                    'tipo' => $tipo, 'variante_id' => (int) $varianteId, 'etiqueta' => $etiqueta,
                    'antes' => (int) ($a['cantidad'] ?? 0), 'despues' => (int) ($d['cantidad'] ?? 0),
                    'precio_antes' => (float) ($a['precio'] ?? 0), 'precio_despues' => (float) ($d['precio'] ?? 0),
                ];
            }
        }

        $totalAntes = round((float) DB::table('orders')->where('id', $orderId)->value('grand_total'), 2);
        $totalDespues = $cartId === null ? null : round((float) DB::table('cart')->where('id', $cartId)->value('grand_total'), 2);
        $pagado = $this->pagado($orderId);
        $resto = $totalDespues === null ? null : round($totalDespues - $pagado['total'], 2);

        return [
            'lineas' => $lineas,
            'hay_cambios' => $lineas !== [] || ($totalDespues !== null && abs($totalDespues - $totalAntes) > 0.009),
            'total_antes' => $totalAntes,
            'total_despues' => $totalDespues,
            'diferencia' => $totalDespues === null ? null : round($totalDespues - $totalAntes, 2),
            'pagado' => $pagado,
            'saldo_despues' => $resto !== null && $resto > 0 ? $resto : ($resto === null ? null : 0.0),
            'a_favor_despues' => $resto !== null && $resto < 0 ? round(-$resto, 2) : ($resto === null ? null : 0.0),
        ];
    }

    /** Lo ya pagado al pedido original (aplicaciones activas de pagos que cuentan): verificado y sin revisar. */
    public function pagado(int $orderId): array
    {
        $filas = DB::table('bylopez_va_aplicaciones_pago as a')
            ->join('bylopez_va_pagos as p', 'p.id', '=', 'a.pago_id')
            ->where('a.order_id', $orderId)->whereNull('a.anulada_en')
            ->whereIn('p.estado', [EstadoPago::CONFIRMADO->value, EstadoPago::SIN_REVISAR->value])
            ->groupBy('p.estado')->selectRaw('p.estado, SUM(a.monto) AS monto')->pluck('monto', 'estado');

        $verificado = round((float) ($filas[EstadoPago::CONFIRMADO->value] ?? 0), 2);
        $sinRevisar = round((float) ($filas[EstadoPago::SIN_REVISAR->value] ?? 0), 2);

        return ['verificado' => $verificado, 'sin_revisar' => $sinRevisar, 'total' => round($verificado + $sinRevisar, 2)];
    }

    /** @return array<int, array{etiqueta: string, cantidad: int, precio: float}> variante_id => linea */
    protected function lineasDePedido(int $orderId): array
    {
        $salida = [];

        foreach (DB::table('order_items')->where('order_id', $orderId)->whereNull('parent_id')->orderBy('id')->get(['id', 'product_id', 'type', 'name', 'qty_ordered', 'price', 'additional']) as $l) {
            $varianteId = $l->type === 'configurable' ? (int) DB::table('order_items')->where('parent_id', $l->id)->value('product_id') : (int) $l->product_id;
            $salida[$varianteId] = [
                'etiqueta' => $this->etiqueta((string) $l->name, $l->additional), 'cantidad' => (int) $l->qty_ordered, 'precio' => round((float) $l->price, 2),
            ];
        }

        return $salida;
    }

    /** @return array<int, array{etiqueta: string, cantidad: int, precio: float}> */
    protected function lineasDeCarrito(int $cartId): array
    {
        $salida = [];

        foreach (DB::table('cart_items')->where('cart_id', $cartId)->whereNull('parent_id')->orderBy('id')->get(['id', 'product_id', 'type', 'name', 'quantity', 'price', 'additional']) as $l) {
            $varianteId = $l->type === 'configurable' ? (int) DB::table('cart_items')->where('parent_id', $l->id)->value('product_id') : (int) $l->product_id;
            $salida[$varianteId] = [
                'etiqueta' => $this->etiqueta((string) $l->name, $l->additional), 'cantidad' => (int) $l->quantity, 'precio' => round((float) $l->price, 2),
            ];
        }

        return $salida;
    }

    /** «Camiseta oversize — Rojo, L»: nombre + las opciones elegidas (color/talla) tal como las guarda Bagisto en `additional`. */
    protected function etiqueta(string $nombre, mixed $additional): string
    {
        $datos = is_string($additional) ? (json_decode($additional, true) ?: []) : (array) $additional;
        $opciones = [];

        foreach ((array) ($datos['attributes'] ?? []) as $atributo) {
            if (is_array($atributo) && ($atributo['option_label'] ?? '') !== '') {
                $opciones[] = (string) $atributo['option_label'];
            }
        }

        return $opciones === [] ? $nombre : $nombre.' — '.implode(', ', $opciones);
    }
}
