{{--
    Control de clientes con saldo pendiente («morosos»). Solo lectura: las cifras salen de MorososService (derivadas de Cartera).
    Variables: $filtros, $carteraActiva, $datos (null = Cartera inactiva).
--}}
@php
    $dinero = fn (float|int|null $valor) => \ByLopez\Logistica\Support\Moneda::formatear((float) $valor);
    $urlCliente = fn (int $id) => route('admin.ventas_asesor.cartera.index', ['cliente' => $id]);
    $antiguedad = fn (int $d) => $d <= 0 ? trans('ventasasesor::morosos.hoy') : ($d === 1 ? trans('ventasasesor::morosos.dia') : trans('ventasasesor::morosos.dias', ['n' => $d]));
    // Gravedad por antiguedad: sin plazo de pago no hay «vencido»; el color solo ayuda a priorizar.
    $tono = fn (int $d) => $d > 30 ? 'rojo' : ($d > 15 ? 'amarillo' : 'gris');
    $hayFiltros = filled($filtros['q']) || (int) $filtros['dias'] > 0 || $filtros['orden'] !== 'antiguedad';
    $campo = 'w-full rounded-lg border border-slate-200 px-3 py-2.5 text-sm text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300';
    $etiqueta = 'mb-1.5 block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400';
@endphp

@once
    @push('styles')
        @include('ventasasesor::admin.cartera.estilos')
    @endpush
@endonce

