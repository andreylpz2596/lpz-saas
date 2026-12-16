@once
    @push('styles')
        @include('logistica::admin.estilos')
        @include('logistica::admin.conciliacion99.estilos')
    @endpush
@endonce

@php
    use ByLopez\Logistica\Support\Moneda;

    $t = fn ($k, $p = []) => trans('logistica::conciliacion99.'.$k, $p);
    $url = fn (array $p = []) => route('admin.logistica.conciliacion99.index', $p);
    $base = array_filter(['tab' => $tab] + $filtros, fn ($v) => $v !== null && $v !== '');
    $tonosClase = [
        'conciliable' => 'verde', 'aprobada' => 'verde', 'ya_cobrado' => 'gris', 'conciliable_con_diferencia' => 'rojo', 'cobro_insuficiente' => 'rojo',
        'acreditacion_ambigua' => 'rojo', 'guia_ambigua' => 'rojo', 'origen_distinto' => 'rojo', 'sin_entrega' => 'amarillo', 'sin_acreditacion' => 'amarillo',
        'sin_pedido' => 'gris', 'fuera_de_cartera' => 'gris', 'devolucion_reportada' => 'lila', 'no_pagado' => 'gris', 'sin_clasificar' => 'gris',
    ];
    $kpiDestino = [
        'entregado_sin_acreditar' => ['tab' => 'diferencias', 'estado' => 'sin_acreditacion'], 'acreditado_99' => ['tab' => 'guias', 'estado' => 'acreditado'],
        'por_conciliar' => ['tab' => 'guias', 'estado' => 'pendiente'], 'en_custodia' => ['tab' => 'retiros'], 'disponible' => ['tab' => 'cortes'],
        'retiros_en_proceso' => ['tab' => 'retiros'], 'recibido_banco' => ['tab' => 'retiros'], 'diferencias' => ['tab' => 'diferencias', 'estado' => 'diferencias'],
        'sin_pedido' => ['tab' => 'diferencias', 'estado' => 'sin_pedido'], 'devoluciones' => ['tab' => 'diferencias', 'estado' => 'devolucion_reportada'],
    ];
@endphp

