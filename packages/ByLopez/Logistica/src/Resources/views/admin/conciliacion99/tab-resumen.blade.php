@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Resumen financiero: saldos D4 (extracto reconstruido vs disponible informado, sin compararlos como iguales) y tolerancia (D2). --}}
<div class="c99-grid2">
    <div class="lg-panel p-4" data-bloque="saldos">
        <h2 class="text-base font-bold text-gray-900 dark:text-white">{{ $t('saldos.titulo') }}</h2>
        <dl class="c99-dl mt-2">
            <dt>{{ $t('saldos.extracto') }}</dt>
            <dd data-saldo-extracto="{{ \ByLopez\Logistica\Services\Conciliacion99\Formato99::decimal($saldoExtracto) }}">{{ Moneda::formatear(\ByLopez\Logistica\Services\Conciliacion99\Formato99::decimal($saldoExtracto)) }}</dd>
            <dt></dt><dd class="lg-sub" style="font-weight: 400">{{ $t('saldos.extracto_ayuda') }}</dd>
            <dt>{{ $t('saldos.disponible') }}</dt>
            <dd>{{ $ultimoCorte ? Moneda::formatear($ultimoCorte->disponible_reportado).' · '.$ultimoCorte->consecutivo : $t('saldos.sin_dato') }}</dd>
            <dt></dt><dd class="lg-sub" style="font-weight: 400">{{ $t('saldos.disponible_ayuda') }}</dd>
            @if ($ultimoCorte && $ultimoCorte->diferencia !== null)
                <dt>{{ $t('col.diferencia') }}</dt>
                <dd><span class="lg-pill lg-pill--{{ (float) $ultimoCorte->diferencia === 0.0 ? 'verde' : 'rojo' }}">{{ Moneda::formatear($ultimoCorte->diferencia, true) }}</span></dd>
            @endif
        </dl>
    </div>

    <div class="lg-panel p-4" data-bloque="tolerancia">
        <h2 class="text-base font-bold text-gray-900 dark:text-white">{{ $t('tolerancia.titulo') }}</h2>
        <p class="lg-sub mt-1">{{ $t('tolerancia.ayuda') }}</p>
        <dl class="c99-dl mt-2">
            <dt>{{ $t('tolerancia.pesos') }}</dt><dd>{{ Moneda::formatear($tolerancia->pesos ?? 0) }}</dd>
            <dt>{{ $t('tolerancia.porcentaje') }}</dt><dd>{{ rtrim(rtrim((string) ($tolerancia->porcentaje ?? 0), '0'), '.') ?: '0' }} %</dd>
            <dt>{{ $t('tolerancia.lote') }}</dt><dd>{{ ($tolerancia->lote_permitido ?? false) ? '✔' : '—' }}</dd>
        </dl>
        @if ($admin)
            <details class="mt-3">
                <summary class="lge-enlace">{{ $t('acciones.guardar_tolerancia') }}</summary>
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.tolerancia') }}" class="c99-form" data-c99-form>
                    @csrf
                    <div class="c99-grid2">
                        <div class="c99-campo"><label>{{ $t('tolerancia.pesos') }}</label><input class="lg-input" name="pesos" inputmode="decimal" value="{{ old('pesos', $tolerancia->pesos ?? 0) }}" required></div>
                        <div class="c99-campo"><label>{{ $t('tolerancia.porcentaje') }}</label><input class="lg-input" name="porcentaje" inputmode="decimal" value="{{ old('porcentaje', $tolerancia->porcentaje ?? 0) }}" required></div>
                    </div>
                    <label class="c99-check"><input type="checkbox" name="lote_permitido" value="1" @checked($tolerancia->lote_permitido ?? true)> {{ $t('tolerancia.lote') }}</label>
                    <div class="c99-campo"><label>{{ $t('tolerancia.motivo') }}</label><textarea class="lg-input" name="motivo" required maxlength="500">{{ old('motivo') }}</textarea></div>
                    <div><button type="submit" class="lg-btn lge-principal">{{ $t('acciones.guardar_tolerancia') }}</button></div>
                </form>
            </details>
        @endif
    </div>
</div>
