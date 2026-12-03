{{-- Pendientes de seguimiento (solo lectura). Cada bloque solo aparece si tiene algo; se puede plegar. Lista (no tabla) para
     que en el celular se lea sin desplazamiento lateral. --}}
@php
    $fechaArranque = \Illuminate\Support\Carbon::parse(config('logistica.seguimiento.arranque_operacion'))->locale(app()->getLocale())->isoFormat('D MMM YYYY');
    $dinero = fn ($v) => $v === null || $v === '' ? '—' : '$ '.number_format((float) $v, 0, ',', '.');
@endphp

@if ($guias99['total'] > 0 || $guias99['historicas'] > 0)
    <details class="lg-panel mt-3 p-4" data-seguimiento="guias-99" @if ($guias99['total'] > 0) open @endif>
        <summary class="lg-seg-titulo">
            @lang('logistica::app.seguimiento.titulo-99')
            <span class="lg-pill {{ $guias99['total'] > 0 ? 'lg-pill--rojo' : '' }}" data-total="{{ $guias99['total'] }}">{{ $guias99['total'] }}</span>
        </summary>
        <p class="lg-sub mt-2">@lang('logistica::app.seguimiento.ayuda-99', ['fecha' => $fechaArranque])</p>

        @if ($guias99['total'] > 0)
            <ul class="lg-seg-lista">
                @foreach ($guias99['guias'] as $g)
                    <li class="lg-seg-item" data-guia-99="{{ $g->guia }}">
                        <span class="lg-seg-fuerte">{{ $g->guia }}</span>
                        <span class="lg-sub">{{ $g->transportadora }}</span>
                        <span class="lg-sub">@lang('logistica::app.seguimiento.col-fecha'): {{ \Illuminate\Support\Str::of((string) $g->fecha_envio)->substr(0, 10) }}</span>
                        <span class="lg-sub">@lang('logistica::app.seguimiento.col-estado'): {{ $g->estado ?: '—' }}</span>
                        <span class="lg-sub">@lang('logistica::app.seguimiento.col-valor'): {{ $dinero($g->valor) }}</span>
                    </li>
                @endforeach
            </ul>
            @if ($guias99['total'] > $guias99['guias']->count())
                <p class="lg-sub mt-2">@lang('logistica::app.seguimiento.mas', ['n' => $guias99['guias']->count(), 'total' => $guias99['total']])</p>
            @endif
        @else
            <p class="lg-sub mt-2">@lang('logistica::app.seguimiento.ninguna')</p>
        @endif

        @if ($guias99['historicas'] > 0)
            <p class="lg-sub mt-2" data-historicas="{{ $guias99['historicas'] }}">@lang('logistica::app.seguimiento.historicas', ['n' => $guias99['historicas'], 'fecha' => $fechaArranque])</p>
        @endif
    </details>
@endif

@if ($sinGuia['total'] > 0)
    <details class="lg-panel mt-3 p-4" data-seguimiento="sin-guia" open>
        <summary class="lg-seg-titulo">
            @lang('logistica::app.seguimiento.titulo-sin-guia', ['horas' => $sinGuia['horas']])
            <span class="lg-pill lg-pill--rojo" data-total="{{ $sinGuia['total'] }}">{{ $sinGuia['total'] }}</span>
        </summary>
        <p class="lg-sub mt-2">@lang('logistica::app.seguimiento.ayuda-sin-guia')</p>
        <ul class="lg-seg-lista">
            @foreach ($sinGuia['pedidos'] as $p)
                <li class="lg-seg-item" data-pedido-sin-guia="{{ $p->id }}">
                    <a href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $p->id]) }}" target="_blank" rel="noopener" class="lg-pedido-link lg-seg-fuerte">#{{ $p->increment_id }}&nbsp;↗</a>
                    <span class="lg-sub">{{ $p->cliente }}</span>
                    <span class="lg-sub">@lang('logistica::app.seguimiento.col-creado'): {{ \Illuminate\Support\Carbon::parse($p->created_at)->locale(app()->getLocale())->isoFormat('D MMM, HH:mm') }}</span>
                    <span class="lg-sub">@lang('logistica::app.seguimiento.col-unidades'): {{ (int) $p->unidades }}</span>
                    <span class="lg-sub">{{ $dinero($p->grand_total) }}</span>
                </li>
            @endforeach
        </ul>
        @if ($sinGuia['total'] > $sinGuia['pedidos']->count())
            <p class="lg-sub mt-2">@lang('logistica::app.seguimiento.mas', ['n' => $sinGuia['pedidos']->count(), 'total' => $sinGuia['total']])</p>
        @endif
    </details>
@endif