<x-admin::layouts>
    <x-slot:title>
        @lang('ventasasesor::morosos.titulo')
    </x-slot>

    <div class="va-orders-page bylopez-scope" data-morosos>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-3xl font-bold leading-8 text-gray-900 dark:text-white">@lang('ventasasesor::morosos.titulo')</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-gray-400">@lang('ventasasesor::morosos.subtitulo')</p>
                @if (($datos['alcance'] ?? null) === 'propios')
                    <p class="mt-1 text-sm font-semibold text-slate-600 dark:text-gray-300" data-morosos-propios>@lang('ventasasesor::morosos.alcance_propios')</p>
                @endif
            </div>

            <a href="{{ route('admin.ventas_asesor.cartera.index') }}" class="transparent-button">← @lang('ventasasesor::app.menu.cartera')</a>
        </div>

        @if (! $carteraActiva || $datos === null)
            <div class="va-panel mt-5 p-5 text-sm text-gray-600 dark:text-gray-300" data-cartera-inactiva>
                @lang('ventasasesor::morosos.inactiva')
            </div>
        @else
            <div class="mt-5 grid grid-cols-1 gap-3 sm:grid-cols-3">
                <div class="va-panel va-kpi va-kpi-box" data-kpi="clientes">
                    <p class="va-kpi-label">@lang('ventasasesor::morosos.kpi_clientes')</p>
                    <p class="va-kpi-value">{{ $datos['clientes'] }}</p>
                </div>
                <div class="va-panel va-kpi va-kpi-box" data-kpi="saldo">
                    <p class="va-kpi-label">@lang('ventasasesor::morosos.kpi_saldo')</p>
                    <p class="va-kpi-value">{{ $dinero($datos['saldo_total']) }}</p>
                </div>
                <div class="va-panel va-kpi va-kpi-box" data-kpi="mas-30">
                    <p class="va-kpi-label">@lang('ventasasesor::morosos.kpi_mas_30')</p>
                    <p class="va-kpi-value">{{ $dinero($datos['saldo_mas_30']) }}</p>
                    <p class="va-sub">@lang('ventasasesor::morosos.kpi_mas_30_detalle', ['clientes' => $datos['clientes_mas_30'], 'monto' => $dinero($datos['saldo_mas_30'])])</p>
                </div>
            </div>

            <p class="mt-3 text-xs text-slate-500 dark:text-gray-400">@lang('ventasasesor::morosos.nota_plazo')</p>

            <form method="GET" action="{{ route('admin.ventas_asesor.cartera.morosos') }}" class="va-panel mt-4 p-4">
                <div class="va-filters-layout">
                    <div class="va-filter-search">
                        <label class="{{ $etiqueta }}" for="m-q">@lang('ventasasesor::morosos.buscar')</label>
                        <input id="m-q" type="search" name="q" value="{{ $filtros['q'] }}" maxlength="100" class="{{ $campo }}" placeholder="@lang('ventasasesor::morosos.buscar_placeholder')">
                    </div>

                    <div class="va-filter-field">
                        <label class="{{ $etiqueta }}" for="m-dias">@lang('ventasasesor::morosos.antiguedad_minima')</label>
                        <select id="m-dias" name="dias" class="custom-select {{ $campo }}">
                            <option value="0">@lang('ventasasesor::morosos.todos')</option>
                            @foreach ([8, 15, 30, 60, 90] as $d)
                                <option value="{{ $d }}" @selected((int) $filtros['dias'] === $d)>@lang('ventasasesor::morosos.mas_de', ['dias' => $d])</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="va-filter-field">
                        <label class="{{ $etiqueta }}" for="m-orden">@lang('ventasasesor::morosos.ordenar')</label>
                        <select id="m-orden" name="orden" class="custom-select {{ $campo }}">
                            <option value="antiguedad" @selected($filtros['orden'] === 'antiguedad')>@lang('ventasasesor::morosos.orden_antiguedad')</option>
                            <option value="saldo" @selected($filtros['orden'] === 'saldo')>@lang('ventasasesor::morosos.orden_saldo')</option>
                        </select>
                    </div>

                    <div class="va-filter-actions">
                        @if ($hayFiltros)
                            <a href="{{ route('admin.ventas_asesor.cartera.morosos') }}" class="transparent-button">@lang('ventasasesor::morosos.limpiar')</a>
                        @endif

                        <button type="submit" class="secondary-button">@lang('ventasasesor::morosos.filtrar')</button>
                    </div>
                </div>
            </form>

            {{-- Escritorio / portatil --}}
            <div class="va-panel va-desktop-table mt-4 overflow-hidden">
                <table class="va-orders-table text-left text-sm">
                    <thead class="bg-slate-50 dark:bg-gray-950">
                        <tr>
                            <th>@lang('ventasasesor::morosos.col_cliente')</th>
                            <th class="text-right">@lang('ventasasesor::morosos.col_saldo')</th>
                            <th>@lang('ventasasesor::morosos.col_pedidos')</th>
                            <th>@lang('ventasasesor::morosos.col_antiguedad')</th>
                            <th>@lang('ventasasesor::morosos.col_ultimo_pago')</th>
                            <th>@lang('ventasasesor::morosos.col_asesor')</th>
                            <th></th>
                        </tr>
                    </thead>

                    <tbody>
                        @forelse ($datos['filas'] as $c)
                            <tr data-moroso="{{ $c['customer_id'] }}">
                                <td>
                                    <a href="{{ $urlCliente($c['customer_id']) }}" class="block min-w-0 hover:underline">
                                        <p class="truncate font-semibold text-gray-900 dark:text-white">{{ $c['nombre'] }}</p>
                                        <p class="truncate text-xs text-slate-500 dark:text-gray-400">{{ $c['telefono'] ?: trans('ventasasesor::app.pedidos.sin-telefono') }}</p>
                                    </a>
                                </td>
                                <td class="va-money--strong text-right text-gray-900 dark:text-white" data-moroso-saldo>{{ $dinero($c['saldo']) }}</td>
                                <td class="text-sm text-gray-700 dark:text-gray-300">{{ $c['pedidos'] === 1 ? trans('ventasasesor::morosos.pedido_1') : trans('ventasasesor::morosos.pedidos_n', ['n' => $c['pedidos']]) }}
                                    <div class="mt-1 flex flex-wrap gap-1">@foreach ($c['situaciones_99'] ?? [] as $s99)<span class="va-pill va-pill--sm va-pill--{{ ['azul' => 'indigo', 'lila' => 'indigo'][$s99['tono']] ?? $s99['tono'] }}" data-situacion-99="{{ $s99['codigo'] }}" title="@lang('logistica::conciliacion99.morosos.titulo')"><span>{{ $s99['etiqueta'] }}{{ $s99['n'] > 1 ? ' ·'.$s99['n'] : '' }}</span></span>@endforeach</div>
                                </td>
                                <td>
                                    <span class="va-pill va-pill--{{ $tono($c['dias']) }}" data-moroso-dias="{{ $c['dias'] }}"><span>{{ $antiguedad($c['dias']) }}</span></span>
                                    <p class="va-sub">@lang('ventasasesor::morosos.desde', ['fecha' => \Carbon\Carbon::parse($c['desde'])->format('d/m/Y')])</p>
                                </td>
                                <td class="text-sm text-gray-700 dark:text-gray-300">{{ $c['ultimo_pago'] ? \Carbon\Carbon::parse($c['ultimo_pago'])->format('d/m/Y') : trans('ventasasesor::morosos.sin_pagos') }}</td>
                                <td class="text-sm text-gray-700 dark:text-gray-300">{{ $c['asesores'] === [] ? '—' : implode(', ', $c['asesores']) }}</td>
                                <td>
                                    <div class="va-acciones">
                                        <a href="{{ $urlCliente($c['customer_id']) }}" class="va-btn">@lang('ventasasesor::morosos.ver_cartera')</a>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-4 py-10 text-center text-gray-500 dark:text-gray-400">@lang('ventasasesor::morosos.vacio')</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            {{-- Tablet y movil: tarjetas --}}
            <div class="va-mobile-orders mt-4 gap-3">
                @forelse ($datos['filas'] as $c)
                    <a href="{{ $urlCliente($c['customer_id']) }}" class="va-panel block p-4" data-moroso-card="{{ $c['customer_id'] }}">
                        <div class="flex items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-semibold text-gray-900 dark:text-white" style="overflow-wrap:anywhere">{{ $c['nombre'] }}</p>
                                <p class="text-xs text-slate-500 dark:text-gray-400">{{ $c['telefono'] ?: trans('ventasasesor::app.pedidos.sin-telefono') }}</p>
                            </div>
                            <p class="va-money--strong whitespace-nowrap text-gray-900 dark:text-white">{{ $dinero($c['saldo']) }}</p>
                        </div>
                        <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1">
                            <span class="va-pill va-pill--{{ $tono($c['dias']) }}"><span>{{ $antiguedad($c['dias']) }}</span></span>
                            <span class="va-sub">{{ $c['pedidos'] === 1 ? trans('ventasasesor::morosos.pedido_1') : trans('ventasasesor::morosos.pedidos_n', ['n' => $c['pedidos']]) }}</span>
                            <span class="va-sub">@lang('ventasasesor::morosos.col_ultimo_pago'): {{ $c['ultimo_pago'] ? \Carbon\Carbon::parse($c['ultimo_pago'])->format('d/m/Y') : trans('ventasasesor::morosos.sin_pagos') }}</span>
                            @foreach ($c['situaciones_99'] ?? [] as $s99)<span class="va-pill va-pill--sm va-pill--{{ ['azul' => 'indigo', 'lila' => 'indigo'][$s99['tono']] ?? $s99['tono'] }}" data-situacion-99="{{ $s99['codigo'] }}" title="@lang('logistica::conciliacion99.morosos.titulo')"><span>{{ $s99['etiqueta'] }}{{ $s99['n'] > 1 ? ' ·'.$s99['n'] : '' }}</span></span>@endforeach
                        </div>
                        @if ($c['asesores'] !== [])
                            <p class="va-sub mt-1">{{ implode(', ', $c['asesores']) }}</p>
                        @endif
                    </a>
                @empty
                    <div class="va-panel p-5 text-center text-sm text-gray-500 dark:text-gray-400">@lang('ventasasesor::morosos.vacio')</div>
                @endforelse
            </div>

            @php($filas = $datos['filas'])

            <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
                <p class="text-sm text-slate-500 dark:text-gray-400">
                    @lang('ventasasesor::app.pedidos.resultados', ['desde' => $filas->firstItem() ?? 0, 'hasta' => $filas->lastItem() ?? 0, 'total' => $filas->total()])
                </p>

                @if ($filas->hasPages())
                    <div class="flex items-center gap-2">
                        @if ($filas->onFirstPage())
                            <span class="secondary-button cursor-not-allowed opacity-50">@lang('ventasasesor::app.pedidos.anterior')</span>
                        @else
                            <a href="{{ $filas->previousPageUrl() }}" class="secondary-button">@lang('ventasasesor::app.pedidos.anterior')</a>
                        @endif

                        <span class="text-sm text-slate-500 dark:text-gray-400">{{ $filas->currentPage() }} / {{ $filas->lastPage() }}</span>

                        @if ($filas->hasMorePages())
                            <a href="{{ $filas->nextPageUrl() }}" class="secondary-button">@lang('ventasasesor::app.pedidos.siguiente')</a>
                        @else
                            <span class="secondary-button cursor-not-allowed opacity-50">@lang('ventasasesor::app.pedidos.siguiente')</span>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </div>
</x-admin::layouts>
