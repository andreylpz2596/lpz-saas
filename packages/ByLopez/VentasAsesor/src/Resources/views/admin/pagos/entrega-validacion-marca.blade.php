{{-- E2: marca del pago cuyo pedido salio con «Entregar con pago en validacion» (responsable, fecha y estado del seguimiento). --}}
@if (! empty($pago->entrega_validacion))
    @php
        $evc = $pago->entrega_validacion;
        $evTono = ['hoy' => 'hoy', 'atrasadas' => 'atrasada', 'incidencias' => 'incidencia', 'resueltas' => 'resuelta'][$evc['estado']] ?? 'hoy';
    @endphp
    <p class="va-ev-marca va-ev-chip--{{ $evTono }}" data-ev-marca="{{ $evc['estado'] }}"
       title="{{ trans('ventasasesor::app.cartera.pagos.ev-marca-ayuda', ['pedido' => '#'.$evc['increment_id']]) }}">
        @lang('ventasasesor::app.cartera.pagos.ev-marca-'.$evc['estado'], [
            'responsable' => implode(', ', $evc['responsables']),
            'fecha' => core()->formatDate($evc['fecha'], 'd/m h:i A'),
            'dias' => $evc['dias'],
            'saldo' => $dinero($evc['saldo']),
        ])
    </p>
@endif
