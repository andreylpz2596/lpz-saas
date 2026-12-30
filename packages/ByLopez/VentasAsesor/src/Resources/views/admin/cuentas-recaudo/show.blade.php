{{-- Doc. 38: detalle de una cuenta de recaudo: totales del período y cada pago con cómo se asignó. Solo lectura. --}}
@php
    $t = fn (string $k, array $r = []) => trans('ventasasesor::cuentas.'.$k, $r);
    $dinero = fn ($v) => \ByLopez\Logistica\Support\Moneda::formatear((float) $v);
    $fecha = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '—';
    $label = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400';
    $input = 'w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300';
    $pillEstado = ['confirmado' => 'va-pill--verde', 'sin_revisar' => 'va-pill--amarillo'];
    $medio = \ByLopez\VentasAsesor\Services\CuentasRecaudo\CuentasRecaudoService::nombreMedio($cuenta);
@endphp

@once
    @push('styles')
        @include('ventasasesor::admin.cartera.estilos')
        @include('ventasasesor::admin.cuentas-recaudo.estilos')
    @endpush
@endonce

<x-admin::layouts>
    <x-slot:title>{{ $cuenta->alias }} · {{ $t('titulo') }}</x-slot>

    <div class="va-orders-page bylopez-scope cr-page">
        <a href="{{ route('admin.ventas_asesor.cuentas_recaudo.index', request()->only(['periodo', 'desde', 'hasta'])) }}" class="va-sub hover:underline">← {{ $t('volver') }}</a>

        <div class="cr-encab mt-2">
            <div class="min-w-0">
                <h1 class="text-xl font-bold text-gray-800 dark:text-white">{{ $cuenta->alias }}</h1>
                <p class="va-sub">{{ $medio }} · {{ $cuenta->numeroEnmascarado() }}@if ($cuenta->titular) · {{ $cuenta->titular }}@endif</p>
                <p class="mt-1 flex flex-wrap gap-1">
                    <span class="va-pill va-pill--sm {{ $cuenta->esDeByLopez() ? 'va-pill--indigo' : 'va-pill--gris' }}">{{ $dueno }}</span>
                    @if ($cuenta->mostrar_a_clientes)<span class="va-pill va-pill--sm va-pill--verde">{{ $t('si-mostrar') }}</span>@endif
                    @if (! $cuenta->activa)<span class="va-pill va-pill--sm va-pill--gris">{{ $t('inactiva') }}</span>@endif
                </p>
            </div>
        </div>

        <form method="GET" action="{{ route('admin.ventas_asesor.cuentas_recaudo.show', ['cuenta' => $cuenta->id]) }}" class="va-panel cr-filtros mt-4">
            <div>
                <label class="{{ $label }}" for="cr-periodo">{{ $t('filtros.periodo') }}</label>
                <select id="cr-periodo" name="periodo" class="{{ $input }}" onchange="this.form.querySelector('[data-cr-rango]').hidden = this.value !== 'rango'">
                    @foreach (['mes', 'mes_pasado', 'todo', 'rango'] as $p)
                        <option value="{{ $p }}" @selected($filtros['periodo'] === $p)>{{ $t('periodos.'.$p) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="cr-rango" @if ($filtros['periodo'] !== 'rango') hidden @endif data-cr-rango>
                <div>
                    <label class="{{ $label }}" for="cr-desde">{{ $t('filtros.desde') }}</label>
                    <input id="cr-desde" type="date" name="desde" value="{{ $filtros['periodo'] === 'rango' ? $filtros['desde'] : '' }}" class="{{ $input }}">
                </div>
                <div>
                    <label class="{{ $label }}" for="cr-hasta">{{ $t('filtros.hasta') }}</label>
                    <input id="cr-hasta" type="date" name="hasta" value="{{ $filtros['periodo'] === 'rango' ? $filtros['hasta'] : '' }}" class="{{ $input }}">
                </div>
            </div>
            <button type="submit" class="secondary-button">{{ $t('filtros.filtrar') }}</button>
        </form>

        <div class="mt-4 grid grid-cols-2 gap-3" data-seccion="totales">
            <div class="va-panel va-kpi-box">
                <p class="va-kpi-label">{{ $t('kpis.confirmado') }}</p>
                <p class="va-kpi-value">{{ $dinero($totales['confirmado']) }}</p>
                <p class="va-sub">{{ $t('kpis.pagos', ['n' => $totales['n_confirmado']]) }}</p>
            </div>
            <div class="va-panel va-kpi-box">
                <p class="va-kpi-label">{{ $t('kpis.revision') }}</p>
                <p class="va-kpi-value">{{ $dinero($totales['revision']) }}</p>
                <p class="va-sub">{{ $t('kpis.pagos', ['n' => $totales['n_revision']]) }}</p>
            </div>
        </div>

        @if ($pagos->isEmpty())
            <div class="va-panel mt-4 p-6 text-center va-sub" data-seccion="sin-pagos">{{ $t('detalle.vacio') }}</div>
        @else
            <div class="va-panel va-desktop-table mt-4 overflow-x-auto" data-seccion="pagos">
                <table class="cr-tabla">
                    <thead>
                        <tr>
                            <th>{{ $t('detalle.fecha') }}</th>
                            <th>{{ $t('detalle.pago') }}</th>
                            <th>{{ $t('detalle.cliente') }}</th>
                            <th>{{ $t('detalle.pedidos') }}</th>
                            <th>{{ $t('detalle.estado') }}</th>
                            <th>{{ $t('detalle.como') }}</th>
                            <th class="text-right">{{ $t('detalle.monto') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($pagos as $p)
                            <tr data-pago="{{ $p->id }}">
                                <td>{{ $fecha($p->fecha_pago) }}@if ($p->hora_pago)<p class="va-sub">{{ substr($p->hora_pago, 0, 5) }}</p>@endif</td>
                                <td><a href="{{ route('admin.ventas_asesor.cartera.index', ['pago' => $p->id]) }}" class="text-blue-600 hover:underline">#{{ $p->id }}</a>@if ($p->referencia)<p class="va-sub">{{ $p->referencia }}</p>@endif</td>
                                <td>{{ $p->cliente ?: '—' }}</td>
                                <td>
                                    @forelse ($p->pedidos as $o)
                                        <a href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $o['id']]) }}" class="va-order-id text-blue-600 hover:underline">#{{ $o['numero'] }}</a>
                                    @empty
                                        <span class="va-sub">—</span>
                                    @endforelse
                                </td>
                                <td><span class="va-pill va-pill--sm {{ $pillEstado[$p->estado] ?? 'va-pill--gris' }}">{{ $t('estados.'.$p->estado) }}</span></td>
                                <td><span class="va-sub">{{ $t('como.'.($p->cuenta_asignacion ?? 'manual')) }}</span></td>
                                <td class="text-right"><span class="va-money va-money--strong">{{ $dinero($p->monto) }}</span></td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="va-mobile-orders mt-4 gap-3" data-seccion="pagos-movil">
                @foreach ($pagos as $p)
                    <div class="va-panel cr-tarjeta" data-pago="{{ $p->id }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('admin.ventas_asesor.cartera.index', ['pago' => $p->id]) }}" class="font-semibold text-blue-600">{{ $t('detalle.pago') }} #{{ $p->id }}</a>
                                <p class="va-sub truncate">{{ $fecha($p->fecha_pago) }} · {{ $p->cliente ?: '—' }}</p>
                            </div>
                            <span class="va-money va-money--strong">{{ $dinero($p->monto) }}</span>
                        </div>
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="va-pill va-pill--sm {{ $pillEstado[$p->estado] ?? 'va-pill--gris' }}">{{ $t('estados.'.$p->estado) }}</span>
                            <span class="va-sub">{{ $t('como.'.($p->cuenta_asignacion ?? 'manual')) }}</span>
                            @foreach ($p->pedidos as $o)
                                <a href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $o['id']]) }}" class="va-order-id text-blue-600">#{{ $o['numero'] }}</a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>

            <div class="mt-4">{{ $pagos->links() }}</div>
        @endif
    </div>
</x-admin::layouts>
