<?php

namespace ByLopez\VentasAsesor\Http\Controllers\Admin;

use ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Webkul\Sales\Exceptions\InvalidRefundQuantityException;
use Webkul\Sales\Repositories\OrderRepository;
use Webkul\Sales\Repositories\RefundRepository;

/**
 * «Reembolso» del pedido desde Mis ventas — SOLO el administrador autorizado.
 *
 * Replica el reembolso NATIVO de Bagisto (Webkul\Admin\Http\Controllers\Sales\RefundController) y delega en el MISMO
 * RefundRepository: crea el Refund, devuelve las unidades al inventario, recalcula los totales del pedido y fija su estado
 * (todo reembolsado/cancelado → «Cerrado») y dispara `sales.refund.save.after` (comisiones se reevaluan; Cartera lo marca
 * «por revisar»). No se toca el core: solo cambia la puerta de entrada (quien puede y desde donde).
 */
class ReembolsoPedidoController extends Controller
{
    public function __construct(
        protected AutorizacionVentasAsesor $autorizacion,
        protected OrderRepository $pedidos,
        protected RefundRepository $reembolsos,
    ) {}

    public function create(int $pedido): View|RedirectResponse
    {
        $this->exigirAdministrador();

        $order = $this->pedidos->findOrFail($pedido);

        if (! $order->canRefund()) {
            session()->flash('error', trans('ventasasesor::app.reembolso.no-aplica'));

            return redirect()->route('admin.ventas_asesor.pedidos.index', ['pedido' => $order->id]);
        }

        return view('ventasasesor::admin.pedidos.reembolso', ['pedido' => $order]);
    }

    public function totales(Request $request, int $pedido): JsonResponse
    {
        $this->exigirAdministrador();

        try {
            return response()->json($this->reembolsos->getOrderItemsRefundSummary($this->normalizar($request->input('refund', [])), $pedido));
        } catch (\Exception $e) {
            return response()->json(['message' => $e->getMessage()], 400);
        }
    }

    public function store(Request $request, int $pedido): RedirectResponse
    {
        $this->exigirAdministrador();

        $request->validate([
            'refund.items' => 'array',
            'refund.items.*' => 'nullable|numeric|min:0',
            'refund.shipping' => 'nullable|numeric|min:0',
            'refund.adjustment_refund' => 'nullable|numeric|min:0',
            'refund.adjustment_fee' => 'nullable|numeric|min:0',
        ]);

        $volver = redirect()->route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido]);
        $datos = ['refund' => $this->normalizar($request->input('refund', []))];

        try {
            // Un solo reembolso a la vez por pedido: el cerrojo evita que un doble clic valide dos veces la misma cantidad.
            DB::transaction(function () use ($pedido, $datos) {
                DB::table('orders')->where('id', $pedido)->lockForUpdate()->value('id');

                $order = $this->pedidos->findOrFail($pedido);

                if (! $order->canRefund()) {
                    throw new \RuntimeException(trans('ventasasesor::app.reembolso.no-aplica'));
                }

                $totales = $this->reembolsos->getOrderItemsRefundSummary($datos['refund'], $pedido);

                if (! $totales) {
                    throw new InvalidRefundQuantityException(trans('admin::app.sales.refunds.create.invalid-qty'));
                }

                $maximo = $totales['grand_total']['price'] - $order->refunds()->sum('base_adjustment_refund');
                $monto = $totales['grand_total']['price'] - $totales['shipping']['price'] + $datos['refund']['shipping'] + $datos['refund']['adjustment_refund'] - $datos['refund']['adjustment_fee'];

                if (! $monto) {
                    throw new \RuntimeException(trans('admin::app.sales.refunds.create.invalid-refund-amount-error'));
                }

                if ($monto > $maximo) {
                    throw new \RuntimeException(trans('admin::app.sales.refunds.create.refund-limit-error', ['amount' => core()->formatBasePrice($maximo)]));
                }

                $this->reembolsos->create(array_merge($datos, ['order_id' => $pedido]));
            });
        } catch (InvalidRefundQuantityException|\RuntimeException $e) {
            session()->flash('error', $e->getMessage());

            return redirect()->route('admin.ventas_asesor.pedidos.reembolso.create', $pedido);
        }

        session()->flash('success', trans('admin::app.sales.refunds.create.create-success'));

        return $volver;
    }

    /** @param  array<string, mixed>  $refund */
    private function normalizar(array $refund): array
    {
        return [
            'items' => array_filter((array) ($refund['items'] ?? []), fn ($q) => is_numeric($q) && (float) $q > 0),
            'shipping' => (float) ($refund['shipping'] ?? 0),
            'adjustment_refund' => (float) ($refund['adjustment_refund'] ?? 0),
            'adjustment_fee' => (float) ($refund['adjustment_fee'] ?? 0),
        ];
    }

    private function exigirAdministrador(): void
    {
        abort_unless($this->autorizacion->puedeReembolsarPedido(auth()->guard('admin')->user()), 403);
    }
}
