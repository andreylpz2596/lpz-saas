<?php

namespace ByLopez\VentasAsesor\Services\Edicion;

use ByLopez\VentasAsesor\Enums\EstadoBorradorVenta;
use ByLopez\VentasAsesor\Exceptions\EdicionPedidoInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\BorradorVenta;
use ByLopez\VentasAsesor\Models\PedidoEdicion;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Checkout\Models\CartProxy;
use Webkul\User\Contracts\Admin;

/**
 * Editar pedido (doc 36): empezar, continuar, cancelar y vencer una edicion. Guardarla (reemplazar el pedido) es de
 * ReemplazarPedidoService.
 *
 * EMPEZAR (una operacion bloqueada): valida con PoliticaEdicionPedido bajo el bloqueo del pedido, crea el registro (`en_edicion`,
 * con vencimiento), libera la reserva del original y anota las unidades retenidas (RetencionStockEdicion). Despues arma el borrador
 * con las prendas del pedido (CrearBorradorDesdePedidoService). Si armar el borrador falla, la edicion se cancela y el stock se
 * restaura: nunca queda una retencion sin borrador. Repetir «Editar» sobre una edicion propia activa devuelve la misma (idempotente).
 *
 * CANCELAR / VENCER: restaura la reserva EXACTA (siempre cabe: el cerco impidio que alguien mas la vendiera) y descarta el borrador.
 */
class EditarPedidoService
{
    /** Horas que una edicion sin guardar retiene el stock antes de vencer. */
    public const VIGENCIA_HORAS = 2;

    public function __construct(
        protected PoliticaEdicionPedido $politica,
        protected RetencionStockEdicion $retencion,
        protected CrearBorradorDesdePedidoService $borradorDesdePedido,
        protected CompararEdicionService $comparador,
    ) {}

    /**
     * @return array{edicion: PedidoEdicion, borrador_id: int, continua: bool}
     *
     * @throws Invalida
     */
    public function iniciar(Admin $actor, int $orderId): array
    {
        // Las vencidas liberan su stock ANTES de evaluar (la de este mismo pedido puede estar vencida).
        $this->vencerVencidas();

        $reindexar = [];
        [$edicion, $continua] = DB::transaction(function () use ($actor, $orderId, &$reindexar) {
            $r = $this->politica->exigir($actor, $orderId, true);

            // Edicion propia ya activa: se continua (el stock ya esta retenido). Si se cayo antes de armar el borrador, se arma ahora.
            if ($r['edicion'] !== null) {
                $r['edicion']->update(['vence_en' => now()->addHours(self::VIGENCIA_HORAS)]);

                return [$r['edicion'], $r['edicion']->borrador_id !== null];
            }

            // El administrador puede quedarse con una edicion que dejo otra persona: la anterior se cancela y se restaura.
            $ajena = PedidoEdicion::query()->where('original_order_id', $orderId)->where('estado', PedidoEdicion::EN_EDICION)->lockForUpdate()->first();

            if ($ajena !== null) {
                $reindexar = $this->cerrar($ajena, PedidoEdicion::CANCELADA);
            }

            $edicion = PedidoEdicion::query()->create([
                'original_order_id' => $orderId, 'activa_order_id' => $orderId, 'estado' => PedidoEdicion::EN_EDICION,
                'actor_tipo' => $r['tipo'], 'actor_admin_id' => (int) $actor->id, 'actor_name_snapshot' => mb_substr((string) $actor->name, 0, 191),
                'vence_en' => now()->addHours(self::VIGENCIA_HORAS),
            ]);

            $canal = (int) DB::table('orders')->where('id', $orderId)->value('channel_id');
            $reindexar = array_merge($reindexar, $this->retencion->retener($edicion, $orderId, $canal));

            return [$edicion, false];
        });

        $this->retencion->reindexar($reindexar);

        if ($continua) {
            return ['edicion' => $edicion, 'borrador_id' => (int) $edicion->borrador_id, 'continua' => true];
        }

        try {
            $borrador = $this->borradorDesdePedido->crear($actor, $orderId, $edicion);
            $edicion->update(['borrador_id' => $borrador->id]);
        } catch (Throwable $e) {
            // Sin borrador no hay edicion: se devuelve el stock y se conserva la causa real.
            $this->cancelar($actor, (int) $edicion->id, true);

            throw $e;
        }

        return ['edicion' => $edicion->fresh(), 'borrador_id' => (int) $borrador->id, 'continua' => false];
    }

    /**
     * Cancela la edicion: restaura la reserva y descarta el borrador. Quien la empezo o el administrador autorizado. Idempotente.
     *
     * @throws Invalida
     */
    public function cancelar(Admin $actor, int $edicionId, bool $sinPermisos = false): PedidoEdicion
    {
        $edicion = PedidoEdicion::query()->find($edicionId) ?? throw new Invalida(Invalida::EDICION_INEXISTENTE);

        if (! $sinPermisos && (int) $edicion->actor_admin_id !== (int) $actor->id && $this->politica->tipoDeActor($actor) !== PoliticaEdicionPedido::TIPO_ADMINISTRADOR) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $reindexar = [];

        DB::transaction(function () use ($edicionId, &$reindexar) {
            $edicion = PedidoEdicion::query()->lockForUpdate()->find($edicionId);

            if ($edicion !== null && $edicion->estaActiva()) {
                $reindexar = $this->cerrar($edicion, PedidoEdicion::CANCELADA);
            }
        });

        $this->retencion->reindexar($reindexar);
        $this->descartarBorrador($edicion->fresh());

        return $edicion->fresh();
    }

