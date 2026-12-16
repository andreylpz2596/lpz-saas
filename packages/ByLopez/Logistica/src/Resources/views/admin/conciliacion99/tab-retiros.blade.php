@php use ByLopez\Logistica\Support\Moneda; @endphp
{{-- Retiros: lo que 99 reporta (solicitado/neto/estado), su recepción bancaria (con comprobante) y su distribución interna. --}}
@php
    $tonoRetiro = ['sin_recepcion' => 'amarillo', 'recibido' => 'verde', 'recibido_con_diferencia' => 'rojo'];
@endphp

<p class="lg-nota-fina">{{ $t('retiro.nunca_ejecuta') }} {{ $t('retiro.verbal') }}</p>

@if ($retirosLista === [])
    <p class="lg-panel mt-3 p-6 text-center text-sm text-slate-500">{{ $t('vacio') }}</p>
@else
    <div class="lg-panel mt-3 overflow-hidden">
        <div class="c99-tabla-wrap c99-tabla-desktop">
            <table class="lg-table c99-tabla">
                <thead><tr>
                    <th>#</th><th>{{ $t('col.fecha') }}</th><th class="lg-num">{{ $t('col.solicitado') }}</th><th class="lg-num">{{ $t('col.neto') }}</th><th>{{ $t('col.estado') }}</th>
                    <th class="lg-num">{{ $t('col.recibido') }}</th><th class="lg-num">{{ $t('col.distribuido') }}</th><th>{{ $t('col.cuenta') }}</th><th></th>
                </tr></thead>
                <tbody>
                    @foreach ($retirosLista as $r)
                        <tr data-retiro="{{ $r->id }}">
                            <td>{{ $r->id }}@if ($r->id_externo)<span class="lg-sub"> · {{ $r->id_externo }}</span>@endif</td>
                            <td class="lg-sub">{{ substr((string) $r->fecha_solicitud, 0, 16) }}</td>
                            <td class="lg-num">{{ Moneda::formatear($r->solicitado) }}</td>
                            <td class="lg-num">{{ Moneda::formatear($r->neto) }}</td>
                            <td>
                                <div class="lg-estados">
                                    <span class="lg-pill lg-pill--{{ $r->estado_norm === 'pagado' ? 'azul' : 'gris' }}">{{ $t('retiro_estado.'.$r->estado_norm) }}</span>
                                    <span class="lg-pill lg-pill--punto lg-pill--{{ $tonoRetiro[$r->estado_conciliacion] ?? 'gris' }}" data-conciliacion="{{ $r->estado_conciliacion }}">{{ $t('retiro_estado.'.$r->estado_conciliacion) }}</span>
                                </div>
                            </td>
                            <td class="lg-num">{{ $r->recibido_banco === null ? '—' : Moneda::formatear($r->recibido_banco) }}</td>
                            <td class="lg-num">{{ Moneda::formatear($r->distribuido) }}</td>
                            <td class="lg-sub">{{ $r->cuenta_mask ?? '—' }}</td>
                            <td class="text-right"><a class="lg-btn" href="{{ $url(['tab' => 'retiros', 'retiro' => $r->id]) }}" data-ver-retiro="{{ $r->id }}"><span class="icon-view"></span>{{ $t('acciones.ver') }}</a></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="c99-cards p-2">
            @foreach ($retirosLista as $r)
                <div class="lg-panel c99-card">
                    <div class="c99-card-fila"><strong>#{{ $r->id }}</strong><span class="lg-sub">{{ substr((string) $r->fecha_solicitud, 0, 10) }}</span></div>
                    <div class="c99-card-fila"><span class="lg-sub">{{ $t('col.neto') }}</span><strong>{{ Moneda::formatear($r->neto) }}</strong></div>
                    <span class="lg-pill lg-pill--punto lg-pill--{{ $tonoRetiro[$r->estado_conciliacion] ?? 'gris' }}" style="align-self: flex-start">{{ $t('retiro_estado.'.$r->estado_conciliacion) }}</span>
                    <a class="lg-btn lge-principal mt-1" href="{{ $url(['tab' => 'retiros', 'retiro' => $r->id]) }}">{{ $t('acciones.ver') }}</a>
                </div>
            @endforeach
        </div>
    </div>
@endif
