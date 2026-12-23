{{-- Boton «Reembolso»: SOLO el administrador autorizado, y solo si el pedido aun admite reembolso. El controlador lo vuelve a exigir. --}}
@php
    $puedeReembolsar = app(\ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor::class)->puedeReembolsarPedido(auth()->guard('admin')->user())
        && ! in_array($pedido->status ?? null, ['closed', 'canceled', 'fraud'], true);
@endphp

@if ($puedeReembolsar)
    <a
        href="{{ route('admin.ventas_asesor.pedidos.reembolso.create', $pedido->id) }}"
        class="{{ $claseBotonReembolso ?? 'secondary-button shrink-0' }}"
        data-reembolso="{{ $pedido->id }}"
    >
        <span class="icon-cancel text-xl"></span>
        @lang('ventasasesor::app.reembolso.boton')
    </a>
@endif
