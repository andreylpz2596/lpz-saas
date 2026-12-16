@php use ByLopez\Logistica\Support\Moneda; use ByLopez\Logistica\Services\Conciliacion99\Formato99; use ByLopez\Logistica\Services\Conciliacion99\Diferencias99Service; @endphp
{{-- Revisión de una guía de la cartera de 99: por qué está así, cómo se compone el dinero (A–I), consecuencias ANTES de aprobar,
     diferencia justificada, vínculo manual y trazabilidad pedido → 99 → cobro → custodia → retiro → banco → distribución → corte. --}}
@php
    $f = $revision['fila'];
    $ev = $revision['evaluacion'];
    $pv = $revision['previa'];
    $dg = $revision['desglose'];
    $pend = (int) $revision['pendienteJustificar'];
    $cl = $f->propuesta_estado === 'aprobada' ? 'aprobada' : ($ev['clasificacion'] ?? $f->clasificacion ?? 'sin_clasificar');
    $aprobable = $f->propuesta_estado !== 'aprobada' && $pv && $pv['excluida'] === null;
    $requiereMotivo = (bool) ($ev['requiere_revision_individual'] ?? false);
    $m = fn ($c, $signo = false) => $c === null ? '—' : Moneda::formatear(Formato99::decimal((int) $c), $signo);
    $vinculable = $f->propuesta_estado !== 'aprobada' && (in_array($cl, ['sin_pedido', 'guia_ambigua'], true) || $f->vinculo_manual_guia_id);
@endphp

