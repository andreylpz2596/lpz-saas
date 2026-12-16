@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Revisión de una guía de la cartera de 99: por qué está así, vínculo, importes y consecuencias económicas ANTES de aprobar. --}}
@php
    $f = $revision['fila'];
    $ev = $revision['evaluacion'];
    $pv = $revision['previa'];
    $cl = $f->propuesta_estado === 'aprobada' ? 'aprobada' : ($ev['clasificacion'] ?? $f->clasificacion ?? 'sin_clasificar');
    $importe = $ev['propuesta_importe'] ?? $f->propuesta_importe;
    $dif = $ev['diferencia'] ?? $f->diferencia;
    $aprobable = $f->propuesta_estado !== 'aprobada' && $pv && $pv['excluida'] === null;
    $requiereMotivo = (bool) ($ev['requiere_revision_individual'] ?? false);
@endphp

<div data-panel="guia" data-cartera="{{ $f->id }}">
    <h2>{{ $t('detalle.guia', ['n' => $f->numero_guia]) }}</h2>
    <div class="lg-estados mt-1">
        <span class="lg-pill lg-pill--punto lg-pill--{{ $tonosClase[$cl] ?? 'gris' }}" data-clasificacion="{{ $cl }}">{{ $t('clasificaciones.'.$cl) }}</span>
        <span class="lg-pill lg-pill--gris">{{ $t('propuesta.'.$f->propuesta_estado) }}</span>
    </div>

    <h3>{{ $t('detalle.motivo') }}</h3>
    <p class="text-sm">{{ $ev['motivo'] ?? $f->motivo ?? '—' }}</p>

    <h3>{{ $t('detalle.vinculo') }}</h3>
    <dl class="c99-dl">
        <dt>{{ $t('col.pedido') }}</dt>
        <dd>@if ($f->order_id)<a class="lge-enlace" href="{{ route('admin.sales.orders.view', $f->order_id) }}" target="_blank" rel="noopener">{{ $f->increment_id ?? '#'.$f->order_id }}</a>@else {{ $t('detalle.sin_pedido') }} @endif</dd>
        <dt>{{ $t('col.transportadora') }}</dt><dd>{{ $f->transportadora_codigo ?? '—' }}</dd>
        <dt>{{ $t('col.estado_99') }}</dt><dd>{{ $f->estado_pago }}</dd>
        <dt>{{ $t('col.fecha') }}</dt><dd>{{ substr((string) $f->fecha_consignacion, 0, 16) ?: '—' }}</dd>
    </dl>

    <h3>{{ $t('detalle.importes') }}</h3>
    <dl class="c99-dl">
        <dt>{{ $t('col.valor_comercial') }}</dt><dd>{{ Moneda::formatear($f->valor_comercial) }}</dd>
        <dt>{{ $t('col.acreditado') }}</dt><dd>{{ ($ev['acreditado'] ?? $f->acreditado) === null ? '—' : Moneda::formatear($ev['acreditado'] ?? $f->acreditado) }}</dd>
        <dt>{{ $t('col.esperado') }}</dt><dd>{{ ($ev['recaudo_esperado'] ?? $f->recaudo_esperado) === null ? '—' : Moneda::formatear($ev['recaudo_esperado'] ?? $f->recaudo_esperado) }}</dd>
        <dt>{{ $t('col.flete') }}</dt><dd>{{ ($ev['flete_cobrado_cliente'] ?? $f->flete_cobrado_cliente) === null ? '—' : Moneda::formatear($ev['flete_cobrado_cliente'] ?? $f->flete_cobrado_cliente) }}</dd>
        <dt>{{ $t('col.propuesta') }}</dt><dd data-importe-propuesta="{{ $importe }}">{{ $importe === null ? '—' : Moneda::formatear($importe) }}</dd>
        <dt>{{ $t('col.diferencia') }}</dt><dd>{{ $dif === null ? '—' : Moneda::formatear($dif, true) }}</dd>
    </dl>
    @if ($dif !== null && (float) $dif !== 0.0)
        <p class="lg-nota-fina mt-2">{{ $t('detalle.diferencia_nota') }}</p>
    @endif

    @if ($f->propuesta_estado === 'aprobada')
        <h3>{{ $t('propuesta.aprobada') }}</h3>
        <dl class="c99-dl">
            <dt>{{ $t('detalle.pago', ['id' => $f->pago_id]) }}</dt><dd>{{ Moneda::formatear($f->propuesta_importe) }}</dd>
            <dt>{{ $t('detalle.motivo') }}</dt><dd>{{ $f->motivo_revision ?? '—' }}</dd>
            <dt></dt><dd class="lg-sub">{{ $t('detalle.revisado', ['id' => $f->revisado_por_admin_id, 'fecha' => substr((string) $f->revisado_en, 0, 16)]) }}</dd>
        </dl>
    @elseif ($pv)
        <h3>{{ $t('detalle.consecuencias') }}</h3>
        @if ($aprobable)
            <div class="c99-consecuencia {{ $requiereMotivo ? 'c99-consecuencia--rojo' : '' }}" data-consecuencias>
                <p>{{ $t('detalle.cobro') }} <strong>{{ Moneda::formatear($pv['importe']) }}</strong>.</p>
                <p>{{ $t('detalle.saldo_antes') }}: <strong>{{ $pv['saldo_antes'] === null ? '—' : Moneda::formatear($pv['saldo_antes']) }}</strong> → {{ $t('detalle.saldo_despues') }}: <strong data-saldo-despues>{{ $pv['saldo_despues'] === null ? '—' : Moneda::formatear($pv['saldo_despues']) }}</strong></p>
                <p>{{ $t('detalle.custodia') }}</p>
                <p>{{ $t('detalle.comision') }}</p>
            </div>
        @else
            <div class="c99-consecuencia c99-consecuencia--rojo" data-no-aprobable>{{ $t('detalle.no_aprobable', ['motivo' => $pv['excluida']]) }}</div>
        @endif

        @if ($admin)
            @if ($aprobable)
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.aprobar', $f->id) }}" class="c99-form" data-c99-form
                      data-confirmar="{{ $t('detalle.cobro') }} {{ Moneda::formatear($pv['importe']) }}">
                    @csrf
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="c99-campo"><label>{{ $t('detalle.motivo_aprobar') }}</label><textarea class="lg-input" name="motivo" maxlength="500" @if ($requiereMotivo) required @endif>{{ old('motivo') }}</textarea></div>
                    <div><button type="submit" class="lg-btn lge-principal" data-aprobar>{{ $t('acciones.aprobar') }}</button></div>
                </form>
            @endif

            @if ($f->propuesta_estado === 'pendiente')
                <details class="mt-3">
                    <summary class="lge-enlace lge-enlace--rojo">{{ $t('acciones.descartar') }}</summary>
                    <form method="POST" action="{{ route('admin.logistica.conciliacion99.descartar', $f->id) }}" class="c99-form" data-c99-form>
                        @csrf
                        <input type="hidden" name="tab" value="{{ $tab }}">
                        <div class="c99-campo"><label>{{ $t('detalle.motivo_descartar') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                        <div><button type="submit" class="lg-btn">{{ $t('acciones.descartar') }}</button></div>
                    </form>
                </details>
            @elseif ($f->propuesta_estado === 'descartada')
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.reabrir', $f->id) }}" class="c99-form" data-c99-form>
                    @csrf
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <p class="lg-sub">{{ $f->motivo_revision }}</p>
                    <div class="c99-campo"><label>{{ $t('detalle.motivo_reabrir') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                    <div><button type="submit" class="lg-btn">{{ $t('acciones.reabrir') }}</button></div>
                </form>
            @endif
        @endif
    @endif
</div>
