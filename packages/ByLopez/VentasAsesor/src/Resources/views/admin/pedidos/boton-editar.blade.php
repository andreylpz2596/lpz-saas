{{--
    Boton «Editar pedido» (doc 36): solo si la politica lo permite (permiso, pedido sin despachar ni cancelar, sin otra persona editando).
    El controlador lo vuelve a exigir. Un clic crea (o continua) la edicion y abre la pantalla de venta con las prendas del pedido ya cargadas.
    Si OTRA persona lo esta editando se muestra el aviso en lugar del boton. Prefijo ep- (el Tailwind del admin no escanea ByLopez).
--}}
@php
    $evaluacionEdicion = app(\ByLopez\VentasAsesor\Services\Edicion\PoliticaEdicionPedido::class)->evaluar(auth()->guard('admin')->user(), (int) $pedido->id);
    $enEdicionPorOtro = ! $evaluacionEdicion['puede'] && $evaluacionEdicion['razon'] === 'en_edicion_por_otro';
@endphp

@if ($evaluacionEdicion['puede'] || $enEdicionPorOtro)
    @pushOnce('styles')
        <style>
            .ep-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; flex-shrink: 0; padding: 8px 14px; border-radius: 6px; border: 1px solid #2563eb; background: #fff; color: #1d4ed8; font-weight: 600; line-height: 1.25; text-decoration: none; cursor: pointer; transition: background .15s; }
            .ep-btn:hover { background: #eff6ff; }
            .ep-btn:focus-visible { outline: 2px solid #93c5fd; outline-offset: 2px; }
            .ep-btn[disabled] { opacity: .6; cursor: wait; }
            .ep-btn-sm { padding: 3px 8px; font-size: 12px; }
            .ep-aviso { display: inline-flex; align-items: center; gap: 4px; border-radius: 999px; background: #fef3c7; color: #92400e; padding: 3px 10px; font-size: 12px; font-weight: 600; }
            .ep-error { margin-top: 4px; color: #b91c1c; font-size: 12px; max-width: 280px; }
        </style>
        <script>
            // Delegado en document: el admin monta Vue al cargar la ventana y reemplaza el DOM (un listener directo se perderia).
            document.addEventListener('click', async (e) => {
                const b = e.target.closest('[data-editar-pedido]');

                if (! b || b.disabled) { return; }

                e.preventDefault();
                b.disabled = true;
                const aviso = b.parentElement.querySelector('[data-editar-error]');
                if (aviso) { aviso.remove(); }

                try {
                    const r = await fetch(b.dataset.url, {
                        method: 'POST', credentials: 'same-origin',
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': b.dataset.csrf },
                    });
                    const d = await r.json().catch(() => ({}));

                    if (! r.ok || ! d.url) { throw new Error(d.mensaje || 'No se pudo abrir la edición. Intenta de nuevo.'); }

                    window.location.href = d.url;
                } catch (err) {
                    b.disabled = false;
                    const p = document.createElement('p');
                    p.className = 'ep-error'; p.dataset.editarError = ''; p.setAttribute('role', 'alert'); p.textContent = err.message;
                    b.insertAdjacentElement('afterend', p);
                }
            });
        </script>
    @endPushOnce

    @if ($evaluacionEdicion['puede'])
        <button
            type="button"
            class="{{ $claseBotonEditar ?? 'ep-btn' }}"
            data-editar-pedido="{{ $pedido->id }}"
            data-url="{{ route('admin.ventas_asesor.pedidos.editar.iniciar', $pedido->id) }}"
            data-csrf="{{ csrf_token() }}"
            title="@lang('ventasasesor::app.editar-pedido.ayuda')"
        >
            <span class="icon-edit text-xl"></span>
            {{ $evaluacionEdicion['edicion_propia'] ? trans('ventasasesor::app.editar-pedido.continuar') : trans('ventasasesor::app.editar-pedido.boton') }}
        </button>
    @else
        <span class="ep-aviso" data-pedido-en-edicion title="{{ $evaluacionEdicion['mensaje'] }}">✏️ @lang('ventasasesor::app.editar-pedido.en-edicion')</span>
    @endif
@endif
