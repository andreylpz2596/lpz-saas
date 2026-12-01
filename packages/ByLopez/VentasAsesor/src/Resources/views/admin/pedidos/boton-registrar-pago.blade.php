{{--
    Boton «Registrar pago» de un pedido (listado y detalle). Abre el MISMO modal <v-registrar-pago escuchar> de la pagina con el
    evento «registrar-pago-pedido»; aqui no hay logica de pago (la autoridad es RegistrarPagoService).

    El clic se escucha por delegacion sobre document con window.emitter (no con @click de Vue): Logistica reemplaza filas y
    bloques con HTML fresco tras un despacho y ese HTML ya no lo compila Vue. Estilos propios (.vpb, Tailwind no escanea
    ByLopez) en el <head> con @pushOnce: Vue descarta las etiquetas <style> que hay dentro del contenido.

    @param  int|string  $pedidoId
    @param  string      $numero     increment_id
    @param  float       $saldo
    @param  string      $tamano     'sm' (listado) | 'md' (detalle). Opcional.
--}}
@pushOnce('styles', 'vpb-boton-pago')
    <style>
        .vpb {
            display: inline-flex; align-items: center; justify-content: center; gap: 7px; height: 36px; padding: 0 14px 0 8px;
            border: 1px solid #047857; border-radius: 8px; background: #059669; color: #fff;
            font-size: 14px; font-weight: 600; line-height: 1; white-space: nowrap; cursor: pointer;
            box-shadow: 0 1px 2px rgba(4, 120, 87, .3); transition: background-color .15s, box-shadow .15s, transform .05s;
            -webkit-tap-highlight-color: transparent;
        }
        .vpb:hover { background: #047857; }
        .vpb:focus-visible { outline: none; box-shadow: 0 0 0 3px rgba(16, 185, 129, .4); }
        .vpb:active { transform: translateY(1px); }
        .vpb__icono {
            display: inline-flex; align-items: center; justify-content: center; width: 22px; height: 22px; flex: none;
            border-radius: 50%; background: #fff; color: #047857; font-size: 13px; font-weight: 800;
        }
        .vpb--sm { height: 30px; padding: 0 11px 0 5px; gap: 6px; font-size: 13px; }
        .vpb--sm .vpb__icono { width: 20px; height: 20px; font-size: 12px; }
        .dark .vpb { border-color: #10b981; }
        .dark .vpb__icono { color: #065f46; }
    </style>
@endPushOnce

@pushOnce('scripts', 'vpb-boton-pago-js')
    <script>
        document.addEventListener('click', function (e) {
            const boton = e.target.closest ? e.target.closest('[data-registrar-pago]') : null;

            if (! boton || ! window.emitter) {
                return;
            }

            e.preventDefault();

            try {
                window.emitter.emit('registrar-pago-pedido', JSON.parse(boton.dataset.registrarPago));
            } catch (error) {
                // Datos ilegibles: no se abre el modal (el servidor valida igual cada registro).
            }
        });
    </script>
@endPushOnce

@php
    $saldoBoton = \ByLopez\Logistica\Support\Moneda::formatear($saldo);
@endphp

<button
    type="button"
    class="vpb {{ ($tamano ?? 'sm') === 'sm' ? 'vpb--sm' : '' }}"
    data-registrar-pago="{{ json_encode([
        'saldo' => (float) $saldo,
        'saldoFormateado' => $saldoBoton,
        'url' => route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedidoId]),
        'numero' => (string) $numero,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
    title="{{ trans('ventasasesor::app.cartera.bloque.boton-pago-ayuda', ['numero' => $numero, 'saldo' => $saldoBoton]) }}"
    aria-label="{{ trans('ventasasesor::app.cartera.bloque.boton-pago-ayuda', ['numero' => $numero, 'saldo' => $saldoBoton]) }}"
    data-pedido-pago="{{ $pedidoId }}"
>
    <span class="vpb__icono" aria-hidden="true">$</span>
    <span>@lang('ventasasesor::app.cartera.bloque.boton-pago')</span>
</button>
