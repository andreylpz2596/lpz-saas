<?php

namespace ByLopez\Logistica\Services\Posventa;

use ByLopez\Logistica\Contracts\PedidoDeCambio;
use ByLopez\Logistica\Contracts\PosventaFinanciera;
use ByLopez\Logistica\Enums\CategoriaPosventa;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Models\Posventa;
use ByLopez\Logistica\Support\AutorizacionLogistica;
use Illuminate\Support\Facades\DB;
use Webkul\User\Contracts\Admin;

/**
 * POSVENTA · PASO 4 «Confirmar»: vista previa de DOS resumenes separados, calculada SIN escribir nada.
 *
 *   MOVIMIENTO DE INVENTARIO  — que entra a bodega (y en que condicion) y que sale.
 *   MOVIMIENTO FINANCIERO     — valor historico devuelto, saldo original antes/despues, pagos confirmados, credito REAL generado,
 *                               credito aplicable, valor de las prendas nuevas, saldo pendiente y diferencia comercial.
 *
 * Toda cifra viene de las fuentes unicas: Cartera y D10 con una devolucion SIMULADA (la misma formula que usara la recepcion real),
 * el catalogo de venta para precio y stock. «Diferencia comercial» (prendas nuevas − lo devuelto) NO es dinero exigible ahora: lo que
 * se cobra es el SALDO del pedido de cambio tras aplicar el credito real.
 */
class PrevisualizarPosventaService
{
    public function __construct(
        protected AutorizacionLogistica $autorizacion,
        protected ConsultaPosventaService $consulta,
        protected RecibirPosventaService $recepcion,
        protected PosventaFinanciera $financiera,
        protected PedidoDeCambio $pedidos,
    ) {}

    /**
     * @param  array<int, int>  $lineas  order_item_id => unidades a devolver
     * @param  array<int, int>  $salidas  product_id (variante nueva) => unidades
     * @return array<string, mixed>
     */
    public function previsualizar(?Admin $actor, int $customerId, array $lineas, array $salidas, string $categoria = 'devolucion_comercial'): array
    {
        if (! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA)
            && ! $this->autorizacion->tienePermiso($actor, AutorizacionLogistica::PERMISO_POSVENTA_REGISTRAR)) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $cat = CategoriaPosventa::tryFrom($categoria) ?? throw new Invalida(Invalida::POSVENTA_CATEGORIA_INVALIDA, ['categoria' => $categoria]);
        $devolvibles = $this->consulta->devolvibles($customerId, null, array_map('intval', array_keys($lineas)))->keyBy('order_item_id');
        $advertencias = [];
        $entra = [];
        $simulada = [];
        $valorDevuelto = 0.0;
        $fuera = false;

        foreach ($lineas as $itemId => $cantidad) {
            $d = $devolvibles->get((int) $itemId) ?? throw new Invalida(Invalida::POSVENTA_LINEA_AJENA, ['order_item_id' => $itemId]);

            if ((int) $cantidad < 1 || (int) $cantidad > $d['devolvible']) {
                throw new Invalida(Invalida::POSVENTA_CANTIDAD_EXCEDE_DEVOLVIBLE, ['order_item_id' => $itemId, 'sku' => $d['sku'], 'devolvible' => $d['devolvible'], 'solicitadas' => (int) $cantidad]);
            }

            $valor = round($d['valor_unitario'] * (int) $cantidad, 2);
            $valorDevuelto += $valor;
            $fuera = $fuera || ! $d['dentro_de_plazo'];
            $simulada[$d['order_id']] = [
                'valor' => ($simulada[$d['order_id']]['valor'] ?? 0.0) + $valor,
                'unidades' => ($simulada[$d['order_id']]['unidades'] ?? 0) + (int) $cantidad,
            ];

            $origen = $this->recepcion->origenDeLinea((int) $itemId);
            $conteo = $this->recepcion->conteoPosterior((int) $d['product_id'], $origen['bodega'], $origen['entregada_en']);

            if ($conteo->isNotEmpty()) {
                $advertencias[] = ['codigo' => 'conteo_posterior', 'sku' => $d['sku'], 'detalle' => 'Hubo un conteo fisico o ajuste manual de esta variante despues de la entrega: confirma que las prendas no estaban ya contadas.'];
            }

            $entra[] = [
                'order_item_id' => (int) $itemId, 'pedido' => $d['pedido'], 'sku' => $d['sku'], 'nombre' => $d['nombre'], 'cantidad' => (int) $cantidad,
                'condicion' => 'apta_a_confirmar_por_bodega', 'bodega_id' => $origen['bodega'], 'valor_unitario' => $d['valor_unitario'], 'valor' => $valor,
            ];
        }

