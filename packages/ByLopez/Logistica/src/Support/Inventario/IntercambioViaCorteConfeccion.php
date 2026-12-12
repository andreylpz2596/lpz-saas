<?php

namespace ByLopez\Logistica\Support\Inventario;

use ByLopez\CorteConfeccion\Enums\TipoInventarioMovimiento;
use ByLopez\CorteConfeccion\Services\InventarioMovimientoService;
use ByLopez\Logistica\Contracts\MueveInventarioTercero;
use ByLopez\Logistica\Exceptions\OperacionLogisticaInvalidaException as Invalida;
use Illuminate\Validation\ValidationException;
use Webkul\User\Contracts\Admin;

/**
 * Adaptador de `MueveInventarioTercero` al libro de inventario de CorteConfeccion (`registrarEntradaExterna` /
 * `registrarSalidaExterna`, tipo `intercambio_tercero`, origen `intercambio_tercero` + id del intercambio).
 */
class IntercambioViaCorteConfeccion implements MueveInventarioTercero
{
    public const ORIGEN = 'intercambio_tercero';

    public function __construct(protected InventarioMovimientoService $inventario) {}

    public function entrar(Admin $actor, int $productId, int $inventorySourceId, int $cantidad, string $motivo, int $intercambioId, string $clave): array
    {
        return $this->mover('registrarEntradaExterna', $actor, $productId, $inventorySourceId, $cantidad, $motivo, $intercambioId, $clave);
    }

    public function sacar(Admin $actor, int $productId, int $inventorySourceId, int $cantidad, string $motivo, int $intercambioId, string $clave): array
    {
        return $this->mover('registrarSalidaExterna', $actor, $productId, $inventorySourceId, $cantidad, $motivo, $intercambioId, $clave);
    }

    private function mover(string $metodo, Admin $actor, int $productId, int $inventorySourceId, int $cantidad, string $motivo, int $intercambioId, string $clave): array
    {
        try {
            $movimiento = $this->inventario->{$metodo}([
                'product_id' => $productId,
                'inventory_source_id' => $inventorySourceId,
                'cantidad' => $cantidad,
                'tipo' => TipoInventarioMovimiento::IntercambioTercero,
                'motivo' => $motivo,
                'idempotency_key' => $clave,
                'origen_tipo' => self::ORIGEN,
                'origen_id' => $intercambioId,
                'admin_id' => (int) $actor->id,
                'admin_nombre' => (string) $actor->name,
            ]);
        } catch (ValidationException $e) {
            throw new Invalida(Invalida::INTERCAMBIO_INVENTARIO, ['product_id' => $productId, 'causa' => collect($e->errors())->flatten()->implode(' ')]);
        }

        return [
            'movimiento_id' => (int) $movimiento->id,
            'anterior' => (int) $movimiento->cantidad_anterior,
            'nueva' => (int) $movimiento->cantidad_nueva,
        ];
    }
}
