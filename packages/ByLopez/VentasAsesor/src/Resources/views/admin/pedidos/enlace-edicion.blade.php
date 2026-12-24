{{-- Enlace entre un pedido y su version corregida (doc 36): «Reemplaza al #X» / «Reemplazado por #N». Solo lectura. --}}
@php
    $vinculosEdicion = app(\ByLopez\VentasAsesor\Services\Edicion\PoliticaEdicionPedido::class)->vinculos((int) $pedido->id);
    $enlaceEdicion = fn (int $id) => route('admin.ventas_asesor.pedidos.index', ['pedido' => $id]);
@endphp

@if ($vinculosEdicion['reemplaza'] || $vinculosEdicion['reemplazado_por'])
    <div class="mt-2 rounded-md border border-blue-200 bg-blue-50 px-3 py-2 text-sm text-blue-900 dark:border-blue-900 dark:bg-blue-950 dark:text-blue-100" data-enlace-edicion>
        @if ($vinculosEdicion['reemplazado_por'])
            ✏️ @lang('ventasasesor::app.editar-pedido.reemplazado-por')
            <a class="font-bold underline" href="{{ $enlaceEdicion($vinculosEdicion['reemplazado_por']['id']) }}">#{{ $vinculosEdicion['reemplazado_por']['numero'] }}</a>
            — este pedido quedó anulado y sus pagos pasaron al nuevo.
        @else
            ✏️ @lang('ventasasesor::app.editar-pedido.reemplaza')
            <a class="font-bold underline" href="{{ $enlaceEdicion($vinculosEdicion['reemplaza']['id']) }}">#{{ $vinculosEdicion['reemplaza']['numero'] }}</a>
            — es la versión corregida; lo ya pagado pasó a este pedido.
        @endif
    </div>
@endif
