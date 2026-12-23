{{-- Boton «Reembolso»: SOLO el administrador autorizado, y solo si el pedido aun admite reembolso. El controlador lo vuelve a exigir. --}}
@php
    $puedeReembolsar = app(\ByLopez\VentasAsesor\Support\AutorizacionVentasAsesor::class)->puedeReembolsarPedido(auth()->guard('admin')->user())
        && ! in_array($pedido->status ?? null, ['closed', 'canceled', 'fraud'], true);
@endphp

@if ($puedeReembolsar)
    @pushOnce("styles")
        {{-- Tailwind del admin no escanea ByLopez y Vue descarta <style> en el contenido: el color propio va en la pila del <head> (prefijo rb-). --}}
        <style>
            .rb-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; flex-shrink: 0; padding: 8px 14px; border-radius: 6px; border: 1px solid #dc2626; background: #dc2626; color: #fff; font-weight: 600; line-height: 1.25; text-decoration: none; cursor: pointer; transition: background .15s, border-color .15s; }
            .rb-btn:hover { background: #b91c1c; border-color: #b91c1c; color: #fff; }
            .rb-btn:focus-visible { outline: 2px solid #fca5a5; outline-offset: 2px; }
            .rb-btn-sm { padding: 3px 8px; font-size: 12px; }
        </style>
    @endPushOnce

    <a
        href="{{ route('admin.ventas_asesor.pedidos.reembolso.create', $pedido->id) }}"
        class="{{ $claseBotonReembolso ?? 'rb-btn' }}"
        data-reembolso="{{ $pedido->id }}"
    >
        <span class="icon-cancel text-xl"></span>
        @lang('ventasasesor::app.reembolso.boton')
    </a>
@endif
