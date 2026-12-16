@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Retiro: datos de 99, salida en el extracto, recepción bancaria (comprobante obligatorio, reverso con motivo) y distribución. --}}
@php
    $r = $retiro;
    $recibido = in_array($r->estado_conciliacion, ['recibido', 'recibido_con_diferencia'], true);
    $disponibleC = max(0, (float) $r->recibido_banco - (float) $r->distribuido);
    $fifoIds = $fifo['movimientos'] ?? [];
@endphp

<div data-panel="retiro" data-retiro="{{ $r->id }}">
    <h2>{{ $t('retiro.titulo', ['id' => $r->id]) }}</h2>
    <div class="lg-estados mt-1">
        <span class="lg-pill lg-pill--azul">{{ $t('retiro_estado.'.$r->estado_norm) }}</span>
        <span class="lg-pill lg-pill--punto lg-pill--{{ $recibido ? ($r->estado_conciliacion === 'recibido' ? 'verde' : 'rojo') : 'amarillo' }}" data-conciliacion="{{ $r->estado_conciliacion }}">{{ $t('retiro_estado.'.$r->estado_conciliacion) }}</span>
    </div>

    <dl class="c99-dl mt-3">
        <dt>{{ $t('retiro.externo') }}</dt><dd>{{ $r->id_externo ?? '—' }}</dd>
        <dt>{{ $t('retiro.solicitud') }}</dt><dd>{{ substr((string) $r->fecha_solicitud, 0, 16) }}</dd>
        <dt>{{ $t('col.solicitado') }}</dt><dd>{{ Moneda::formatear($r->solicitado) }}</dd>
        <dt>{{ $t('col.comision') }}</dt><dd>{{ Moneda::formatear($r->comision) }}</dd>
        <dt>{{ $t('col.neto') }}</dt><dd>{{ Moneda::formatear($r->neto) }}</dd>
        <dt>{{ $t('col.cuenta') }}</dt><dd>{{ $r->cuenta_mask ?? '—' }}</dd>
        <dt>{{ $t('retiro.salida') }}</dt><dd>{{ $retiroSalida ? substr((string) $retiroSalida->fecha, 0, 16).' · '.Moneda::formatear($retiroSalida->importe) : $t('retiro.sin_salida') }}</dd>
    </dl>

    @if ($recibido && ! in_array($r->estado_norm, ['pagado', 'parcial'], true))
        <p class="c99-consecuencia c99-consecuencia--rojo mt-2" data-incidencia-reintegro>{{ $t('retiro.reintegrado_con_recepcion') }}</p>
    @endif

    <h3>{{ $t('retiro.recepcion') }}</h3>
    @if ($recibido)
        <dl class="c99-dl">
            <dt>{{ $t('retiro.valor') }}</dt><dd data-recibido="{{ $r->recibido_banco }}">{{ Moneda::formatear($r->recibido_banco) }}</dd>
            <dt>{{ $t('retiro.fecha') }}</dt><dd>{{ $r->fecha_recepcion }}</dd>
            <dt>{{ $t('retiro.referencia') }}</dt><dd>{{ $r->referencia_banco ?? '—' }}</dd>
            <dt>{{ $t('retiro.comprobante') }}</dt>
            <dd><a class="lge-enlace" href="{{ route('admin.logistica.conciliacion99.comprobante', $r->id) }}" target="_blank" rel="noopener" data-ver-comprobante>{{ $t('acciones.ver_comprobante') }}</a></dd>
        </dl>
        @if ($admin && (float) $r->distribuido <= 0)
            <details class="mt-2">
                <summary class="lge-enlace lge-enlace--rojo">{{ $t('acciones.reversar_recepcion') }}</summary>
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.reverso', $r->id) }}" class="c99-form" data-c99-form>
                    @csrf
                    <div class="c99-campo"><label>{{ $t('retiro.motivo_reverso') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                    <div><button type="submit" class="lg-btn">{{ $t('acciones.reversar_recepcion') }}</button></div>
                </form>
            </details>
        @endif
    @elseif (! in_array($r->estado_norm, ['pagado', 'parcial'], true))
        <p class="c99-consecuencia c99-consecuencia--rojo">{{ $t('retiro.no_pagado') }}</p>
    @elseif ($admin)
        <form method="POST" action="{{ route('admin.logistica.conciliacion99.recepcion', $r->id) }}" enctype="multipart/form-data" class="c99-form" data-c99-form data-form-recepcion>
            @csrf
            <div class="c99-grid2">
                <div class="c99-campo"><label>{{ $t('retiro.valor') }}</label><input class="lg-input" name="valor" inputmode="decimal" value="{{ old('valor') }}" placeholder="{{ $r->neto }}" required></div>
                <div class="c99-campo"><label>{{ $t('retiro.fecha') }}</label><input class="lg-input" type="date" name="fecha" value="{{ old('fecha') }}" required></div>
                <div class="c99-campo"><label>{{ $t('retiro.referencia') }}</label><input class="lg-input" name="referencia_banco" maxlength="120" value="{{ old('referencia_banco') }}"></div>
                <div class="c99-campo"><label>{{ $t('retiro.comprobante') }}</label><input class="lg-input" type="file" name="comprobante" accept=".pdf,.jpg,.jpeg,.png,.webp" required></div>
            </div>
            <div class="c99-campo"><label>{{ $t('retiro.motivo') }}</label><textarea class="lg-input" name="motivo" maxlength="300">{{ old('motivo') }}</textarea></div>
            <div><button type="submit" class="lg-btn lge-principal">{{ $t('acciones.registrar_recepcion') }}</button></div>
        </form>
    @else
        <p class="lg-sub">{{ $t('retiro.sin_recibir') }}</p>
    @endif

    <h3>{{ $t('retiro.distribucion') }}</h3>
    @if ($retiroLiquidaciones !== [])
        <ul class="c99-traza mb-2" data-distribuciones>
            @foreach ($retiroLiquidaciones as $l)
                <li class="{{ $l->reversada_en ? 'c99-traza--tachado' : '' }}" data-distribucion="{{ $l->id }}">
                    <strong>LIQ-{{ str_pad((string) $l->consecutivo, 6, '0', STR_PAD_LEFT) }}</strong> · {{ substr((string) $l->created_at, 0, 16) }} · {{ Moneda::formatear($l->importe) }} · {{ $t('retiro.partidas_n', ['n' => $l->movimientos_count]) }}
                    @if ($l->reversada_en)
                        <div class="lg-sub">{{ $t('retiro.reversada', ['fecha' => substr((string) $l->reversada_en, 0, 16), 'motivo' => $l->motivo_reverso]) }}</div>
                    @elseif ($admin)
                        <details><summary class="lge-enlace lge-enlace--rojo">{{ $t('acciones.reversar_distribucion') }}</summary>
                            <p class="lg-nota-fina">{{ $t('retiro.reversar_ayuda') }}</p>
                            <form method="POST" action="{{ route('admin.logistica.conciliacion99.distribucion.reversar', [$r->id, $l->id]) }}" class="c99-form" data-c99-form data-confirmar="{{ $t('retiro.reversar_confirmar', ['v' => Moneda::formatear($l->importe)]) }}">
                                @csrf
                                <div class="c99-campo"><label>{{ $t('retiro.motivo_reverso_dist') }}</label><textarea class="lg-input" name="motivo" required maxlength="500"></textarea></div>
                                <div><button type="submit" class="lg-btn" data-btn-reversar-dist>{{ $t('acciones.reversar_distribucion') }}</button></div>
                            </form>
                        </details>
                    @endif
                </li>
            @endforeach
        </ul>
    @endif

    @if (! $recibido)
        <p class="lg-sub">{{ $t('retiro.sin_recibir') }}</p>
    @else
        <p class="text-sm font-semibold" data-disponible-distribuir="{{ number_format($disponibleC, 2, '.', '') }}">{{ $t('retiro.disponible', ['v' => Moneda::formatear($disponibleC)]) }}</p>
        @if ($admin && $disponibleC > 0)
            @if ($recaudos === [])
                <p class="lg-sub">{{ $t('retiro.sin_recaudos') }}</p>
            @else
                <p class="lg-nota-fina">{{ $t('aviso_fifo') }}</p>
                <a class="lg-btn mt-1" href="{{ $url(['tab' => 'retiros', 'retiro' => $r->id, 'fifo' => 1]) }}" data-sugerir-fifo>{{ $t('acciones.sugerir_fifo') }}</a>
                <form method="POST" action="{{ route('admin.logistica.conciliacion99.distribuir', $r->id) }}" class="c99-form" data-c99-form>
                    @csrf
                    <div class="c99-movs">
                        @foreach ($recaudos as $m)
                            @if (in_array($m['tipo'], ['diferencia', 'comision_retiro'], true))
                                <label class="c99-movs__auto" data-partida-auto="{{ $m['tipo'] }}">
                                    <input type="checkbox" disabled>
                                    <span>{{ $t('partida.'.$m['tipo']) }} · {{ $m['pedido'] ?? '—' }} <span class="font-mono">{{ $m['numero_guia'] ?? '' }}</span> <span class="lg-sub">{{ $t('partida.'.$m['tipo'].'_ayuda') }}</span></span>
                                    <strong>{{ Moneda::formatear($m['importe'], true) }}</strong>
                                </label>
                            @else
                                <label>
                                    <input type="checkbox" name="movimientos[]" value="{{ $m['movimiento_id'] }}" data-c99-mov data-importe="{{ $m['importe'] }}" data-guia="{{ $m['guia_id'] }}" @checked(in_array($m['movimiento_id'], $fifoIds, true))>
                                    <span>@if ($m['tipo'] !== 'recaudo')<span class="lg-pill lg-pill--amarillo">{{ $t('partida.'.$m['tipo']) }}</span> @endif{{ $m['pedido'] ?? '—' }} · <span class="font-mono">{{ $m['numero_guia'] ?? '—' }}</span> <span class="lg-sub">{{ $m['fecha'] }}</span></span>
                                    <strong>{{ Moneda::formatear($m['importe']) }}</strong>
                                </label>
                            @endif
                        @endforeach
                    </div>
                    <div class="c99-grid2">
                        <div class="c99-campo"><label>{{ $t('retiro.importe') }}</label>
                            <input class="lg-input" name="importe" inputmode="decimal" required data-c99-importe data-tope="{{ number_format($disponibleC, 2, '.', '') }}" value="{{ $fifo['importe'] ?? '' }}">
                        </div>
                        <div class="c99-campo"><label>{{ $t('retiro.motivo') }}</label><input class="lg-input" name="motivo" maxlength="400"></div>
                    </div>
                    @if ((float) $r->comision > 0)
                        <label class="c99-check"><input type="checkbox" name="incluir_comision" value="1" @checked(! $r->comision_movimiento_id)> {{ $t('retiro.incluir_comision', ['v' => Moneda::formatear($r->comision)]) }}</label>
                    @endif
                    <p class="lg-nota-fina">{{ $t('retiro.diferencias_auto') }}</p>
                    <div><button type="submit" class="lg-btn lge-principal">{{ $t('acciones.distribuir') }}</button></div>
                </form>
            @endif
        @endif
    @endif

    <h3>{{ $t('retiro.historial') }}</h3>
    <div class="c99-hist">
        @foreach ($retiroEventos as $e)
            <p><strong>{{ $e->tipo }}</strong> · {{ substr((string) $e->created_at, 0, 16) }}@if ($e->actor_admin_id) · admin #{{ $e->actor_admin_id }}@endif @if ($e->motivo)<br><span class="lg-sub">{{ $e->motivo }}</span>@endif</p>
        @endforeach
    </div>
</div>
