{{-- Doc. 38: Administración › Cuentas de recaudo. Tablero de solo lectura + cajones (Vue) para crear/editar y asignar. --}}
@php
    $t = fn (string $k, array $r = []) => trans('ventasasesor::cuentas.'.$k, $r);
    $dinero = fn ($v) => \ByLopez\Logistica\Support\Moneda::formatear((float) $v);
    $fecha = fn ($v) => $v ? \Carbon\Carbon::parse($v)->format('d/m/Y') : '—';
    $label = 'mb-1 block text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400';
    $input = 'w-full rounded-lg border border-slate-200 px-3 py-2 text-sm text-gray-700 dark:border-gray-800 dark:bg-gray-900 dark:text-gray-300';
    $pillDueno = fn ($tipo) => $tipo === 'bylopez' ? 'va-pill--indigo' : 'va-pill--gris';
@endphp

@once
    @push('styles')
        @include('ventasasesor::admin.cartera.estilos')
        @include('ventasasesor::admin.cuentas-recaudo.estilos')
    @endpush
@endonce

<x-admin::layouts>
    <x-slot:title>{{ $t('titulo') }}</x-slot>

    <div class="va-orders-page bylopez-scope cr-page">
        {{-- Encabezado --}}
        <div class="cr-encab">
            <div class="min-w-0">
                <h1 class="text-xl font-bold text-gray-800 dark:text-white">{{ $t('titulo') }}</h1>
                <p class="va-sub">{{ $t('subtitulo') }}</p>
            </div>

            @if ($puedeGestionar)
                <button type="button" class="primary-button cr-encab__boton" data-cr-nueva>{{ $t('nueva') }}</button>
            @endif
        </div>

        @if (session('success'))
            <p class="va-pill va-pill--verde mt-3">{{ session('success') }}</p>
        @endif

        {{-- Aviso: pagos sin identificar --}}
        @if ($kpis['sin_identificar'] > 0)
            <div class="cr-alerta mt-4" data-seccion="sin-identificar">
                <div class="min-w-0">
                    <p class="font-semibold">{{ $t('alerta.titulo', ['n' => $kpis['sin_identificar'], 'monto' => $dinero($kpis['sin_identificar_monto'])]) }}</p>
                    <p class="text-sm">{{ $t('alerta.texto') }}</p>
                </div>
                <button type="button" class="secondary-button cr-alerta__boton" data-cr-sin-identificar>{{ $t('alerta.boton') }}</button>
            </div>
        @endif

        @if ($kpis['pendientes'] > 0)
            <p class="va-sub mt-2">{{ $t('pendientes', ['n' => $kpis['pendientes']]) }}</p>
        @endif

        {{-- Filtros --}}
        <form method="GET" action="{{ route('admin.ventas_asesor.cuentas_recaudo.index') }}" class="va-panel cr-filtros mt-4" data-cr-filtros>
            <div>
                <label class="{{ $label }}" for="cr-periodo">{{ $t('filtros.periodo') }}</label>
                <select id="cr-periodo" name="periodo" class="{{ $input }}" data-cr-periodo>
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
            <div>
                <label class="{{ $label }}" for="cr-dueno">{{ $t('filtros.dueno') }}</label>
                <select id="cr-dueno" name="dueno" class="{{ $input }}">
                    @foreach (['todas', 'bylopez', 'terceros'] as $d)
                        <option value="{{ $d }}" @selected($filtros['dueno'] === $d)>{{ $t('duenos-filtro.'.$d) }}</option>
                    @endforeach
                </select>
            </div>
            <label class="cr-check">
                <input type="checkbox" name="inactivas" value="1" @checked($filtros['inactivas'])>
                <span>{{ $t('filtros.inactivas') }}</span>
            </label>
            <button type="submit" class="secondary-button">{{ $t('filtros.filtrar') }}</button>
        </form>

        {{-- KPIs --}}
        <div class="cr-kpis mt-4" data-seccion="kpis">
            <div class="va-panel va-kpi-box">
                <p class="va-kpi-label">{{ $t('kpis.confirmado') }}</p>
                <p class="va-kpi-value">{{ $dinero($kpis['confirmado']) }}</p>
                <p class="va-sub">{{ $t('kpis.pagos', ['n' => $kpis['n_confirmado']]) }}</p>
            </div>
            <div class="va-panel va-kpi-box">
                <p class="va-kpi-label">{{ $t('kpis.revision') }}</p>
                <p class="va-kpi-value">{{ $dinero($kpis['revision']) }}</p>
                <p class="va-sub">{{ $t('kpis.pagos', ['n' => $kpis['n_revision']]) }}</p>
            </div>
            <div class="va-panel va-kpi-box {{ $kpis['sin_identificar'] > 0 ? 'va-kpi-box--saldo' : '' }}">
                <p class="va-kpi-label">{{ $t('kpis.sin-identificar') }}</p>
                <p class="va-kpi-value">{{ $kpis['sin_identificar'] }}</p>
                <p class="va-sub">{{ $dinero($kpis['sin_identificar_monto']) }} · {{ $t('kpis.todas-fechas') }}</p>
            </div>
            <div class="va-panel va-kpi-box">
                <p class="va-kpi-label">{{ $t('kpis.cuentas') }}</p>
                <p class="va-kpi-value">{{ $kpis['activas'] }}</p>
                <p class="va-sub">{{ $t('kpis.mostradas', ['n' => $kpis['mostradas']]) }}</p>
            </div>
        </div>

        {{-- Cuentas --}}
        @if ($cuentas === [])
            <div class="va-panel mt-4 p-6 text-center" data-seccion="vacio">
                <p class="font-semibold text-gray-800 dark:text-white">{{ $t('vacio.titulo') }}</p>
                <p class="va-sub mt-1">{{ $t('vacio.texto') }}</p>
            </div>
        @else
            <div class="va-panel va-desktop-table mt-4 overflow-x-auto" data-seccion="cuentas">
                <table class="cr-tabla">
                    <thead>
                        <tr>
                            <th>{{ $t('tabla.cuenta') }}</th>
                            <th>{{ $t('tabla.dueno') }}</th>
                            <th>{{ $t('tabla.clientes') }}</th>
                            <th class="text-right">{{ $t('tabla.confirmado') }}</th>
                            <th class="text-right">{{ $t('tabla.revision') }}</th>
                            <th>{{ $t('tabla.ultimo') }}</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($cuentas as $c)
                            <tr @class(['cr-inactiva' => ! $c['activa']]) data-cuenta="{{ $c['id'] }}">
                                <td>
                                    <a href="{{ route('admin.ventas_asesor.cuentas_recaudo.show', ['cuenta' => $c['id']] + request()->only(['periodo', 'desde', 'hasta'])) }}" class="font-semibold text-blue-600 hover:underline">{{ $c['alias'] }}</a>
                                    <p class="va-sub">{{ $c['medio'] }} · {{ $c['numero'] }}@if (! $c['activa']) · <span class="va-pill va-pill--sm va-pill--gris">{{ $t('inactiva') }}</span>@endif</p>
                                </td>
                                <td><span class="va-pill va-pill--sm {{ $pillDueno($c['dueno_tipo']) }}">{{ $c['dueno'] }}</span></td>
                                <td>{!! $c['mostrar'] ? '<span class="va-pill va-pill--sm va-pill--verde">'.e($t('si-mostrar')).'</span>' : '<span class="va-sub">—</span>' !!}</td>
                                <td class="text-right"><span class="va-money va-money--strong">{{ $dinero($c['confirmado']) }}</span><p class="va-sub">{{ $t('kpis.pagos', ['n' => $c['n_confirmado']]) }}</p></td>
                                <td class="text-right"><span class="va-money">{{ $dinero($c['revision']) }}</span><p class="va-sub">{{ $t('kpis.pagos', ['n' => $c['n_revision']]) }}</p></td>
                                <td>{{ $fecha($c['ultimo']) }}</td>
                                <td class="whitespace-nowrap text-right">
                                    @if ($puedeGestionar)
                                        <button type="button" class="transparent-button" data-cr-editar="{{ $c['id'] }}">{{ $t('editar') }}</button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="va-mobile-orders mt-4 gap-3" data-seccion="cuentas-movil">
                @foreach ($cuentas as $c)
                    <div @class(['va-panel cr-tarjeta', 'cr-inactiva' => ! $c['activa']]) data-cuenta="{{ $c['id'] }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <a href="{{ route('admin.ventas_asesor.cuentas_recaudo.show', ['cuenta' => $c['id']] + request()->only(['periodo', 'desde', 'hasta'])) }}" class="font-semibold text-blue-600">{{ $c['alias'] }}</a>
                                <p class="va-sub truncate">{{ $c['medio'] }} · {{ $c['numero'] }}</p>
                            </div>
                            <span class="va-pill va-pill--sm {{ $pillDueno($c['dueno_tipo']) }}">{{ $c['dueno'] }}</span>
                        </div>
                        <div class="cr-tarjeta__cifras">
                            <div><p class="va-sub">{{ $t('tabla.confirmado') }}</p><p class="va-money va-money--strong">{{ $dinero($c['confirmado']) }}</p></div>
                            <div><p class="va-sub">{{ $t('tabla.revision') }}</p><p class="va-money">{{ $dinero($c['revision']) }}</p></div>
                        </div>
                        <div class="cr-tarjeta__pie">
                            <div class="cr-tarjeta__marcas">
                                @if ($c['mostrar'])<span class="va-pill va-pill--sm va-pill--verde">{{ $t('si-mostrar') }}</span>@endif
                                @if (! $c['activa'])<span class="va-pill va-pill--sm va-pill--gris">{{ $t('inactiva') }}</span>@endif
                                <span class="va-sub">{{ $t('tabla.ultimo') }}: {{ $fecha($c['ultimo']) }}</span>
                            </div>
                            @if ($puedeGestionar)
                                <button type="button" class="transparent-button cr-tarjeta__boton" data-cr-editar="{{ $c['id'] }}">{{ $t('editar') }}</button>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        <p class="va-sub mt-3">{{ $t('nota-confirmado') }}</p>
    </div>

    @include('ventasasesor::admin.cuentas-recaudo.cajones')
</x-admin::layouts>
