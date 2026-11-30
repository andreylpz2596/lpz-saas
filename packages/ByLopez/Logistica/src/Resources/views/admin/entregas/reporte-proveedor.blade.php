{{-- Listado: SEMAFORO del reporte del proveedor intermediario (99 Envios) con la accion sugerida. Valores e historial en «Ver».
     Rojo = requiere accion · ambar = sin movimiento · azul = en camino · verde = entregada segun 99 (falta registrarla si hay pendientes).
     Es informativo: no es entrega registrada ni validada, ni pago (AlertaProveedor solo presenta). --}}
@php
    $r = $r ?? null;
    $a = $alerta ?? null;
@endphp
@if ($r && $r['cruzada'] && $a)
    <div class="lg-alerta99 lg-alerta99--{{ $a['nivel'] }}" data-reporte-proveedor="cruzada" data-alerta99="{{ $a['nivel'] }}" title="@lang('logistica::app.entregas.rp-ayuda')">
        <div class="lg-alerta99-cab">
            <span class="lg-pill lg-pill--punto {{ \ByLopez\Logistica\Support\AlertaProveedor::clase($a['nivel']) }}">@lang('logistica::app.entregas.rp-estado', ['estado' => $r['estado']])</span>
            @if ($a['dias'] !== null)
                <span class="lg-sub">{{ $a['dias'] === 0 ? trans('logistica::app.entregas.alerta99-hoy') : trans('logistica::app.entregas.alerta99-hace', ['dias' => $a['dias']]) }}</span>
            @endif
        </div>
        @if ($a['accion'])
            <p class="lg-alerta99-accion" data-alerta99-accion="{{ $a['accion'] }}">→ @lang('logistica::app.entregas.alerta99-accion-'.$a['accion'], ['dias' => $a['dias']])</p>
        @endif
        @if ($r['discrepancia'])
            <span class="lg-pill lg-pill--gris" data-reporte-proveedor-aviso="discrepancia"
                  title="@lang('logistica::app.entregas.rp-discrepancia-detalle', ['proveedor' => \ByLopez\Logistica\Support\Moneda::formatear($r['recaudo_reportado'] ?? null), 'interno' => \ByLopez\Logistica\Support\Moneda::formatear($r['recaudo_interno'] ?? null)])">
                @lang('logistica::app.entregas.rp-discrepancia'){{ isset($r['recaudo_diferencia']) ? ' '.\ByLopez\Logistica\Support\Moneda::formatear($r['recaudo_diferencia'], true) : '' }}
            </span>
        @endif
    </div>
@elseif ($r && $r['cruzada'])
    {{-- Sin semaforo calculado (otro llamador): presentacion anterior. --}}
    <div class="lg-estado" data-reporte-proveedor="cruzada" title="@lang('logistica::app.entregas.rp-ayuda')">
        <span class="lg-pill lg-pill--azul">@lang('logistica::app.entregas.rp-cruzada')</span>
        <span class="lg-sub">@lang('logistica::app.entregas.rp-estado', ['estado' => $r['estado']])</span>
        @if ($r['discrepancia'])
            <span class="lg-pill lg-pill--amarillo" data-reporte-proveedor-aviso="discrepancia">@lang('logistica::app.entregas.rp-discrepancia')</span>
        @endif
    </div>
@elseif ($a && isset($a['via']) && ($a['accion'] || $a['via'] === \ByLopez\Logistica\Support\AlertaProveedor::VIA_99))
    {{-- Sin reporte del proveedor (domicilio local, plataforma, guia directa o 99 aun sin reporte): dias desde el despacho. --}}
    <div class="lg-alerta99 lg-alerta99--{{ $a['nivel'] }}" data-seguimiento="{{ $a['via'] }}" data-alerta99="{{ $a['nivel'] }}"
         @if ($a['via'] === \ByLopez\Logistica\Support\AlertaProveedor::VIA_99) data-reporte-proveedor="sin-reporte" @endif>
        <div class="lg-alerta99-cab">
            <span class="lg-pill lg-pill--punto {{ \ByLopez\Logistica\Support\AlertaProveedor::clase($a['nivel']) }}">@lang('logistica::app.entregas.seguimiento-via-'.$a['via'])</span>
        </div>
        @if ($a['accion'])
            <p class="lg-alerta99-accion" data-alerta99-accion="{{ $a['accion'] }}">→ @lang('logistica::app.entregas.alerta99-accion-'.$a['accion'], ['dias' => $a['dias']])</p>
        @endif
    </div>
@elseif ($r && $r['esperada'])
    <div class="lg-estado" data-reporte-proveedor="sin-reporte">
        <span class="lg-sub">@lang('logistica::app.entregas.rp-sin-reporte')</span>
    </div>
@endif
