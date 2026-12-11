<?php

namespace ByLopez\Logistica\Contracts;

/**
 * Frontera de Logistica con Cartera, creditos (D10) y comisiones para la POSVENTA. Logistica no calcula saldos, creditos ni
 * comisiones: los PIDE a sus fuentes unicas (CarteraConsultaService, CreditoClienteService, ReevaluacionComisionesService). Todo
 * lo que devuelve es lectura derivada; nada se persiste aqui.
 */
interface PosventaFinanciera
{
    /**
     * Situacion de Cartera y credito de cada pedido, opcionalmente SIMULANDO una devolucion recibida (`$devolucionSimulada`:
     * order_id => [valor, unidades]). Con la simulacion es la misma formula que usara Cartera cuando la recepcion exista.
     *
     * @param  list<int>  $orderIds
     * @param  array<int, array{valor: float, unidades: int}>  $devolucionSimulada
     * @return array<int, array{
     *     order_id: int, increment_id: string, en_cartera: bool, motivo_fuera: ?string, total: float, devuelto: float, total_operativo: float,
     *     aplicado: float, verificado: float, sin_revisar: float, saldo: float, saldo_a_favor: float,
     *     credito: array{economico: float, generado: float, usado: float, disponible: float, sin_recibir: float, aplicado_a_este_pedido: float},
     * }>
     */
    public function situaciones(array $orderIds, bool $lecturaActual = false, array $devolucionSimulada = []): array;

    /** Credito real DISPONIBLE del cliente (suma de los pedidos con credito generado y no consumido). */
    public function creditoDisponibleDelCliente(int $customerId): float;

    /** Saldo pendiente de pago de los OTROS pedidos del cliente (advertencia de deudas), sin los pedidos indicados. @param  list<int>  $excepto */
    public function deudaDeOtrosPedidos(int $customerId, array $excepto = []): float;

    /**
     * Aplica el credito que genero UNA posventa a su pedido de cambio (D-PV-12). No concede acceso general al credito: `$tope` es lo que
     * esa posventa genero en el pedido origen. Idempotente por `$clave`. Devuelve el movimiento del ledger de D10.
     *
     * @return array{movimiento_id: int, pago_id: int, monto: float, duplicado: bool}
     */
    public function aplicarCreditoDePosventa(\Webkul\User\Contracts\Admin $actor, int $origenId, int $destinoId, float $monto, string $clave, float $tope, string $motivo): array;

    /** Encola la reevaluacion de comisiones de esos pedidos (se procesa tras el commit). Nunca lanza. @param  list<int>  $orderIds */
    public function reevaluarComisiones(array $orderIds, string $origen): void;
}
