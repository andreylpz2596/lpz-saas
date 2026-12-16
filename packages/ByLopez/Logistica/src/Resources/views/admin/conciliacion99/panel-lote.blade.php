@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Vista previa del lote (no escribe): qué se aprueba, qué se omite y por qué, y el total que se registrará como cobro. --}}
<div data-panel="lote">
    <h2>{{ $t('lote.titulo') }}</h2>
    <p class="lg-sub mt-1">{{ $t('lote.ayuda') }}</p>

    @if ($previa['filas'] === [])
        <p class="c99-consecuencia c99-consecuencia--rojo mt-3">{{ $t('lote.nada') }}</p>
    @else
        <div class="c99-consecuencia mt-3" data-lote-total="{{ $previa['total'] }}">
            <p><strong>{{ $t('lote.total', ['total' => Moneda::formatear($previa['total']), 'n' => $previa['aprobables']]) }}</strong></p>
            <p>{{ $t('detalle.custodia') }}</p>
        </div>

        <div class="c99-tabla-wrap mt-3">
            <table class="lg-table c99-tabla">
                <thead><tr><th>{{ $t('col.guia') }}</th><th class="lg-num">{{ $t('col.propuesta') }}</th><th class="lg-num">{{ $t('detalle.saldo_antes') }}</th><th class="lg-num">{{ $t('detalle.saldo_despues') }}</th><th></th></tr></thead>
                <tbody>
                    @foreach ($previa['filas'] as $p)
                        <tr data-lote-fila="{{ $p['id'] }}" data-excluida="{{ $p['excluida'] ? 1 : 0 }}">
                            <td class="font-mono">{{ $p['numero_guia'] }}</td>
                            <td class="lg-num">{{ $p['importe'] === null ? '—' : Moneda::formatear($p['importe']) }}</td>
                            <td class="lg-num">{{ $p['saldo_antes'] === null ? '—' : Moneda::formatear($p['saldo_antes']) }}</td>
                            <td class="lg-num">{{ $p['saldo_despues'] === null ? '—' : Moneda::formatear($p['saldo_despues']) }}</td>
                            <td class="c99-motivo">@if ($p['excluida'])<span class="lg-pill lg-pill--rojo">{{ $t('lote.excluida') }}</span> {{ $p['excluida'] }}@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        @if ($admin && $previa['aprobables'] > 0)
            <form method="POST" action="{{ route('admin.logistica.conciliacion99.lote') }}" class="c99-form" data-c99-form data-confirmar="{{ $t('lote.total', ['total' => Moneda::formatear($previa['total']), 'n' => $previa['aprobables']]) }}">
                @csrf
                @foreach ($previa['filas'] as $p)
                    @if ($p['excluida'] === null)
                        <input type="hidden" name="ids[]" value="{{ $p['id'] }}">
                    @endif
                @endforeach
                <div><button type="submit" class="lg-btn lge-principal" data-confirmar-lote>{{ $t('acciones.confirmar_lote', ['n' => $previa['aprobables']]) }}</button></div>
            </form>
        @endif
    @endif
</div>
