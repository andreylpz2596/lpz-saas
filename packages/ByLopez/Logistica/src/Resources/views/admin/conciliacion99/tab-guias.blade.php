@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Guías y recaudos / Diferencias e incidencias: la cartera de 99 vinculada con ByLopez, su clasificación y la propuesta de cobro. --}}
@php
    $estado = $filtros['estado'] ?? '';
    $esIncidencias = $tab === 'diferencias';
    $estados = $esIncidencias
        ? \ByLopez\Logistica\Http\Controllers\Admin\Conciliacion99Controller::INCIDENCIAS
        : ['', 'intervencion', 'pendiente', 'aprobada', 'por_justificar', 'descartada', 'con_saldo', 'acreditado', 'con_pedido', 'diferencias', 'conciliable', 'sin_entrega', 'sin_acreditacion', 'sin_pedido', 'ya_cobrado', 'devolucion_reportada', 'no_pagado'];
    $etiquetaEstado = fn ($e) => match (true) {
        $e === '' => $t('filtro.todos'),
        in_array($e, ['pendiente', 'aprobada', 'descartada', 'diferencias', 'acreditado', 'con_pedido', 'intervencion', 'por_justificar', 'con_saldo', 'por_acreditar'], true) => $t('filtro.'.$e),
        default => $t('clasificaciones.'.$e),
    };
    $seleccionable = $admin && ! $esIncidencias;
@endphp

@if ($esIncidencias)
    <div class="c99-chips mb-3" data-incidencias>
        @foreach ($estados as $e)
            <a href="{{ $url(['tab' => 'diferencias', 'estado' => $e]) }}" class="c99-chip {{ $estado === $e && empty($filtros['incidencia']) ? 'c99-chip--activa' : '' }}">{{ $etiquetaEstado($e) }}</a>
        @endforeach
        <a href="{{ $url(['tab' => 'diferencias', 'incidencia' => 'por_acreditar']) }}" class="c99-chip {{ ($filtros['incidencia'] ?? null) === 'por_acreditar' ? 'c99-chip--activa' : '' }}" data-chip-por-acreditar>{{ $t('filtro.por_acreditar') }}</a>
    </div>
@endif

@isset($porAcreditar)
    <div class="lg-panel mb-3 p-3" data-por-acreditar>
        <h2 class="text-base font-bold text-gray-900 dark:text-white">{{ $t('filtro.por_acreditar') }}</h2>
        <p class="lg-sub">{{ $t('kpi_ayuda.por_acreditar') }}</p>
        @if ($porAcreditar === [])
            <p class="lg-sub mt-2">{{ $t('vacio') }}</p>
        @else
            <div class="c99-movs mt-2">
                @foreach ($porAcreditar as $g)
                    <label><span><a class="lge-enlace" href="{{ route('admin.sales.orders.view', $g->order_id) }}" target="_blank" rel="noopener">{{ $g->increment_id }}</a> · <span class="font-mono">{{ $g->numero_guia }}</span> <span class="lg-sub">{{ $t('col.entregado', ['f' => substr((string) $g->entregado_en, 0, 10)]) }}</span></span><strong>{{ Moneda::formatear($g->recaudo_esperado) }}</strong></label>
                @endforeach
            </div>
        @endif
    </div>
@endisset

<details class="c99-filtros-det" open data-c99-filtros>
    <summary class="lg-btn">{{ $t('filtro.filtrar') }}@if (array_filter(array_diff_key($filtros, ['estado' => 1]))) ·  ●@endif</summary>
