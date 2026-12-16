@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Movimientos de cartera: el extracto de 99 tal como se cargó (cada línea una vez, con su huella). --}}
@php
    $conceptos = ['', 'preenvio_pagado', 'devolucion', 'envio_sin_contrapago', 'retiro', 'reintegro', 'ajuste'];
@endphp

<details class="c99-filtros-det" open data-c99-filtros>
    <summary class="lg-btn">{{ $t('filtro.filtrar') }}@if (array_filter(array_diff_key($filtros, ['estado' => 1]))) ·  ●@endif</summary>
<form method="GET" action="{{ $url() }}" class="lg-panel c99-filtros" data-filtros>
    <input type="hidden" name="tab" value="movimientos">
    <div><label>{{ $t('filtro.guia') }}</label><input class="lg-input" name="guia" value="{{ $filtros['guia'] ?? '' }}" inputmode="numeric"></div>
    <div>
        <label>{{ $t('filtro.concepto') }}</label>
        <select class="lg-input" name="concepto">
            @foreach ($conceptos as $co)
                <option value="{{ $co }}" @selected(($filtros['concepto'] ?? '') === $co)>{{ $co === '' ? $t('filtro.todos') : str_replace('_', ' ', $co) }}</option>
            @endforeach
        </select>
    </div>
    <div><label>{{ $t('filtro.desde') }}</label><input class="lg-input" type="date" name="desde" value="{{ $filtros['desde'] ?? '' }}"></div>
    <div><label>{{ $t('filtro.hasta') }}</label><input class="lg-input" type="date" name="hasta" value="{{ $filtros['hasta'] ?? '' }}"></div>
    <div class="c99-acciones">
        <button type="submit" class="lg-btn lge-principal">{{ $t('filtro.filtrar') }}</button>
        <a href="{{ $url(['tab' => 'movimientos']) }}" class="lg-btn">{{ $t('filtro.limpiar') }}</a>
    </div>
</form>
</details>

<div class="c99-kpis mt-3" style="grid-template-columns: repeat(2, minmax(0, 1fr))">
    <div class="lg-panel c99-kpi"><span class="lg-kpi-label">{{ $t('movs.entradas') }}</span><span class="c99-kpi-valor" data-suma-entradas>{{ Moneda::formatear($movimientos['entradas']) }}</span></div>
    <div class="lg-panel c99-kpi"><span class="lg-kpi-label">{{ $t('movs.salidas') }}</span><span class="c99-kpi-valor" data-suma-salidas>{{ Moneda::formatear($movimientos['salidas']) }}</span></div>
</div>

@if ($movimientos['filas']->isEmpty())
    <p class="lg-panel mt-3 p-6 text-center text-sm text-slate-500">{{ $t('vacio') }}</p>
@else
    <div class="lg-panel mt-3 overflow-hidden">
        <div class="c99-tabla-wrap">
            <table class="lg-table c99-tabla">
                <thead><tr><th>{{ $t('col.fecha') }}</th><th>{{ $t('col.tipo') }}</th><th>{{ $t('col.concepto') }}</th><th>{{ $t('col.guia') }}</th><th class="lg-num">{{ $t('col.valor') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($movimientos['filas'] as $m)
                        <tr data-movimiento="{{ $m->id }}">
                            <td class="lg-sub">{{ substr((string) $m->fecha, 0, 16) }}</td>
                            <td><span class="lg-pill lg-pill--{{ $m->tipo === 'entrada' ? 'verde' : 'amarillo' }}">{{ $m->tipo }}</span></td>
                            <td>{{ $m->concepto }}</td>
                            <td class="font-mono">{{ $m->numero_guia ?? '—' }}</td>
                            <td class="lg-num">{{ ($m->tipo === 'salida' ? '−' : '').Moneda::formatear($m->importe) }}</td>
                            <td class="lg-sub">@if ($m->retiro_id)<a class="lge-enlace" href="{{ $url(['tab' => 'retiros', 'retiro' => $m->retiro_id]) }}">#{{ $m->retiro_id }}</a>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="c99-pie">
            <span>{{ $t('pagina', ['p' => $movimientos['pagina'], 't' => $movimientos['paginas'], 'n' => $movimientos['total']]) }}</span>
            <span class="c99-acciones">
                @if ($movimientos['pagina'] > 1)<a class="lg-btn" href="{{ $url($base + ['page' => $movimientos['pagina'] - 1]) }}">{{ $t('acciones.anterior') }}</a>@endif
                @if ($movimientos['pagina'] < $movimientos['paginas'])<a class="lg-btn" href="{{ $url($base + ['page' => $movimientos['pagina'] + 1]) }}">{{ $t('acciones.siguiente') }}</a>@endif
            </span>
        </div>
    </div>
@endif
