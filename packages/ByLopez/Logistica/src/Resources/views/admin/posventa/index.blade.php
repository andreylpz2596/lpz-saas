@once
    @push('styles')
        @include('logistica::admin.estilos')
        @include('logistica::admin.posventa.estilos')
    @endpush
@endonce

@php
    $color = ['pendiente_aprobacion' => 'amarillo', 'pendiente_recepcion' => 'azul', 'recibida' => 'lila', 'completada' => 'verde', 'rechazada' => 'rojo', 'anulada' => 'gris'];
@endphp

<x-admin::layouts>
    <x-slot:title>
        @lang('logistica::posventa.titulo')
    </x-slot>

    <div class="lg-page pv-lista" data-vista="posventa">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-3xl font-bold leading-8 text-gray-900 dark:text-white">@lang('logistica::posventa.titulo')</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-gray-400">@lang('logistica::posventa.subtitulo')</p>
            </div>

            @if ($disponible && $permisos['registrar'])
                <button type="button" class="lg-btn lg-btn--ok" style="min-height: 44px; padding: 0 18px; font-size: 14px" data-pv-nueva>@lang('logistica::posventa.nueva')</button>
            @endif
        </div>

        @include('logistica::admin.posventa.pestanas', ['activa' => 'clientes'])

        @include('logistica::admin.flash')

        @if (! $disponible)
            <p class="pv-aviso error mt-4" data-pv="sin-migracion">@lang('logistica::posventa.sin_migracion')</p>
        @else
            <p class="pv-aviso info mt-4" data-pv="aviso">@lang('logistica::posventa.aviso')</p>
            <p class="lg-nota-fina mt-2" data-pv="plazo">@lang('logistica::posventa.plazo_nota', ['dias' => $plazo])</p>

            <div class="lg-kpis mt-4">
                @foreach (['por_aprobar', 'por_recibir', 'cambios_por_completar', 'fiscal_pendiente'] as $k)
                    <div class="lg-panel lg-kpi"><p class="lg-kpi-label">@lang('logistica::posventa.kpi.'.$k)</p><p class="lg-kpi-value" data-kpi="{{ $k }}">{{ $indicadores[$k] ?? 0 }}</p></div>
                @endforeach
            </div>

            <form method="GET" action="{{ route('admin.logistica.posventa.index') }}" class="lg-panel lg-filters--4 mt-3 p-4">
                <div>
                    <label for="pv-q" class="lg-caption">@lang('logistica::posventa.filtro.buscar')</label>
                    <input id="pv-q" type="search" name="q" value="{{ $filtros['q'] }}" maxlength="100" class="lg-input">
                </div>
                <div>
                    <label for="pv-estado" class="lg-caption">@lang('logistica::posventa.filtro.estado')</label>
                    <select id="pv-estado" name="estado" class="lg-input">
                        <option value="">@lang('logistica::posventa.filtro.todos')</option>
                        @foreach (array_keys($color) as $e)
                            <option value="{{ $e }}" @selected($filtros['estado'] === $e)>@lang('logistica::posventa.estado.'.$e)</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="pv-tipo" class="lg-caption">@lang('logistica::posventa.filtro.tipo')</label>
                    <select id="pv-tipo" name="tipo" class="lg-input">
                        <option value="">@lang('logistica::posventa.filtro.todos')</option>
                        @foreach (['devolucion', 'cambio'] as $t)
                            <option value="{{ $t }}" @selected($filtros['tipo'] === $t)>@lang('logistica::posventa.tipo.'.$t)</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex gap-2">
                    <button type="submit" class="lg-btn lg-btn--ok">@lang('logistica::posventa.filtro.filtrar')</button>
                    <a href="{{ route('admin.logistica.posventa.index') }}" class="lg-btn">@lang('logistica::posventa.filtro.limpiar')</a>
                </div>
            </form>

            @if ($posventas->isEmpty())
                <p class="lg-panel mt-4 p-6 text-center text-sm text-slate-500" data-pv="vacio">@lang('logistica::posventa.vacio')</p>
            @else
                <div class="lg-panel lg-desktop mt-4 overflow-hidden">
                    <table class="lg-table" data-pv="tabla">
                        <thead>
                            <tr>
                                <th>@lang('logistica::posventa.col.numero')</th>
                                <th>@lang('logistica::posventa.col.cliente')</th>
                                <th>@lang('logistica::posventa.col.pedido')</th>
                                <th>@lang('logistica::posventa.col.tipo')</th>
                                <th class="lg-num">@lang('logistica::posventa.col.valor')</th>
                                <th class="lg-num">@lang('logistica::posventa.col.credito')</th>
                                <th class="lg-num">@lang('logistica::posventa.col.pendiente')</th>
                                <th>@lang('logistica::posventa.col.estado')</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($posventas as $p)
                                @php($c = $p->financiero['cambio'] ?? null)
                                <tr data-posventa="{{ $p->id }}">
                                    <td>#{{ $p->id }}<p class="lg-sub">{{ \Illuminate\Support\Carbon::parse($p->fecha_solicitud)->format('d/m/Y') }}</p></td>
                                    <td>{{ $p->cliente_nombre }}<p class="lg-sub">{{ $p->actor_name_snapshot }}</p></td>
                                    <td>{{ implode(', ', $p->pedidos) }}@if ($p->order_cambio_id)<p class="lg-sub">→ @lang('logistica::posventa.det.pedido_cambio') #{{ $p->order_cambio_id }}</p>@endif</td>
                                    <td>@lang('logistica::posventa.tipo.'.$p->tipo)<p class="lg-sub">{{ $p->unidades }} u.</p></td>
                                    <td class="lg-num">$ {{ number_format($p->valor, 0, ',', '.') }}</td>
                                    <td class="lg-num">{{ $c ? '$ '.number_format($c['credito_aplicado'], 0, ',', '.') : '—' }}</td>
                                    <td class="lg-num">{{ $c ? '$ '.number_format($c['saldo_pendiente'], 0, ',', '.') : '—' }}</td>
                                    <td>
                                        <span class="lg-pill lg-pill--punto lg-pill--{{ $color[$p->estado] ?? 'gris' }}">@lang('logistica::posventa.estado.'.$p->estado)</span>
                                        @if ($p->revision_fiscal === 'pendiente_revision')<p class="mt-1"><span class="lg-pill lg-pill--amarillo">@lang('logistica::posventa.fiscal.pendiente_revision')</span></p>@endif
                                    </td>
                                    <td><button type="button" class="lg-btn" data-pv-ver="{{ $p->id }}">@lang('logistica::posventa.acc.ver')</button></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="lg-mobile mt-4">
                    @foreach ($posventas as $p)
                        @php($c = $p->financiero['cambio'] ?? null)
                        <div class="lg-panel p-4" data-posventa="{{ $p->id }}">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-bold text-gray-900">#{{ $p->id }} · {{ $p->cliente_nombre }}</p>
                                    <p class="lg-sub">@lang('logistica::posventa.tipo.'.$p->tipo) · {{ $p->unidades }} u. · {{ \Illuminate\Support\Carbon::parse($p->fecha_solicitud)->format('d/m/Y') }}</p>
                                </div>
                                <span class="lg-pill lg-pill--punto lg-pill--{{ $color[$p->estado] ?? 'gris' }}">@lang('logistica::posventa.estado.'.$p->estado)</span>
                            </div>
                            <p class="lg-sub mt-2">{{ implode(', ', $p->pedidos) }}</p>
                            <div class="mt-2 grid grid-cols-3 gap-2 text-center text-xs">
                                <div><span class="lg-caption">@lang('logistica::posventa.col.valor')</span><p class="pv-num font-bold">$ {{ number_format($p->valor, 0, ',', '.') }}</p></div>
                                <div><span class="lg-caption">@lang('logistica::posventa.col.credito')</span><p class="pv-num font-bold">{{ $c ? '$ '.number_format($c['credito_aplicado'], 0, ',', '.') : '—' }}</p></div>
                                <div><span class="lg-caption">@lang('logistica::posventa.col.pendiente')</span><p class="pv-num font-bold">{{ $c ? '$ '.number_format($c['saldo_pendiente'], 0, ',', '.') : '—' }}</p></div>
                            </div>
                            <div class="mt-3"><button type="button" class="lg-btn" style="width: 100%; min-height: 44px" data-pv-ver="{{ $p->id }}">@lang('logistica::posventa.acc.ver')</button></div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4">{{ $posventas->links() }}</div>
            @endif
        @endif
    </div>

    @if ($disponible)
        @include('logistica::admin.posventa.componente')
    @endif
</x-admin::layouts>
