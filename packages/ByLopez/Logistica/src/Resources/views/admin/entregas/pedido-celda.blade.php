{{-- Pedido de un envio en la bandeja: el numero abre el pedido en OTRA pestaña (la bandeja y sus filtros no se pierden)
     y debajo cuanto lleva despachado; en ambar si lleva 3 dias o mas con unidades pendientes. --}}
@php
    $despachado = $e->despachado_en ? \Illuminate\Support\Carbon::parse($e->despachado_en) : null;
    $dias = $despachado ? (int) $despachado->copy()->startOfDay()->diffInDays(now()->startOfDay()) : null;
@endphp
<p class="font-bold text-gray-900 dark:text-white">
    <a href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $e->order_id]) }}" target="_blank" rel="noopener"
       class="lg-pedido-link" title="{{ trans('logistica::app.entregas.abrir-pedido') }}" data-logistica="abrir-pedido">#{{ $e->increment_id }}&nbsp;↗</a>
    <span class="lg-sub">· @lang('logistica::app.entregas.col-envio') #{{ $e->shipment_id }}</span>
</p>
<p class="lg-sub">{{ $e->cliente }}</p>
@if ($despachado)
    <p class="lg-sub {{ $dias >= 3 && $e->pendientes > 0 ? 'lg-antiguedad--alerta' : '' }}" data-antiguedad="{{ $dias }}">
        {{ $dias === 0
            ? trans('logistica::app.entregas.despachado-hoy')
            : trans('logistica::app.entregas.despachado-hace', ['fecha' => $despachado->locale(app()->getLocale())->isoFormat('D MMM'), 'dias' => $dias]) }}
    </p>
@endif
