{{--
    E2 (2026-12-07): «Entregados con pagos pendientes de validacion». Indicador + filtro de la MISMA bandeja (?entrega=...),
    con el criterio de EntregasPagoEnValidacionService (cifra y lista no divergen). Solo lectura: revisar el comprobante se hace
    con el detalle de pago de siempre. Nada se confirma por tiempo.
--}}
@php
    $ev = $indicadores['entregas_validacion'] ?? null;
    $entregaActiva = $filtros['entrega'] ?? null;
    $conservadosEv = array_filter(['q' => $filtros['q'] ?? null, 'medio' => $filtros['medio'] ?? null, 'registrador' => $filtros['registrador'] ?? null]);
    $urlEntrega = fn (string $f) => route('admin.ventas_asesor.cartera.index', $entregaActiva === $f ? $conservadosEv : $conservadosEv + ['entrega' => $f]);
    $hayCasos = $ev && ($ev['hoy'] + $ev['atrasadas'] + $ev['incidencias'] + $ev['resueltas']) > 0;
@endphp

@if ($ev && $ev['disponible'] && ($hayCasos || $entregaActiva))
    <div class="va-panel va-ev mt-4 p-4" data-entregas-validacion>
        <div class="flex flex-wrap items-baseline justify-between gap-2">
            <p class="text-sm font-bold text-gray-900 dark:text-white">@lang('ventasasesor::app.cartera.pagos.ev-titulo')</p>
            <p class="va-sub">
                @lang('ventasasesor::app.cartera.pagos.ev-en-revision', ['monto' => $dinero($ev['monto_en_revision'])])
                @if ($ev['saldo_por_recuperar'] > 0)
                    &middot; <span class="va-ev-recuperar" data-ev-recuperar>@lang('ventasasesor::app.cartera.pagos.ev-por-recuperar', ['monto' => $dinero($ev['saldo_por_recuperar'])])</span>
                @endif
            </p>
        </div>

        <div class="va-ev-chips mt-3">
            @foreach ([
                ['hoy', $ev['hoy'], 'va-ev-chip--hoy'],
                ['atrasadas', $ev['atrasadas'], 'va-ev-chip--atrasada'],
                ['incidencias', $ev['incidencias'], 'va-ev-chip--incidencia'],
                ['resueltas', $ev['resueltas'], 'va-ev-chip--resuelta'],
            ] as [$clave, $cantidad, $tono])
                <a href="{{ $urlEntrega($clave) }}" class="va-ev-chip {{ $tono }} {{ $entregaActiva === $clave ? 'is-active' : '' }}"
                   data-ev-filtro="{{ $clave }}" @if ($entregaActiva === $clave) aria-current="true" @endif>
                    <span class="va-ev-num">{{ $cantidad }}</span>
                    <span>@lang('ventasasesor::app.cartera.pagos.ev-'.$clave)</span>
                </a>
            @endforeach
        </div>

        @if ($entregaActiva)
            <div class="mt-3 flex flex-wrap items-center justify-between gap-2" data-ev-activo="{{ $entregaActiva }}">
                <p class="text-sm text-gray-700 dark:text-gray-300">
                    @lang('ventasasesor::app.cartera.pagos.mostrando'): <b>@lang('ventasasesor::app.cartera.pagos.ev-'.$entregaActiva)</b>
                    &middot; @lang('ventasasesor::app.cartera.pagos.pagos', ['cantidad' => $pagos->total()])
                </p>
                <a href="{{ route('admin.ventas_asesor.cartera.index', $conservadosEv) }}" class="transparent-button">✕ @lang('ventasasesor::app.cartera.pagos.quitar')</a>
            </div>
        @endif
    </div>
@endif

@pushOnce('styles')
    <style>
        /* E2: colores propios (Tailwind no compila clases de ByLopez). Azul = hoy, ambar = atrasada, rojo = incidencia, verde = resuelta. */
        .va-ev-chips { display: flex; flex-wrap: wrap; gap: 8px; }
        .va-ev-chip { display: inline-flex; align-items: center; gap: 6px; padding: 6px 10px; border: 1px solid transparent; border-radius: 999px; font-size: 13px; font-weight: 600; text-decoration: none; }
        .va-ev-chip.is-active { box-shadow: 0 0 0 2px currentColor inset; }
        .va-ev-num { font-variant-numeric: tabular-nums; font-weight: 800; }
        .va-ev-chip--hoy { background: #eff6ff; color: #1d4ed8; border-color: #bfdbfe; }
        .va-ev-chip--atrasada { background: #fffbeb; color: #b45309; border-color: #fde68a; }
        .va-ev-chip--incidencia { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
        .va-ev-chip--resuelta { background: #ecfdf5; color: #047857; border-color: #a7f3d0; }
        .va-ev-recuperar { color: #b91c1c; font-weight: 700; }
        .va-ev-marca { display: inline-block; margin-top: 4px; padding: 2px 8px; border: 1px solid transparent; border-radius: 6px; font-size: 11px; font-weight: 600; line-height: 1.4; }
        .dark .va-ev-chip--hoy { background: #172554; color: #bfdbfe; border-color: #1e40af; }
        .dark .va-ev-chip--atrasada { background: #451a03; color: #fde68a; border-color: #92400e; }
        .dark .va-ev-chip--incidencia { background: #450a0a; color: #fecaca; border-color: #991b1b; }
        .dark .va-ev-chip--resuelta { background: #022c22; color: #a7f3d0; border-color: #065f46; }
        .dark .va-ev-recuperar { color: #fca5a5; }
    </style>
@endPushOnce
