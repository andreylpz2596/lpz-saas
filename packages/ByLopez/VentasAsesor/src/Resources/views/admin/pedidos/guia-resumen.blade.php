{{-- Transportadora y guia debajo del estado de despacho (dato del envio; el PDF se ofrece aparte en las acciones). --}}
{{-- E4: una guia PENDIENTE (la genera la transportadora) se muestra como aviso con el boton «Agregar guia» (la asesora, en sus pedidos). --}}
@foreach (array_slice($pedido->guias ?? [], 0, 2) as $g)
    @if (! empty($g['pendiente']))
        <div class="mt-1">
            @include('logistica::admin.guias.pendiente-aviso', [
                'g' => $g,
                'url' => route('admin.ventas_asesor.pedidos.guia.agregar', ['pedido' => $pedido->id, 'guia' => $g['id']]),
                'pedido' => $pedido->increment_id,
            ])
        </div>
    @else
        <p class="va-sub" data-guia-resumen>
            {{ $g['transportadora'] }} &middot; <span class="font-semibold">{{ $g['numero_guia'] }}</span>
            @if ($g['tracking'])
                &middot;
                @if ($g['tracking_es_url'])
                    <a href="{{ $g['tracking'] }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline">@lang('logistica::app.despachos.modal.tracking-l')</a>
                @else
                    {{ $g['tracking'] }}
                @endif
            @endif
        </p>
    @endif
@endforeach
@if (count($pedido->guias ?? []) > 2)
    <p class="va-sub">+{{ count($pedido->guias) - 2 }}</p>
@endif