    /** El borrador se elimino desde «Ventas en curso»: si era una edicion, se cancela y el stock vuelve. Devuelve si lo era. */
    public function alDescartarBorrador(Admin $actor, int $borradorId): bool
    {
        $edicion = $this->deBorrador($borradorId);

        if ($edicion === null || ! $edicion->estaActiva()) {
            return false;
        }

        $this->cancelar($actor, (int) $edicion->id);

        return true;
    }

    /** Vence las ediciones sin guardar cuyo plazo paso (comando programado y revision al empezar). Devuelve cuantas. */
    public function vencerVencidas(): int
    {
        if (! PoliticaEdicionPedido::disponible()) {
            return 0;
        }

        $vencidas = PedidoEdicion::query()->where('estado', PedidoEdicion::EN_EDICION)->where('vence_en', '<', now())->pluck('id');
        $n = 0;

        foreach ($vencidas as $id) {
            $reindexar = [];

            DB::transaction(function () use ($id, &$reindexar, &$n) {
                $edicion = PedidoEdicion::query()->lockForUpdate()->find($id);

                // Una edicion cuyo borrador esta confirmando no se vence: el guardado en curso la termina.
                if ($edicion === null || ! $edicion->estaActiva() || $this->confirmando($edicion)) {
                    return;
                }

                $reindexar = $this->cerrar($edicion, PedidoEdicion::VENCIDA);
                $n++;
            });

            $this->retencion->reindexar($reindexar);

            try {
                $this->descartarBorrador(PedidoEdicion::query()->find($id));
            } catch (Throwable $e) {
                Log::warning('ventas-asesor: no se pudo descartar el borrador de una edicion vencida', ['edicion_id' => $id, 'error' => $e->getMessage()]);
            }
        }

        return $n;
    }

    public function deBorrador(int $borradorId): ?PedidoEdicion
    {
        return PoliticaEdicionPedido::disponible() ? PedidoEdicion::query()->where('borrador_id', $borradorId)->first() : null;
    }

    /**
     * Lo que la pantalla de Nueva venta muestra cuando el borrador es una edicion (null si no lo es): el pedido que se reemplaza,
     * el vencimiento, si el motivo es obligatorio y la comparacion al momento.
     *
     * @return array<string, mixed>|null
     */
    public function contexto(int $borradorId, ?Admin $actor): ?array
    {
        $edicion = $this->deBorrador($borradorId);

        if ($edicion === null) {
            return null;
        }

        $original = DB::table('orders')->where('id', $edicion->original_order_id)->first(['id', 'increment_id', 'grand_total']);
        $cartId = BorradorVenta::query()->whereKey($borradorId)->value('cart_id');
        $tipo = $edicion->actor_tipo;

        return [
            'edicion_id' => (int) $edicion->id,
            'estado' => $edicion->estado,
            'pedido' => ['id' => (int) $original->id, 'numero' => (string) $original->increment_id, 'total' => round((float) $original->grand_total, 2)],
            'nuevo_order_id' => $edicion->nuevo_order_id,
            'vence_en' => $edicion->vence_en?->toIso8601String(),
            'tipo' => $tipo,
            'motivo_obligatorio' => $tipo !== PoliticaEdicionPedido::TIPO_CLIENTE,
            'editor' => $edicion->actor_name_snapshot,
            'comparacion' => $edicion->estaActiva() ? $this->comparador->comparar((int) $original->id, $cartId === null ? null : (int) $cartId) : ($edicion->comparacion ?? null),
        ];
    }

    /**
     * Cierra la edicion (restaura la reserva, libera el candado). Dentro de una transaccion con la edicion bloqueada.
     *
     * @return list<int> productos para reindexar
     */
    protected function cerrar(PedidoEdicion $edicion, string $estado): array
    {
        // Se bloquea el pedido original igual que al guardar: guardar y cancelar se serializan y quien llega segundo ve lo que dejo el otro.
        DB::table('orders')->where('id', $edicion->original_order_id)->lockForUpdate()->value('id');
        $productos = $this->retencion->restaurar($edicion);

        $edicion->update(['estado' => $estado, 'activa_order_id' => null, 'finalizada_en' => now()]);

        return $productos;
    }

    protected function confirmando(PedidoEdicion $edicion): bool
    {
        return $edicion->borrador_id !== null
            && BorradorVenta::query()->whereKey($edicion->borrador_id)->where('estado', EstadoBorradorVenta::CONFIRMANDO->value)->exists();
    }

    /** Descarta el borrador de una edicion terminada sin guardar (solo si sigue activo; nunca uno confirmando o confirmado). */
    protected function descartarBorrador(?PedidoEdicion $edicion): void
    {
        if ($edicion === null || $edicion->borrador_id === null) {
            return;
        }

        DB::transaction(function () use ($edicion) {
            $borrador = BorradorVenta::query()->lockForUpdate()->find($edicion->borrador_id);

            if ($borrador === null || $borrador->estado !== EstadoBorradorVenta::ACTIVO) {
                return;
            }

            $cartId = $borrador->cart_id;
            $borrador->update(['estado' => EstadoBorradorVenta::DESCARTADO]);

            if ($cartId !== null) {
                CartProxy::modelClass()::query()->whereKey($cartId)->delete();
            }
        });
    }
}
