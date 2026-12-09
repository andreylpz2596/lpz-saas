{{--
    E4/E5 aviso «Guia pendiente» (servidor) para listas y detalles: que falta, desde cuando y el boton «Agregar guia».
    Variables:
      $g            guia (arreglo de ConsultaGuiaService::deOrdenes) con `pendiente` = true
      $url          endpoint POST para agregarla (Logistica o la puerta de Ventas Asesor); null = solo el aviso
      $pedido       numero visible del pedido
      $flete        (opcional) flete registrado, solo si quien ve puede ajustarlo
                    ($g['falta_flete'] = salio sin flete: la ventana lo pide como obligatorio a cualquiera)
      $puedeFlete   (opcional) bool
    La ventana es el parcial `logistica::admin.guias.agregar` (se incluye aqui; se monta una sola vez por pantalla).
--}}
@php
    $nivel = $g['pendiente_nivel'] ?? 'normal';
@endphp
<div class="lag-pendiente {{ $nivel === 'prioritaria' ? 'lag-pendiente--prioritaria' : '' }}" data-guia-pendiente="{{ $g['id'] }}" data-nivel="{{ $nivel }}">
    <div class="lag-pendiente-fila">
        <p class="lag-pendiente-tit">@lang('logistica::app.guias.pendiente.badge') &middot; {{ $g['transportadora'] }}</p>
        <span class="lag-pendiente-nivel">@lang('logistica::app.guias.pendiente.niveles.'.$nivel)</span>
    </div>
    <div class="lag-pendiente-fila">
        <span>@lang('logistica::app.guias.pendiente.'.(! empty($g['falta_flete']) ? 'aviso-flete' : 'aviso'))</span>
        @if (! empty($url))
            <button type="button" class="lag-boton-agregar" data-agregar-guia
                    data-url="{{ $url }}" data-pedido="{{ $pedido }}" data-transportadora="{{ $g['transportadora'] }}"
                    @if (! empty($g['falta_flete'])) data-sin-flete="1" @endif
                    @if (! empty($puedeFlete)) data-puede-flete="1" data-flete="{{ $flete ?? '' }}" @endif>
                + @lang('logistica::app.guias.agregar.boton')
            </button>
        @endif
    </div>
</div>
@include('logistica::admin.guias.agregar')
