<?php

namespace ByLopez\Logistica\Support\Posventa;

use ByLopez\Logistica\Contracts\PosventaFinanciera;
use ByLopez\VentasAsesor\Services\Cartera\CarteraConsultaService;
use ByLopez\VentasAsesor\Services\Comisiones\ReevaluacionComisionesService;
use ByLopez\VentasAsesor\Services\Credito\AplicarCreditoService;
use ByLopez\VentasAsesor\Services\Credito\CreditoClienteService;
use Illuminate\Support\Facades\DB;

/**
 * Adaptador de `PosventaFinanciera` a VentasAsesor. Junto a `CobroViaCartera`, es el UNICO archivo de Logistica que conoce a Cartera,
 * creditos y comisiones para la posventa. No reimplementa ninguna formula: pregunta a las fuentes unicas.
 */
class PosventaViaVentasAsesor implements PosventaFinanciera
{
    public function __construct(
        protected CarteraConsultaService $cartera,
        protected CreditoClienteService $credito,
        protected ReevaluacionComisionesService $comisiones,
        protected AplicarCreditoService $aplicar,
    ) {}

    public function situaciones(array $orderIds, bool $lecturaActual = false, array $devolucionSimulada = []): array
    {
        $ids = array_values(array_unique(array_map('intval', $orderIds)));
        $saldos = $this->cartera->saldosDePedidos($ids, $lecturaActual, $devolucionSimulada);
        $creditos = $this->credito->dePedidos($ids, $lecturaActual, $devolucionSimulada);
        $salida = [];

        foreach ($ids as $id) {
            $s = $saldos[$id] ?? null;

            if ($s === null) {
                continue;
            }

            $c = $creditos[$id] ?? [];
            $salida[$id] = [
                'order_id' => $id,
                'increment_id' => (string) $s->incrementId,
                'en_cartera' => (bool) $s->enCartera,
                'motivo_fuera' => $s->motivoFuera,
                'total' => round((float) $s->total, 2),
                'devuelto' => round((float) $s->devuelto, 2),
                'total_operativo' => round((float) $s->totalOperativo, 2),
                'aplicado' => round((float) $s->aplicadoTotal, 2),
                'verificado' => round((float) $s->verificado, 2),
                'sin_revisar' => round((float) $s->sinRevisar, 2),
                'saldo' => round((float) $s->saldo, 2),
                'saldo_a_favor' => round((float) $s->saldoAFavor, 2),
                'credito' => [
                    'economico' => (float) ($c['economico'] ?? 0),
                    'generado' => (float) ($c['generado'] ?? 0),
                    'usado' => (float) ($c['usado'] ?? 0),
                    'disponible' => (float) ($c['disponible'] ?? 0),
                    'sin_recibir' => (float) ($c['sin_recibir'] ?? 0),
                    'aplicado_a_este_pedido' => (float) ($c['aplicado_a_este_pedido'] ?? 0),
                ],
            ];
        }

        return $salida;
    }

    public function creditoDisponibleDelCliente(int $customerId): float
    {
        return (float) $this->credito->delCliente($customerId)['total_disponible'];
    }

    public function deudaDeOtrosPedidos(int $customerId, array $excepto = []): float
    {
        $ids = DB::table('orders')->where('customer_id', $customerId)->whereNotIn('id', $excepto ?: [0])->pluck('id')->map(fn ($i) => (int) $i)->all();
        $deuda = 0.0;

        foreach ($this->cartera->saldosDePedidos($ids) as $s) {
            $deuda += $s->enCartera ? (float) $s->saldo : 0.0;
        }

        return round($deuda, 2);
    }

    public function aplicarCreditoDePosventa(\Webkul\User\Contracts\Admin $actor, int $origenId, int $destinoId, float $monto, string $clave, float $tope, string $motivo): array
    {
        try {
            return $this->aplicar->aplicarPorPosventa($actor, $origenId, $destinoId, number_format($monto, 2, '.', ''), $clave, $tope, $motivo);
        } catch (\ByLopez\VentasAsesor\Exceptions\OperacionCreditoInvalidaException $e) {
            throw new \ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException(
                \ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException::COBRO_RECHAZADO, ['causa' => $e->getMessage(), 'codigo_credito' => $e->codigo ?? null], $e->getMessage(),
            );
        }
    }

    public function reevaluarComisiones(array $orderIds, string $origen): void
    {
        $this->comisiones->solicitar($orderIds, $origen);
    }
}