<x-admin::layouts>
    <x-slot:title>
        {{ $t('titulo') }}
    </x-slot>

    <div class="lg-page c99" data-vista="conciliacion99" data-tab="{{ $tab }}">
        <div class="c99-cab">
            <div>
                <a href="{{ route('admin.logistica.cuentas.index') }}" class="c99-volver">‹ {{ $t('volver') }}</a>
                <h1 class="text-2xl font-bold leading-8 text-gray-900 dark:text-white">{{ $t('titulo') }}</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-gray-400">{{ $t('subtitulo') }}</p>
            </div>
            @if ($admin && Route::has('admin.cargues.index'))
                <a href="{{ route('admin.cargues.index') }}" class="lg-btn"><span class="icon-import"></span>{{ $t('cargar') }}</a>
            @endif
        </div>

        @include('logistica::admin.flash')

        @if ($cuenta === null || ! $cuenta->liquida_cuenta_corriente)
            <div class="lge-banner lge-banner--rojo mt-3" data-aviso="cuenta-inactiva"><span class="icon-information"></span><p class="lge-banner-tit">{{ $t('cuenta_inactiva') }}</p></div>
        @endif

        @unless ($admin)
            <p class="lg-nota-fina mt-3" data-aviso="solo-lectura">{{ $t('solo_lectura') }}</p>
        @endunless

        <nav class="lgc-tabs c99-tabs mt-4" aria-label="{{ $t('titulo') }}">
            @foreach (\ByLopez\Logistica\Http\Controllers\Admin\Conciliacion99Controller::TABS as $tb)
                <a href="{{ $url(['tab' => $tb]) }}" class="lgc-tab {{ $tab === $tb ? 'lgc-tab--activa' : '' }}" data-tab-link="{{ $tb }}" @if ($tab === $tb) aria-current="page" @endif>{{ $t('tabs.'.$tb) }}</a>
            @endforeach
        </nav>

        @isset($indicadores)
            @if ($tab === 'resumen')
                <p class="lg-nota-fina mt-3">{{ $t('etapas') }}</p>
                <div class="c99-kpis mt-2">
                    @foreach ($indicadores as $clave => $k)
                        <a href="{{ $url($kpiDestino[$clave] ?? ['tab' => 'resumen']) }}" class="lg-panel c99-kpi {{ in_array($clave, ['diferencias', 'entregado_sin_acreditar'], true) && $k['n'] > 0 ? 'c99-kpi--alerta' : '' }}" data-kpi="{{ $clave }}" title="{{ $k['ayuda'] }}">
                            <span class="lg-kpi-label">{{ $t('kpi.'.$clave) }}</span>
                            <span class="c99-kpi-valor">{{ $k['valor'] === null ? ($clave === 'disponible' ? $t('saldos.sin_dato') : $k['n']) : Moneda::formatear($k['valor']) }}</span>
                            @if ($k['valor'] !== null && $clave !== 'disponible')
                                <span class="lg-sub">{{ $k['n'] }} {{ $t('kpi.guias') }}</span>
                            @endif
                            <span class="c99-kpi-ayuda">{{ $k['ayuda'] }}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        @endisset

        <div class="mt-4">
            @include('logistica::admin.conciliacion99.tab-'.($tab === 'diferencias' ? 'guias' : $tab))
        </div>
    </div>

    @if (! empty($revision) || isset($previa) || ! empty($retiro) || ! empty($corte))
        <div class="c99-velo" data-panel-abierto>
            <a href="{{ $url(array_diff_key($base, array_flip(['revisar', 'retiro', 'corte', 'previa', 'ids']))) }}" class="c99-velo-fondo" aria-label="{{ $t('acciones.cerrar') }}"></a>
            <aside class="c99-panel" role="dialog" aria-modal="true">
                <div class="c99-panel-cab">
                    <a href="{{ $url(array_diff_key($base, array_flip(['revisar', 'retiro', 'corte', 'previa', 'ids']))) }}" class="lg-btn" data-cerrar-panel><span class="icon-cancel"></span>{{ $t('acciones.cerrar') }}</a>
                </div>
                @if (! empty($revision))
                    @include('logistica::admin.conciliacion99.panel-guia')
                @elseif (isset($previa))
                    @include('logistica::admin.conciliacion99.panel-lote')
                @elseif (! empty($retiro))
                    @include('logistica::admin.conciliacion99.panel-retiro')
                @elseif (! empty($corte))
                    @include('logistica::admin.conciliacion99.panel-corte')
                @endif
            </aside>
        </div>
    @endif

    @push('scripts')
        <script>
            // Seleccionar todas las propuestas visibles y evitar doble envío de formularios (el servidor igualmente es idempotente).
            // Móvil: los filtros arrancan plegados para que el listado se vea primero.
            if (window.innerWidth < 768) { document.querySelectorAll('[data-c99-filtros]').forEach((d) => d.removeAttribute('open')); }
            document.addEventListener('change', (e) => {
                if (e.target.matches('[data-c99-todas]')) {
                    document.querySelectorAll('[data-c99-sel]').forEach((c) => { c.checked = e.target.checked; });
                }
                if (e.target.matches('[data-c99-mov]')) {
                    const total = [...document.querySelectorAll('[data-c99-mov]:checked')].reduce((s, c) => s + Number(c.dataset.importe || 0), 0);
                    const campo = document.querySelector('[data-c99-importe]');
                    const tope = Number(campo?.dataset.tope || 0);
                    if (campo) { campo.value = Math.min(total, tope).toFixed(2); }
                }
            });
            document.addEventListener('submit', (e) => {
                const f = e.target;
                if (f.matches('[data-c99-form]')) {
                    if (f.dataset.enviado) { e.preventDefault(); return; }
                    if (f.dataset.confirmar && ! window.confirm(f.dataset.confirmar)) { e.preventDefault(); return; }
                    f.dataset.enviado = '1';
                    f.querySelectorAll('button[type=submit]').forEach((b) => { b.disabled = true; });
                }
            });
        </script>
    @endpush
</x-admin::layouts>
