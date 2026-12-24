<?php

namespace ByLopez\VentasAsesor\Services\Edicion;

use ByLopez\VentasAsesor\DataObjects\ConfirmacionVenta;
use ByLopez\VentasAsesor\DataObjects\SeleccionPropiedadComercial;
use ByLopez\VentasAsesor\Enums\EstadoBorradorVenta;
use ByLopez\VentasAsesor\Enums\TipoPropiedadComercial;
use ByLopez\VentasAsesor\Exceptions\EdicionPedidoInvalidaException as Invalida;
use ByLopez\VentasAsesor\Models\BorradorVenta;
use ByLopez\VentasAsesor\Models\PedidoEdicion;
use ByLopez\VentasAsesor\Services\Venta\NuevaVentaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;
use Webkul\Sales\Models\Order;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\User\Contracts\Admin;
use Webkul\User\Models\AdminProxy;

/**
 * GUARDAR una edicion (doc 36 §2): el borrador editado se confirma como un pedido nuevo y el original se retira. Una sola operacion
 * idempotente: repetir «Guardar» (doble clic, respuesta perdida, caida a la mitad) termina lo que falte y devuelve el mismo resultado.
 *
 *  1. Valida: edicion activa, quien guarda, motivo (obligatorio para asesor/administrador) y que haya cambios.
 *  2. Confirma el borrador con el flujo normal de Nueva venta (precios vigentes, cerco de stock — que NO cuenta lo retenido por ESTA
 *     edicion —, atribucion, rentabilidad y comisiones). La propiedad comercial se HEREDA del original: editar no mueve la venta ni
 *     la comision. Sin transaccion exterior (OrderRepository::create confirma por su cuenta). Si falla, el original sigue intacto y en
 *     edicion, con el error a la vista.
 *  3. Guarda el enlace al pedido nuevo (`nuevo_order_id`): desde aqui «Guardar» solo termina el traspaso.
 *  4. Finaliza, en UNA transaccion con el original bloqueado: retira el original (cantidades canceladas SIN liberar la reserva, que ya
 *     se libero al empezar) y traslada los pagos; marca la edicion `completada` con la foto de la comparacion.
 *
 * Nada historico se destruye: el original conserva lineas, factura, pagos (anulados logicamente) y mensajes.
 */
class ReemplazarPedidoService
{
    public function __construct(
        protected PoliticaEdicionPedido $politica,
        protected EditarPedidoService $edicion,
        protected NuevaVentaService $nuevaVenta,
        protected CompararEdicionService $comparador,
        protected TrasladarPagosEdicionService $pagos,
        protected OrderRepository $pedidos,
    ) {}

    /**
     * @return array{edicion_id: int, original: array{id: int, numero: string}, nuevo: array{id: int, numero: string, total: float}, ya_existia: bool, pagos: array<string, mixed>}
     *
     * @throws Invalida
     */
    public function guardar(Admin $actor, int $borradorId, int|float|string $totalEsperado, ?string $motivo = null): array
    {
        $edicion = $this->edicion->deBorrador($borradorId) ?? throw new Invalida(Invalida::BORRADOR_NO_ES_EDICION);

        if ($edicion->estado === PedidoEdicion::COMPLETADA) {
            return $this->resultado($edicion, true, $this->confirmacionExistente($actor, $edicion, $totalEsperado));
        }

        if (! $edicion->estaActiva()) {
            throw new Invalida(Invalida::EDICION_NO_ACTIVA);
        }

        if ((int) $edicion->actor_admin_id !== (int) $actor->id && $this->politica->tipoDeActor($actor) !== PoliticaEdicionPedido::TIPO_ADMINISTRADOR) {
            throw new Invalida(Invalida::SIN_PERMISO);
        }

        $motivo = $this->politica->motivoValido((string) $edicion->actor_tipo, $motivo);

        $confirmacion = null;

        if ($edicion->nuevo_order_id === null) {
            [$edicion, $confirmacion] = $this->crearPedidoCorregido($actor, $edicion, $totalEsperado, $motivo);
        }

        $this->finalizar($edicion, $actor);

        return $this->resultado($edicion->fresh(), false, $confirmacion ?? $this->confirmacionExistente($actor, $edicion, $totalEsperado));
    }

    /** Paso 2 y 3: confirma el borrador y guarda el enlace. Devuelve la edicion (con `nuevo_order_id`) y la confirmacion. */
    protected function crearPedidoCorregido(Admin $actor, PedidoEdicion $edicion, int|float|string $totalEsperado, ?string $motivo): array
    {
        $borrador = BorradorVenta::query()->findOrFail($edicion->borrador_id);
        $comparacion = null;

        // Con el borrador aun activo se compara (y se exige algun cambio); si ya se confirmo (reintento) no hay carrito que comparar.
        if ($borrador->estado === EstadoBorradorVenta::ACTIVO && $borrador->cart_id !== null) {
            $comparacion = $this->comparador->comparar((int) $edicion->original_order_id, (int) $borrador->cart_id);

            if (! $comparacion['hay_cambios']) {
                throw new Invalida(Invalida::SIN_CAMBIOS);
            }
        }

        $confirmacion = $this->nuevaVenta->confirmar((int) $borrador->id, $actor, $totalEsperado, $this->propiedadHeredada((int) $edicion->original_order_id));

        $edicion->update(array_filter([
            'nuevo_order_id' => (int) $confirmacion->orderId, 'motivo' => $motivo, 'comparacion' => $comparacion,
        ], fn ($v) => $v !== null));

        return [$edicion->fresh(), $confirmacion];
    }