        $fueraDePlazo = $fuera && $cat->sujetaAPlazoComercial();

        if ($fueraDePlazo) {
            $advertencias[] = ['codigo' => 'fuera_de_plazo', 'detalle' => 'Fuera del plazo comercial de '.ConsultaPosventaService::plazoDias().' dias: queda pendiente de aprobacion de administracion.'];
        }

        if ($cat->esDerechoOError()) {
            $advertencias[] = ['codigo' => 'requiere_revision', 'detalle' => 'Garantia, retracto o error de despacho: administracion la revisa; el plazo comercial no la bloquea.'];
        }

        $orderIds = array_map('intval', array_keys($simulada));
        $antes = $this->financiera->situaciones($orderIds);
        $despues = $this->financiera->situaciones($orderIds, false, $simulada);
        $pedidos = [];
        $creditoReal = 0.0;

        foreach ($orderIds as $id) {
            $a = $antes[$id] ?? null;
            $d = $despues[$id] ?? null;

            if ($a === null || $d === null) {
                continue;
            }

            $generado = round(max(0.0, $d['credito']['disponible'] - $a['credito']['disponible']), 2);
            $creditoReal += $generado;
            $pedidos[] = [
                'order_id' => $id, 'pedido' => $d['increment_id'], 'en_cartera' => $d['en_cartera'],
                'total' => $d['total'], 'pagos_confirmados' => $d['verificado'], 'aplicado' => $d['aplicado'],
                'saldo_antes' => $a['saldo'], 'saldo_despues' => $d['saldo'],
                'total_operativo_antes' => $a['total_operativo'], 'total_operativo_despues' => $d['total_operativo'],
                'credito_real_generado' => $generado, 'credito_tope' => $generado,
            ];
        }

        $sale = [];
        $valorNuevo = 0.0;

        foreach ($salidas as $productId => $cantidad) {
            $v = $this->pedidos->variante($customerId, (int) $productId, (int) $cantidad);
            $subtotal = round(($v['precio_unitario'] ?? 0.0) * (int) $cantidad, 2);
            $valorNuevo += $subtotal;
            $suficiente = ! $v['gestiona_stock'] || $v['stock_vendible'] >= (int) $cantidad;

            if (! $suficiente) {
                $advertencias[] = ['codigo' => 'sin_stock', 'sku' => $v['sku'], 'detalle' => 'Stock vendible insuficiente ('.$v['stock_vendible'].' disponibles): no se puede cambiar por esta prenda ahora.'];
            }

            $sale[] = [
                'product_id' => (int) $productId, 'sku' => $v['sku'], 'nombre' => $v['nombre'], 'cantidad' => (int) $cantidad,
                'precio_unitario' => $v['precio_unitario'], 'valor' => $subtotal, 'stock_vendible' => $v['stock_vendible'], 'stock_suficiente' => $suficiente,
            ];
        }

        $deudaOtros = $this->financiera->deudaDeOtrosPedidos($customerId, $orderIds);

        if ($deudaOtros > 0) {
            $advertencias[] = ['codigo' => 'deuda_otros_pedidos', 'monto' => $deudaOtros, 'detalle' => 'El cliente tiene deuda pendiente en otros pedidos.'];
        }

        $creditoAplicable = round(min($creditoReal, $valorNuevo), 2);

        return [
            'tipo' => $salidas === [] ? Posventa::TIPO_DEVOLUCION : Posventa::TIPO_CAMBIO,
            'requiere_aprobacion' => $fueraDePlazo || $cat->esDerechoOError(),
            'fuera_de_plazo' => $fueraDePlazo,
            'inventario' => ['entra' => $entra, 'sale' => $sale],
            'financiero' => [
                'valor_historico_devuelto' => round($valorDevuelto, 2),
                'pedidos_origen' => $pedidos,
                'credito_real_generado' => round($creditoReal, 2),
                'valor_prendas_nuevas' => round($valorNuevo, 2),
                'credito_aplicable' => $creditoAplicable,
                'flete_adicional' => 0.0,
                // Lo que realmente queda por cobrar del pedido de cambio tras aplicar el credito REAL (no la diferencia comercial).
                'saldo_pendiente_cambio' => round(max(0.0, $valorNuevo - $creditoAplicable), 2),
                'diferencia_comercial' => round($valorNuevo - $valorDevuelto, 2),
                'credito_sobrante' => round(max(0.0, $creditoReal - $valorNuevo), 2),
                'deuda_otros_pedidos' => $deudaOtros,
            ],
            'advertencias' => $advertencias,
        ];
    }
}
