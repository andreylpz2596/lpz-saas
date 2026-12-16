@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Corte: sumas del extracto, saldo inicial con su fuente, disponible informado, diferencia, estado y su historial. --}}
@php
    $c = $corte;
    $cerrado = $c->estado === 'cerrado';
    $siguientes = match ($c->estado) {
        'borrador' => ['en_conciliacion'],
        'en_conciliacion' => ['conciliado', 'con_diferencias'],
        'con_diferencias' => ['en_conciliacion', 'conciliado', 'cerrado'],
        'conciliado' => ['en_conciliacion', 'cerrado'],
        default => [],
    };
@endphp

<div data-panel="corte" data-corte="{{ $c->id }}">
    <h2>{{ $t('corte.titulo', ['n' => $c->consecutivo]) }}</h2>
    <div class="lg-estados mt-1"><span class="lg-pill lg-pill--punto lg-pill--gris" data-estado-corte="{{ $c->estado }}">{{ $t('corte_estado.'.$c->estado) }}</span></div>
    @if ($cerrado)
        <p class="c99-consecuencia mt-2">{{ $t('corte.cerrado') }}</p>
    @endif

    <dl class="c99-dl mt-3">
        <dt>{{ $t('corte.sucursal') }}</dt><dd>{{ $c->sucursal }}</dd>
        <dt>{{ $t('col.periodo') }}</dt><dd>{{ $c->desde }} → {{ $c->hasta }}</dd>
        <dt>{{ $t('col.saldo_inicial') }}</dt><dd>{{ $c->saldo_inicial === null ? '—' : Moneda::formatear($c->saldo_inicial) }} <span class="lg-sub">({{ $t('saldo_fuente.'.$c->saldo_inicial_fuente) }})</span></dd>
        <dt>+ {{ $t('col.acreditaciones') }}</dt><dd>{{ Moneda::formatear($c->acreditaciones) }}</dd>
        <dt>+ {{ $t('col.reintegros') }}</dt><dd>{{ Moneda::formatear($c->reintegros) }}</dd>
        <dt>− {{ $t('col.descuentos') }}</dt><dd>{{ Moneda::formatear($c->devoluciones_descuentos) }}</dd>
        <dt>− {{ $t('col.retiros') }}</dt><dd>{{ Moneda::formatear($c->retiros) }}</dd>
        <dt>± {{ $t('col.otros') }}</dt><dd>{{ Moneda::formatear($c->otros, true) }}</dd>
        <dt>{{ $t('col.saldo_final') }}</dt><dd data-saldo-final="{{ $c->saldo_final_calculado }}">{{ $c->saldo_final_calculado === null ? '—' : Moneda::formatear($c->saldo_final_calculado) }}</dd>
        <dt>{{ $t('col.reportado') }}</dt><dd>{{ $c->disponible_reportado === null ? '—' : Moneda::formatear($c->disponible_reportado) }}</dd>
        <dt>{{ $t('col.diferencia') }}</dt><dd data-diferencia="{{ $c->diferencia }}">{{ $c->diferencia === null ? '—' : Moneda::formatear($c->diferencia, true) }}</dd>
        <dt>{{ $t('col.movimientos') }}</dt><dd>{{ $c->movimientos }}</dd>
        @if ($c->notas)<dt>{{ $t('corte.notas') }}</dt><dd>{{ $c->notas }}</dd>@endif
    </dl>

    @if ($admin && ! $cerrado)
        <h3>{{ $t('acciones.recalcular') }}</h3>
        <form method="POST" action="{{ route('admin.logistica.conciliacion99.cortes.recalcular', $c->id) }}" class="c99-form" data-c99-form>
            @csrf
            <div class="c99-grid2">
                @if ($c->saldo_inicial_fuente !== 'corte_anterior')
                    <div class="c99-campo"><label>{{ $t('corte.saldo_inicial') }}</label><input class="lg-input" name="saldo_inicial" inputmode="decimal" value="{{ $c->saldo_inicial }}"></div>
                @endif
                <div class="c99-campo"><label>{{ $t('corte.disponible') }}</label><input class="lg-input" name="disponible_reportado" inputmode="decimal" value="{{ $c->disponible_reportado }}"></div>
            </div>
            <div class="c99-campo"><label>{{ $t('retiro.motivo') }}</label><input class="lg-input" name="motivo" maxlength="500"></div>
            <div><button type="submit" class="lg-btn">{{ $t('acciones.recalcular') }}</button></div>
        </form>

        @if ($siguientes !== [])
            <h3>{{ $t('corte.estado') }}</h3>
            <form method="POST" action="{{ route('admin.logistica.conciliacion99.cortes.estado', $c->id) }}" class="c99-form" data-c99-form>
                @csrf
                <select class="lg-input" name="estado" required>
                    @foreach ($siguientes as $s)
                        <option value="{{ $s }}">{{ $t('corte_estado.'.$s) }}</option>
                    @endforeach
                </select>
                <div class="c99-campo"><label>{{ $t('corte.motivo') }}</label><textarea class="lg-input" name="motivo" maxlength="500"></textarea></div>
                <div><button type="submit" class="lg-btn lge-principal">{{ $t('corte.estado') }}</button></div>
            </form>
        @endif
    @endif

    <h3>{{ $t('corte.historial') }}</h3>
    <div class="c99-hist">
        @foreach ($corteEventos as $e)
            <p><strong>{{ $e->tipo }}</strong> · {{ substr((string) $e->created_at, 0, 16) }} · admin #{{ $e->actor_admin_id }}@if ($e->motivo)<br><span class="lg-sub">{{ $e->motivo }}</span>@endif</p>
        @endforeach
    </div>
</div>