    /** El borrador ya esta confirmado (reintento): la misma confirmacion, idempotente (D-55), sin crear nada. */
    protected function confirmacionExistente(Admin $actor, PedidoEdicion $edicion, int|float|string $totalEsperado): ConfirmacionVenta
    {
        return $this->nuevaVenta->confirmar((int) $edicion->borrador_id, $actor, $totalEsperado, $this->propiedadHeredada((int) $edicion->original_order_id));
    }

    /** Paso 4: retira el original y traslada los pagos; todo o nada y repetible. */
    protected function finalizar(PedidoEdicion $edicion, Admin $actor): void
    {
        try {
            DB::transaction(function () use ($edicion, $actor) {
                // Mismo orden de bloqueo que cancelar: pedidos por id ascendente, despues la edicion.
                $ids = [(int) $edicion->original_order_id, (int) $edicion->nuevo_order_id];
                sort($ids);
                DB::table('orders')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');

                $e = PedidoEdicion::query()->lockForUpdate()->findOrFail($edicion->id);

                if ($e->estado === PedidoEdicion::COMPLETADA) {
                    return;
                }

                $this->retirarOriginal((int) $e->original_order_id);
                $this->pagos->trasladar($e, $actor);

                $e->update(['estado' => PedidoEdicion::COMPLETADA, 'activa_order_id' => null, 'finalizada_en' => now()]);
            });
        } catch (Invalida $e) {
            throw $e;
        } catch (Throwable $e) {
            Log::error('ventas-asesor: la edicion creo el pedido corregido pero no pudo terminar el traspaso; repetir «Guardar» lo completa', [
                'edicion_id' => (int) $edicion->id, 'original' => (int) $edicion->original_order_id, 'nuevo' => (int) $edicion->nuevo_order_id, 'error' => $e->getMessage(),
            ]);

            throw new Invalida(Invalida::PAGOS_NO_TRASLADABLES, ['nuevo_order_id' => (int) $edicion->nuevo_order_id], 'El pedido corregido ya se creó, pero falta terminar el traspaso del pedido anterior. Vuelve a pulsar «Guardar cambios» para completarlo.');
        }
    }

    /**
     * Cancela lo pendiente de TODO el original SIN liberar reserva (ya se libero al empezar a editar). Mismas cantidades que el servicio
     * de cancelar pendiente de Logistica (padre e hijas), pero sin historial de cancelacion ni bloqueo por pagos: aqui el motivo es el
     * reemplazo y el dinero viaja al pedido corregido. Repetible: lo ya cancelado no se vuelve a sumar.
     */
    protected function retirarOriginal(int $orderId): void
    {
        $pedido = Order::query()->lockForUpdate()->findOrFail($orderId);

        foreach (DB::table('order_items')->where('order_id', $orderId)->whereNull('parent_id')->orderBy('id')->lockForUpdate()->get() as $linea) {
            if ((int) $linea->qty_shipped > 0 || (int) $linea->qty_refunded > 0) {
                throw new Invalida(Invalida::CON_DESPACHO);
            }

            DB::table('order_items')->where('id', $linea->id)->update(['qty_canceled' => (int) $linea->qty_ordered]);
            DB::table('order_items')->where('parent_id', $linea->id)->update(['qty_canceled' => DB::raw('qty_ordered')]);
        }

        $this->pedidos->updateOrderStatus($pedido->fresh());
    }

    /** La propiedad comercial del original (empresa, asesor o sin asignar) para el pedido corregido. */
    protected function propiedadHeredada(int $orderId): SeleccionPropiedadComercial
    {
        $a = DB::table('bylopez_va_order_attributions')->where('order_id', $orderId)->first(['commercial_owner_type', 'advisor_id']);
        $tipo = TipoPropiedadComercial::tryFrom((string) ($a->commercial_owner_type ?? '')) ?? TipoPropiedadComercial::SIN_ASIGNAR;
        $asesor = $tipo === TipoPropiedadComercial::ASESOR && $a->advisor_id !== null ? AdminProxy::modelClass()::query()->find((int) $a->advisor_id) : null;

        // Un asesor que ya no existe: se conserva como sin asignar antes que inventar un propietario.
        if ($tipo === TipoPropiedadComercial::ASESOR && $asesor === null) {
            $tipo = TipoPropiedadComercial::SIN_ASIGNAR;
        }

        return SeleccionPropiedadComercial::heredada($tipo, $asesor);
    }

    /** @return array<string, mixed> */
    protected function resultado(PedidoEdicion $edicion, bool $yaExistia, ConfirmacionVenta $confirmacion): array
    {
        $original = DB::table('orders')->where('id', $edicion->original_order_id)->first(['id', 'increment_id']);
        $nuevo = DB::table('orders')->where('id', $edicion->nuevo_order_id)->first(['id', 'increment_id', 'grand_total']);

        return [
            'edicion_id' => (int) $edicion->id,
            'original' => ['id' => (int) $original->id, 'numero' => (string) $original->increment_id],
            'nuevo' => ['id' => (int) $nuevo->id, 'numero' => (string) $nuevo->increment_id, 'total' => round((float) $nuevo->grand_total, 2)],
            'ya_existia' => $yaExistia,
            'comparacion' => $edicion->comparacion,
            // La misma respuesta que Nueva venta (la pantalla muestra el pedido creado igual) mas lo propio de la edicion.
            'confirmacion' => $confirmacion->toArray(),
        ];
    }
}