<form method="GET" action="{{ $url() }}" class="lg-panel c99-filtros" data-filtros>
    <input type="hidden" name="tab" value="{{ $tab }}">
    <div><label>{{ $t('filtro.pedido') }}</label><input class="lg-input" name="pedido" value="{{ $filtros['pedido'] ?? '' }}"></div>
    <div><label>{{ $t('filtro.guia') }}</label><input class="lg-input" name="guia" value="{{ $filtros['guia'] ?? '' }}" inputmode="numeric"></div>
    <div><label>{{ $t('filtro.cliente') }}</label><input class="lg-input" name="cliente" value="{{ $filtros['cliente'] ?? '' }}"></div>
    <div><label>{{ $t('filtro.transportadora') }}</label><input class="lg-input" name="transportadora" value="{{ $filtros['transportadora'] ?? '' }}" placeholder="INTER_RAPIDISIMO"></div>
    <div><label>{{ $t('filtro.asesor') }}</label><input class="lg-input" name="asesor" value="{{ $filtros['asesor'] ?? '' }}" inputmode="numeric"></div>
    <div><label>{{ $t('filtro.desde') }}</label><input class="lg-input" type="date" name="desde" value="{{ $filtros['desde'] ?? '' }}"></div>
    <div><label>{{ $t('filtro.hasta') }}</label><input class="lg-input" type="date" name="hasta" value="{{ $filtros['hasta'] ?? '' }}"></div>
    <div>
        <label>{{ $t('filtro.estado') }}</label>
        <select class="lg-input" name="estado">
            @foreach ($estados as $e)
                <option value="{{ $e }}" @selected($estado === $e)>{{ $etiquetaEstado($e) }}</option>
            @endforeach
        </select>
    </div>
    <div>
        <label>{{ $t('filtro.corte') }}</label>
        <select class="lg-input" name="corte">
            <option value="">{{ $t('filtro.todos') }}</option>
            @foreach ($cortesLista as $co)
                <option value="{{ $co->id }}" @selected((int) ($filtros['corte'] ?? 0) === (int) $co->id)>{{ $co->consecutivo }} · {{ substr($co->desde, 0, 10) }}</option>
            @endforeach
        </select>
    </div>
    <label class="c99-check"><input type="checkbox" name="solo_diferencia" value="1" @checked(! empty($filtros['solo_diferencia']))> {{ $t('filtro.solo_diferencia') }}</label>
    <div class="c99-acciones">
        <button type="submit" class="lg-btn lge-principal">{{ $t('filtro.filtrar') }}</button>
        <a href="{{ $url(['tab' => $tab]) }}" class="lg-btn">{{ $t('filtro.limpiar') }}</a>
    </div>
</form>
</details>

@if ($admin && ! $esIncidencias)
    <form method="POST" action="{{ route('admin.logistica.conciliacion99.reclasificar') }}" class="mt-2 text-right" data-c99-form>
        @csrf
        <button type="submit" class="lge-enlace">{{ $t('acciones.reclasificar') }}</button>
    </form>
@endif

{{-- Selección para el lote: GET a la vista previa (no escribe); la confirmación es un POST aparte. --}}
<form method="GET" action="{{ $url() }}" id="c99-lote">
    <input type="hidden" name="tab" value="guias">
    <input type="hidden" name="previa" value="1">
    @foreach (array_diff_key($base, ['tab' => 1]) as $k => $v)
        <input type="hidden" name="{{ $k }}" value="{{ $v }}">
    @endforeach
</form>

@if ($guias['filas']->isEmpty())
    <p class="lg-panel mt-3 p-6 text-center text-sm text-slate-500">{{ $t('vacio') }}</p>
