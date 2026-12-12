<?php

namespace ByLopez\VentasAsesor\Support\Logistica;

use ByLopez\Logistica\Contracts\CobroEnvioPedido;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use ByLopez\Logistica\Support\CobroEnvioBagisto;
use ByLopez\Logistica\Support\Moneda;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;

/**
 * Cobro de envío del pedido con la guarda de CARTERA: lo ya aplicado al pedido (verificado + sin revisar + Transactions
 * ajenas) no puede quedar por encima del total nuevo, y un pedido que Cartera marca «requiere revisión» no se toca.
 * Bajar el total por debajo de lo pagado dejaría un saldo a favor que hoy no tiene flujo (D10): se rechaza con el motivo.
 * Lo de Bagisto (factura abierta, sin reembolso, sin impuesto en el envío) lo revisa CobroEnvioBagisto.
 */
class CobroEnvioConCartera implements CobroEnvioPedido
{
    public function __construct(
        protected CobroEnvioBagisto $bagisto,
        protected CarteraConsultaService $cartera,
    ) {}

    public function cobroActual(int $orderId): float
    {
        return $this->bagisto->cobroActual($orderId);
    }

    public function bloqueo(int $orderId, float $nuevo): ?array
    {
        if ($b = $this->bagisto->bloqueo($orderId, $nuevo)) {
            return $b;
        }

        $saldo = $this->cartera->saldosDePedidos([$orderId], lecturaActual: true)[$orderId] ?? null;

        if ($saldo === null || ! $saldo->enCartera) {
            return null;
        }

        if ($saldo->requiereRevision) {
            return [Invalida::COBRO_ENVIO_NO_AJUSTABLE, ['causa' => 'cartera']];
        }

        $totalNuevo = round($saldo->total - $this->bagisto->cobroActual($orderId) + $nuevo, 2);

        if ((float) $saldo->aplicadoTotal > $totalNuevo + 0.004) {
            return [Invalida::COBRO_ENVIO_SUPERA_PAGADO, ['pagado' => Moneda::formatear((float) $saldo->aplicadoTotal), 'total' => Moneda::formatear($totalNuevo)]];
        }

        return null;
    }

    public function aplicar(int $orderId, float $nuevo, string $metodo): array
    {
        if ($b = $this->bloqueo($orderId, $nuevo)) {
            throw new Invalida($b[0], $b[1]);
        }

        return $this->bagisto->aplicar($orderId, $nuevo, $metodo);
    }
}
