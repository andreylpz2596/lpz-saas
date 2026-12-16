@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Cortes: sumas del extracto por período, saldo inicial con fuente, disponible informado y diferencia. Cerrado = inmutable. --}}
@php
    $tonoCorte = ['borrador' => 'gris', 'en_conciliacion' => 'amarillo', 'con_diferencias' => 'rojo', 'conciliado' => 'verde', 'cerrado' => 'azul'];
    $cerrables = collect($cortesTabla)->where('estado', 'cerrado')->reject(fn ($c) => in_array((int) $c->id, $reemplazados, true));
@endphp

@if ($admin)
    <details class="lg-panel p-4" @if ($errors->any() || session('error')) open @endif data-nuevo-corte>
        <summary class="lg-btn lge-principal" style="display: inline-flex">{{ $t('acciones.nuevo_corte') }}</summary>
        <form method="POST" action="{{ route('admin.logistica.conciliacion99.cortes.crear') }}" class="c99-form" data-c99-form>
            @csrf
            <div class="c99-grid2">
                <div class="c99-campo"><label>{{ $t('corte.sucursal') }}</label><input class="lg-input" name="sucursal" value="{{ old('sucursal', $sucursal) }}" required></div>
                <div class="c99-campo">
                    <label>{{ $t('corte.reemplaza') }}</label>
                    <select class="lg-input" name="reemplaza_a_id">
                        <option value="">{{ $t('corte.ninguno') }}</option>
                        @foreach ($cerrables as $c)
                            <option value="{{ $c->id }}">{{ $c->consecutivo }} · {{ substr($c->desde, 0, 10) }} → {{ substr($c->hasta, 0, 10) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="c99-campo"><label>{{ $t('corte.desde') }}</label><input class="lg-input" type="date" name="desde" value="{{ old('desde') }}" required></div>
                <div class="c99-campo"><label>{{ $t('corte.hasta') }}</label><input class="lg-input" type="date" name="hasta" value="{{ old('hasta') }}" required></div>
                <div class="c99-campo"><label>{{ $t('corte.saldo_inicial') }}</label><input class="lg-input" name="saldo_inicial" inputmode="decimal" value="{{ old('saldo_inicial') }}"><p class="lg-sub">{{ $t('corte.saldo_inicial_ayuda') }}</p></div>
                <div class="c99-campo"><label>{{ $t('corte.disponible') }}</label><input class="lg-input" name="disponible_reportado" inputmode="decimal" value="{{ old('disponible_reportado') }}"></div>
            </div>
            <div class="c99-campo"><label>{{ $t('corte.notas') }}</label><textarea class="lg-input" name="notas" maxlength="2000">{{ old('notas') }}</textarea></div>
            <div><button type="submit" class="lg-btn lge-principal">{{ $t('acciones.nuevo_corte') }}</button></div>
        </form>
    </details>
@endif

@if ($cortesTabla === [])
    <p class="lg-panel mt-3 p-6 text-center text-sm text-slate-500">{{ $t('corte.sin_cortes') }}</p>
@else
    <div class="lg-panel mt-3 overflow-hidden">
        <div class="c99-tabla-wrap">
            <table class="lg-table c99-tabla">
                <thead><tr>
                    <th>{{ $t('col.consecutivo') }}</th><th>{{ $t('col.periodo') }}</th><th class="lg-num">{{ $t('col.saldo_inicial') }}</th><th class="lg-num">{{ $t('col.acreditaciones') }}</th>
                    <th class="lg-num">{{ $t('col.retiros') }}</th><th class="lg-num">{{ $t('col.saldo_final') }}</th><th class="lg-num">{{ $t('col.reportado') }}</th><th class="lg-num">{{ $t('col.diferencia') }}</th><th>{{ $t('col.estado') }}</th><th></th>
                </tr></thead>
                <tbody>
                    @foreach ($cortesTabla as $c)
                        <tr data-corte="{{ $c->id }}">
                            <td class="font-bold">{{ $c->consecutivo }}@if (in_array((int) $c->id, $reemplazados, true))<p class="lg-sub">{{ $t('corte.reemplazado') }}</p>@endif</td>
                            <td class="lg-sub">{{ substr($c->desde, 0, 10) }} → {{ substr($c->hasta, 0, 10) }}</td>
                            <td class="lg-num">{{ $c->saldo_inicial === null ? $t('saldo_fuente.desconocido') : Moneda::formatear($c->saldo_inicial) }}</td>
                            <td class="lg-num">{{ Moneda::formatear($c->acreditaciones) }}</td>
                            <td class="lg-num">{{ Moneda::formatear($c->retiros) }}</td>
                            <td class="lg-num">{{ $c->saldo_final_calculado === null ? '—' : Moneda::formatear($c->saldo_final_calculado) }}</td>
                            <td class="lg-num">{{ $c->disponible_reportado === null ? '—' : Moneda::formatear($c->disponible_reportado) }}</td>
                            <td class="lg-num">@if ($c->diferencia !== null)<span class="lg-pill lg-pill--{{ (float) $c->diferencia === 0.0 ? 'verde' : 'rojo' }}">{{ Moneda::formatear($c->diferencia, true) }}</span>@else — @endif</td>
                            <td><span class="lg-pill lg-pill--punto lg-pill--{{ $tonoCorte[$c->estado] ?? 'gris' }}">{{ $t('corte_estado.'.$c->estado) }}</span></td>
                            <td class="text-right"><a class="lg-btn" href="{{ $url(['tab' => 'cortes', 'corte' => $c->id]) }}" data-ver-corte="{{ $c->id }}"><span class="icon-view"></span>{{ $t('acciones.ver') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
@endif