@else
    <div class="lg-panel mt-3 overflow-hidden">
        <div class="c99-tabla-wrap c99-tabla-desktop">
            <table class="lg-table c99-tabla">
                <thead>
                    <tr>
                        @if ($seleccionable)
                            <th><input type="checkbox" data-c99-todas aria-label="{{ $t('acciones.seleccionar_todas') }}"></th>
                        @endif
                        <th>{{ $t('col.guia') }}</th>
                        <th>{{ $t('col.pedido') }}</th>
                        <th>{{ $t('col.cliente') }}</th>
                        <th>{{ $t('col.estado_99') }}</th>
                        <th class="lg-num">{{ $t('col.valor_comercial') }}</th>
                        <th class="lg-num">{{ $t('col.acreditado') }}</th>
                        <th class="lg-num">{{ $t('col.propuesta') }}</th>
                        <th class="lg-num">{{ $t('col.diferencia') }}</th>
                        <th>{{ $t('col.situacion') }}</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($guias['filas'] as $g)
                        @php $cl = $g->propuesta_estado === 'aprobada' ? 'aprobada' : ($g->clasificacion ?? 'sin_clasificar'); @endphp
                        <tr data-fila-cartera="{{ $g->id }}" data-clasificacion="{{ $cl }}">
                            @if ($seleccionable)
                                <td>@if ($g->propuesta_estado === 'pendiente')<input type="checkbox" form="c99-lote" name="ids[]" value="{{ $g->id }}" data-c99-sel>@endif</td>
                            @endif
                            <td class="font-mono"><a class="lge-enlace" href="{{ $url($base + ['revisar' => $g->id, 'page' => $guias['pagina']]) }}">{{ $g->numero_guia }}</a></td>
                            <td>{{ $g->increment_id ?? '—' }}</td>
                            <td>{{ trim((string) $g->cliente) ?: '—' }}</td>
                            <td class="lg-sub">{{ $g->estado_pago }}</td>
                            <td class="lg-num">{{ Moneda::formatear($g->valor_comercial) }}</td>
                            <td class="lg-num">{{ $g->acreditado === null ? '—' : Moneda::formatear($g->acreditado) }}</td>
                            <td class="lg-num">{{ $g->propuesta_importe === null ? '—' : Moneda::formatear($g->propuesta_importe) }}</td>
                            <td class="lg-num">@if ($g->diferencia !== null && (float) $g->diferencia !== 0.0)<span class="lg-pill lg-pill--rojo">{{ Moneda::formatear($g->diferencia, true) }}</span>@else — @endif</td>
                            <td class="c99-sit">
                                <div class="lg-estados">
                                    <span class="lg-pill lg-pill--punto lg-pill--{{ $tonosClase[$cl] ?? 'gris' }}">{{ $t('clasificaciones.'.$cl) }}</span>
                                    @if ($g->propuesta_estado === 'pendiente')<span class="lg-pill lg-pill--amarillo">{{ $t('propuesta.pendiente') }}</span>@endif
                                    @if ($g->propuesta_estado === 'descartada')<span class="lg-pill lg-pill--gris">{{ $t('propuesta.descartada') }}</span>@endif
                                    @if ($g->order_id && isset($situacionesFila[(int) $g->order_id]))<span class="lg-sub">{{ $situacionesFila[(int) $g->order_id]['etiqueta'] }}</span>@endif
                                </div>
                            </td>
                            <td class="text-right"><a href="{{ $url($base + ['revisar' => $g->id, 'page' => $guias['pagina']]) }}" class="lg-btn" data-revisar="{{ $g->id }}"><span class="icon-view"></span>{{ $t('acciones.revisar') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="c99-cards p-2">
            @foreach ($guias['filas'] as $g)
                @php $cl = $g->propuesta_estado === 'aprobada' ? 'aprobada' : ($g->clasificacion ?? 'sin_clasificar'); @endphp
                <div class="lg-panel c99-card" data-card-cartera="{{ $g->id }}">
                    <div class="c99-card-fila">
                        <span class="font-mono font-bold">{{ $g->numero_guia }}</span>
                        @if ($seleccionable && $g->propuesta_estado === 'pendiente')<input type="checkbox" form="c99-lote" name="ids[]" value="{{ $g->id }}" data-c99-sel aria-label="{{ $g->numero_guia }}">@endif
                    </div>
                    <span class="lg-pill lg-pill--punto lg-pill--{{ $tonosClase[$cl] ?? 'gris' }}" style="align-self: flex-start">{{ $t('clasificaciones.'.$cl) }}</span>
                    <div class="c99-card-fila"><span class="lg-sub">{{ $t('col.pedido') }}</span><span>{{ $g->increment_id ?? '—' }}</span></div>
                    <div class="c99-card-fila"><span class="lg-sub">{{ $t('col.acreditado') }}</span><span>{{ $g->acreditado === null ? '—' : Moneda::formatear($g->acreditado) }}</span></div>
                    <div class="c99-card-fila"><span class="lg-sub">{{ $t('col.propuesta') }}</span><strong>{{ $g->propuesta_importe === null ? '—' : Moneda::formatear($g->propuesta_importe) }}</strong></div>
                    @if ($g->diferencia !== null && (float) $g->diferencia !== 0.0)
                        <div class="c99-card-fila"><span class="lg-sub">{{ $t('col.diferencia') }}</span><span class="lg-pill lg-pill--rojo">{{ Moneda::formatear($g->diferencia, true) }}</span></div>
                    @endif
                    <a href="{{ $url($base + ['revisar' => $g->id, 'page' => $guias['pagina']]) }}" class="lg-btn lge-principal mt-1">{{ $t('acciones.revisar') }}</a>
                </div>
            @endforeach
        </div>

        <div class="c99-pie">
            <span>{{ $t('pagina', ['p' => $guias['pagina'], 't' => $guias['paginas'], 'n' => $guias['total']]) }}</span>
            <span class="c99-acciones">
                @if ($guias['pagina'] > 1)<a class="lg-btn" href="{{ $url($base + ['page' => $guias['pagina'] - 1]) }}">{{ $t('acciones.anterior') }}</a>@endif
                @if ($guias['pagina'] < $guias['paginas'])<a class="lg-btn" href="{{ $url($base + ['page' => $guias['pagina'] + 1]) }}">{{ $t('acciones.siguiente') }}</a>@endif
            </span>
        </div>

        @if ($seleccionable && $guias['filas']->contains('propuesta_estado', 'pendiente'))
            <div class="c99-barra-lote">
                <span class="lg-sub">{{ $t('lote.ayuda') }}</span>
                <button type="submit" form="c99-lote" class="lg-btn lge-principal" data-abrir-lote>{{ $t('acciones.aprobar_lote') }}</button>
            </div>
        @endif
    </div>
@endif