<div data-panel="guia" data-cartera="{{ $f->id }}">
    <h2>{{ $t('detalle.guia', ['n' => $f->numero_guia]) }}</h2>
    <div class="lg-estados mt-1">
        <span class="lg-pill lg-pill--punto lg-pill--{{ $tonosClase[$cl] ?? 'gris' }}" data-clasificacion="{{ $cl }}">{{ $t('clasificaciones.'.$cl) }}</span>
        @if ($f->propuesta_estado !== 'aprobada')<span class="lg-pill lg-pill--gris">{{ $t('propuesta.'.$f->propuesta_estado) }}</span>@endif
        @if ($f->vinculo_manual_guia_id)<span class="lg-pill lg-pill--amarillo" data-vinculo-manual>{{ $t('vinculo.manual') }}</span>@endif
        @if ($pend !== 0)<span class="lg-pill lg-pill--rojo" data-por-justificar>{{ $t('dif.por_justificar', ['v' => $m($pend, true)]) }}</span>@endif
    </div>

    @if ($f->propuesta_estado !== 'aprobada')
    <h3>{{ $t('detalle.motivo') }}</h3>
    <p class="text-sm">{{ $ev['motivo'] ?? $f->motivo ?? '—' }}</p>
    @endif

    <h3>{{ $t('detalle.vinculo') }}</h3>
    <dl class="c99-dl">
        <dt>{{ $t('col.pedido') }}</dt>
        <dd>@if ($f->order_id)<a class="lge-enlace" href="{{ route('admin.sales.orders.view', $f->order_id) }}" target="_blank" rel="noopener">{{ $f->increment_id ?? '#'.$f->order_id }}</a>@else {{ $t('detalle.sin_pedido') }} @endif</dd>
        <dt>{{ $t('col.transportadora') }}</dt><dd>{{ $f->transportadora_codigo ?? '—' }} <span class="lg-sub">· {{ $t('detalle.intermediario') }}</span></dd>
        <dt>{{ $t('col.estado_99') }}</dt><dd>{{ $f->estado_pago }}</dd>
        <dt>{{ $t('col.fecha') }}</dt><dd>{{ substr((string) $f->fecha_consignacion, 0, 16) ?: '—' }}</dd>
    </dl>

    {{-- A–I: cada concepto por separado; ninguno se deduce de otro. --}}
    <h3>{{ $t('desglose.titulo') }}</h3>
    <table class="c99-desglose" data-desglose>
        <tbody>
            <tr><th>A</th><td>{{ $t('desglose.a') }}</td><td data-k="a">{{ $m($dg['a_valor_pedido']) }}</td></tr>
            <tr><th>B</th><td>{{ $t('desglose.b') }}</td><td data-k="b">{{ $m($dg['b_saldo_cliente']) }}</td></tr>
            <tr><th>C</th><td>{{ $t('desglose.c') }}</td><td data-k="c">{{ $m($dg['c_recaudado_cliente']) }}</td></tr>
            <tr><th>D</th><td>{{ $t('desglose.d') }}</td><td data-k="d">{{ $m($dg['d_flete_cliente']) }}</td></tr>
            <tr><th>E</th><td>{{ $t('desglose.e') }}<span class="lg-sub"> · {{ $t('desglose.e_servicio', ['v' => $m($dg['e_servicio_reportado'])]) }}</span></td><td data-k="e">{{ $m($dg['e_descuentos_99']) }}</td></tr>
            <tr><th>F</th><td>{{ $t('desglose.f') }}</td><td data-k="f">{{ $m($dg['f_neto_acreditado']) }}</td></tr>
            <tr class="c99-desglose__sep"><th></th><td>{{ $t('desglose.aplicado') }}</td><td data-k="aplicado">{{ $m($dg['aplicado']) }}</td></tr>
            <tr><th>G</th><td>{{ $t('desglose.g') }}@if ($dg['g_justificada'] !== 0)<span class="lg-sub"> · {{ $t('desglose.g_justificada', ['v' => $m($dg['g_justificada'], true)]) }}</span>@endif</td><td data-k="g">{{ $m($dg['g_diferencia'], true) }}</td></tr>
            <tr><th>H</th><td>{{ $t('desglose.h') }}</td><td data-k="h">{{ $m($dg['h_recibido_banco']) }}</td></tr>
            <tr><th>I</th><td>{{ $t('desglose.i') }}@if ($dg['compensado'] > 0)<span class="lg-sub"> · {{ $t('desglose.i_compensado', ['v' => $m($dg['compensado'])]) }}</span>@endif</td><td data-k="i">{{ $m($dg['i_distribuido']) }}</td></tr>
            <tr class="c99-desglose__sep"><th></th><td>{{ $t('desglose.custodia') }}</td><td data-k="custodia">{{ $m($dg['en_custodia']) }}</td></tr>
        </tbody>
    </table>
    @if ($dg['g_diferencia'] !== null && $dg['g_diferencia'] !== 0 && $dg['d_flete_cliente'] !== null && $dg['e_servicio_reportado'] !== null)
        <p class="lg-nota-fina mt-2" data-hipotesis>{{ $t('desglose.hipotesis', ['d' => $m($dg['d_flete_cliente']), 'e' => $m($dg['e_servicio_reportado']), 'r' => $m($dg['d_flete_cliente'] - $dg['e_servicio_reportado'], true)]) }}</p>
    @endif

    @if ($f->propuesta_estado === 'aprobada')
        <h3>{{ $t('propuesta.aprobada') }}</h3>
        <dl class="c99-dl">
            <dt>{{ $t('detalle.pago', ['id' => $f->pago_id]) }}</dt><dd>{{ Moneda::formatear($f->propuesta_importe) }}</dd>
            <dt>{{ $t('detalle.motivo') }}</dt><dd>{{ $f->motivo_revision ?? '—' }}</dd>
            <dt></dt><dd class="lg-sub">{{ $t('detalle.revisado', ['id' => $f->revisado_por_admin_id, 'fecha' => substr((string) $f->revisado_en, 0, 16)]) }}</dd>
        </dl>

        {{-- Diferencia: justificar (efecto = ajuste de la guía en la cuenta de 99) o dejarla abierta e identificada. --}}
        @if ($pend !== 0 && $admin)
            <div class="c99-consecuencia c99-consecuencia--rojo mt-2" data-justificar>
                <p><strong>{{ $t('dif.titulo', ['v' => $m($pend, true)]) }}</strong></p>
                <p>{{ $pend < 0 ? $t('dif.explica_negativa') : $t('dif.explica_positiva') }}</p>
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.justificar', $f->id) }}" class="c99-form" data-c99-form data-confirmar="{{ $t('dif.confirmar', ['v' => $m($pend, true)]) }}">
                    @csrf
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="c99-campo"><label>{{ $t('dif.categoria') }}</label>
                        <select class="lg-input" name="categoria" required>
                            <option value="">—</option>
                            @foreach (Diferencias99Service::CATEGORIAS as $cat => $signo)
                                @if ($signo === 0 || $signo === ($pend < 0 ? -1 : 1))<option value="{{ $cat }}">{{ $t('dif_categoria.'.$cat) }}</option>@endif
                            @endforeach
                        </select>
                    </div>
                    <div class="c99-campo"><label>{{ $t('dif.motivo') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                    <div class="c99-campo"><label>{{ $t('dif.evidencia') }}</label><input class="lg-input" name="evidencia" maxlength="255" placeholder="{{ $t('dif.evidencia_ph') }}"></div>
                    <div><button type="submit" class="lg-btn lge-principal" data-btn-justificar>{{ $t('acciones.justificar') }}</button></div>
                </form>
                <p class="lg-nota-fina mt-2">{{ $t('dif.sin_justificar') }}</p>
            </div>
        @endif
    @elseif ($pv)
        <h3>{{ $t('detalle.consecuencias') }}</h3>
        @if ($aprobable)
            <div class="c99-consecuencia {{ $requiereMotivo ? 'c99-consecuencia--rojo' : '' }}" data-consecuencias>
                <p>{{ $t('detalle.cobro') }} <strong>{{ Moneda::formatear($pv['importe']) }}</strong>.</p>
                <p>{{ $t('detalle.saldo_antes') }}: <strong>{{ $pv['saldo_antes'] === null ? '—' : Moneda::formatear($pv['saldo_antes']) }}</strong> → {{ $t('detalle.saldo_despues') }}: <strong data-saldo-despues>{{ $pv['saldo_despues'] === null ? '—' : Moneda::formatear($pv['saldo_despues']) }}</strong></p>
                <p>{{ $t('detalle.custodia') }}</p>
                @if ($pv['diferencia'] !== null && (float) $pv['diferencia'] !== 0.0)<p>{{ $t('detalle.diferencia_despues', ['v' => Moneda::formatear($pv['diferencia'], true)]) }}</p>@endif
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

    @if ($dg['justificaciones'] !== [])
        <h3>{{ $t('dif.historial') }}</h3>
        <ul class="c99-traza" data-justificaciones>
            @foreach ($dg['justificaciones'] as $j)
                <li class="{{ $j->estado === 'reversada' ? 'c99-traza--tachado' : '' }}">
                    <strong>{{ Moneda::formatear($j->importe, true) }}</strong> · {{ $t('dif_categoria.'.$j->categoria) }} · {{ $j->admin ?? '#'.$j->actor_admin_id }} · {{ substr((string) $j->created_at, 0, 16) }}
                    <div class="lg-sub">{{ $j->motivo }}@if ($j->evidencia) · {{ $t('dif.evidencia') }}: {{ $j->evidencia }}@endif</div>
                    @if ($j->estado === 'reversada')
                        <div class="lg-sub">{{ $t('dif.reversada', ['fecha' => substr((string) $j->reversada_en, 0, 16), 'motivo' => $j->motivo_reverso]) }}</div>
                    @elseif ($admin)
                        <details><summary class="lge-enlace lge-enlace--rojo">{{ $t('acciones.reversar') }}</summary>
                            <form method="POST" action="{{ route('admin.logistica.conciliacion99.justificacion.reversar', [$f->id, $j->id]) }}" class="c99-form" data-c99-form>
                                @csrf
                                <input type="hidden" name="tab" value="{{ $tab }}">
                                <div class="c99-campo"><label>{{ $t('dif.motivo_reverso') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                                <div><button type="submit" class="lg-btn">{{ $t('acciones.reversar') }}</button></div>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    {{-- Vínculo manual: solo con evidencia y motivo; nunca por teléfono ni nombre. --}}
    @if ($admin && $vinculable)
        <details class="mt-3" data-vincular @if ($cl === 'sin_pedido') open @endif>
            <summary class="lge-enlace">{{ $f->vinculo_manual_guia_id ? $t('vinculo.quitar') : $t('vinculo.titulo') }}</summary>
            @if ($f->vinculo_manual_guia_id)
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.desvincular', $f->id) }}" class="c99-form" data-c99-form>
                    @csrf
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="c99-campo"><label>{{ $t('vinculo.motivo') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                    <div><button type="submit" class="lg-btn">{{ $t('vinculo.quitar') }}</button></div>
                </form>
            @else
                <p class="lg-nota-fina">{{ $t('vinculo.ayuda') }}</p>
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.vincular', $f->id) }}" class="c99-form" data-c99-form>
                    @csrf
                    <input type="hidden" name="tab" value="{{ $tab }}">
                    <div class="c99-campo"><label>{{ $t('vinculo.guia') }}</label><input class="lg-input" name="guia" required maxlength="40" placeholder="{{ $t('vinculo.guia_ph') }}"></div>
                    <div class="c99-campo"><label>{{ $t('vinculo.evidencia') }}</label><input class="lg-input" name="evidencia" required maxlength="255"></div>
                    <div class="c99-campo"><label>{{ $t('vinculo.motivo') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                    <div><button type="submit" class="lg-btn lge-principal">{{ $t('vinculo.titulo') }}</button></div>
                </form>
            @endif
        </details>
    @endif
    @if ($revision['vinculos'] !== [])
        <ul class="c99-traza mt-2" data-vinculos>
            @foreach ($revision['vinculos'] as $v)
                <li>{{ $t('vinculo.'.$v->accion) }} {{ $v->numero_guia ?? '' }} · {{ $v->admin ?? '#'.$v->actor_admin_id }} · {{ substr((string) $v->created_at, 0, 16) }}<div class="lg-sub">{{ $v->motivo }} · {{ $v->evidencia }}</div></li>
            @endforeach
        </ul>
    @endif

    {{-- Trazabilidad completa. --}}
    <h3>{{ $t('traza.titulo') }}</h3>
    <ol class="c99-traza" data-traza>
        <li>{{ $t('traza.pedido') }}: {{ $dg['pedido'] ?? '—' }}</li>
        <li>{{ $t('traza.mov99') }}:
            @if ($dg['mov99']) {{ substr((string) $dg['mov99']->fecha, 0, 16) }} · {{ Moneda::formatear($dg['mov99']->importe) }} · {{ (int) $dg['mov99']->primera_carga_id === 0 ? $t('traza.carga_tecnica') : $t('traza.carga', ['id' => $dg['mov99']->primera_carga_id]) }} @else — @endif
        </li>
        <li>{{ $t('traza.cobro') }}: {{ $f->pago_id ? '#'.$f->pago_id.' · '.Moneda::formatear($f->propuesta_importe) : '—' }}</li>
        @foreach ($dg['movimientos'] as $mv)
            <li>{{ $t('traza.movimiento', ['id' => $mv->id]) }} · {{ $mv->concepto }} · {{ Moneda::formatear($mv->importe, true) }} · {{ $mv->estado }}</li>
        @endforeach
        @foreach ($dg['conciliaciones'] as $cc)
            <li class="{{ $cc->origen === 'reverso' ? 'c99-traza--rojo' : '' }}">LIQ-{{ str_pad((string) $cc->consecutivo, 6, '0', STR_PAD_LEFT) }}@if ($cc->retiro_id) · <a class="lge-enlace" href="{{ route('admin.logistica.conciliacion99.index', ['tab' => 'retiros', 'retiro' => $cc->retiro_id]) }}">{{ $t('traza.retiro', ['id' => $cc->retiro_id]) }}</a>@endif
                · {{ $t('traza.efectivo') }} {{ Moneda::formatear($cc->efectivo, true) }} · {{ $t('traza.compensado') }} {{ Moneda::formatear($cc->compensado, true) }}@if ($cc->origen === 'reverso') · {{ $t('traza.reverso') }}@endif</li>
        @endforeach
        @foreach ($dg['retiros'] as $rt)
            <li>{{ $t('traza.banco', ['id' => $rt->id]) }}: {{ $rt->recibido_banco ? Moneda::formatear($rt->recibido_banco).' · '.$rt->fecha_recepcion : $t('retiro_estado.sin_recepcion') }}@if ($rt->comprobante_ruta) · <a class="lge-enlace" href="{{ route('admin.logistica.conciliacion99.comprobante', $rt->id) }}" target="_blank" rel="noopener">{{ $t('retiro.comprobante') }}</a>@endif</li>
        @endforeach
        <li>{{ $t('traza.corte') }}: {{ $dg['cortes'] === [] ? '—' : collect($dg['cortes'])->map(fn ($c) => $c->consecutivo.' ('.$t('corte_estado.'.$c->estado).')')->implode(', ') }}</li>
    </ol>
</div>
