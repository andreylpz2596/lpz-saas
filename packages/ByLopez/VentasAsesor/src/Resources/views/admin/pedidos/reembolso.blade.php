@php
    $items = $pedido->items->filter(fn ($i) => $i->qty_to_refund > 0)->values();
    $titulo = trans('ventasasesor::app.reembolso.titulo', ['numero' => $pedido->increment_id]);
    $maxEnvio = max(0, (float) $pedido->base_shipping_invoiced - (float) $pedido->base_shipping_refunded);
    $totalPrendas = (int) $items->sum(fn ($i) => (int) $i->qty_to_refund);
    $textosJs = [
        'elige' => trans('ventasasesor::app.reembolso.elige-prendas'),
        'n_uno' => trans('ventasasesor::app.reembolso.resumen-una'),
        'n_varias' => trans('ventasasesor::app.reembolso.resumen-varias'),
        'cierra' => trans('ventasasesor::app.reembolso.resultado-cierra'),
        'abierto' => trans('ventasasesor::app.reembolso.resultado-abierto'),
        'falta_prendas' => trans('ventasasesor::app.reembolso.ayuda-prendas'),
        'falta_check' => trans('ventasasesor::app.reembolso.ayuda-casilla'),
        'error' => trans('ventasasesor::app.reembolso.error-totales'),
    ];
@endphp

<x-admin::layouts>
    <x-slot:title>{{ $titulo }}</x-slot>

    {{-- Tailwind del admin no escanea ByLopez y Vue descarta <style> en el contenido: el estilo propio va en la pila del <head> (prefijo rbp-). --}}
    @push("styles")
    <style>
        .rbp-card { background: #fff; border-radius: 6px; padding: 16px; box-shadow: 0 1px 3px rgba(0,0,0,.08); }
        .dark .rbp-card { background: #111827; }
        .rbp-paso { display: flex; align-items: center; gap: 10px; margin-bottom: 12px; font-size: 16px; font-weight: 600; }
        .rbp-num { display: inline-flex; align-items: center; justify-content: center; width: 26px; height: 26px; border-radius: 9999px; background: #ffe4e6; color: #9f1239; font-size: 13px; font-weight: 700; flex-shrink: 0; }
        .rbp-info { display: flex; flex-wrap: wrap; gap: 8px 28px; font-size: 14px; }
        .rbp-info small { display: block; color: #6b7280; font-size: 11px; text-transform: uppercase; letter-spacing: .03em; }
        .rbp-item { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px; border: 1px solid #e5e7eb; border-radius: 6px; margin-bottom: 8px; transition: background .15s, border-color .15s; }
        .dark .rbp-item { border-color: #1f2937; }
        .rbp-item.rbp-sel { border-color: #fda4af; background: #fff1f2; }
        .dark .rbp-item.rbp-sel { background: #3b1d1d; }
        .rbp-stepper { display: inline-flex; align-items: center; gap: 6px; flex-shrink: 0; }
        .rbp-stepper button { width: 34px; height: 34px; border-radius: 6px; border: 1px solid #d1d5db; background: #fff; font-size: 18px; font-weight: 700; line-height: 1; cursor: pointer; color: #111827; }
        .rbp-stepper button:hover { background: #f3f4f6; }
        .rbp-stepper input { width: 52px; height: 34px; text-align: center; border: 1px solid #d1d5db; border-radius: 6px; font-weight: 700; color: #111827; background: #fff; }
        .rbp-de { font-size: 12px; color: #6b7280; white-space: nowrap; }
        .rbp-rapidos { display: flex; gap: 8px; margin-bottom: 12px; flex-wrap: wrap; }
        .rbp-link { background: none; border: 1px solid #d1d5db; border-radius: 6px; padding: 4px 10px; font-size: 13px; cursor: pointer; color: #374151; }
        .dark .rbp-link { color: #d1d5db; border-color: #374151; }
        .rbp-link:hover { background: #f3f4f6; }
        .rbp-det summary { cursor: pointer; font-weight: 600; font-size: 15px; display: flex; align-items: center; gap: 10px; list-style: none; }
        .rbp-det summary::-webkit-details-marker { display: none; }
        .rbp-det summary::after { content: "▾"; margin-left: auto; color: #6b7280; transition: transform .15s; }
        .rbp-det:not([open]) summary::after { transform: rotate(-90deg); }
        .rbp-campo { display: block; margin-top: 12px; font-size: 14px; }
        .rbp-campo input { margin-top: 4px; display: block; width: 100%; border: 1px solid #d1d5db; border-radius: 6px; padding: 6px 10px; color: #111827; background: #fff; }
        .rbp-campo small { color: #6b7280; display: block; margin-top: 2px; }
        .rbp-lado { width: 380px; max-width: 100%; position: sticky; top: 76px; align-self: flex-start; }
        .rbp-fila { display: flex; justify-content: space-between; font-size: 14px; padding: 3px 0; }
        .rbp-total { display: flex; justify-content: space-between; align-items: baseline; margin-top: 8px; padding-top: 10px; border-top: 1px solid #e5e7eb; font-weight: 700; }
        .dark .rbp-total { border-color: #1f2937; }
        .rbp-total b { font-size: 26px; color: #be123c; }
        .rbp-resultado { margin-top: 12px; padding: 10px 12px; border-radius: 6px; font-size: 14px; background: #f3f4f6; color: #111827; }
        .rbp-resultado.rbp-cierra { background: #fee2e2; color: #7f1d1d; font-weight: 600; }
        .rbp-aviso { border: 1px solid #fcd34d; background: #fffbeb; color: #78350f; border-radius: 6px; padding: 12px 14px; font-size: 14px; }
        .rbp-aviso ul { margin: 6px 0 0 18px; list-style: disc; }
        .rbp-check { display: flex; align-items: flex-start; gap: 8px; margin-top: 14px; font-size: 14px; cursor: pointer; }
        .rbp-check input { margin-top: 3px; width: 16px; height: 16px; flex-shrink: 0; }
        .rbp-confirmar { width: 100%; margin-top: 12px; padding: 12px; border-radius: 6px; border: 0; background: #be123c; color: #fff; font-weight: 700; font-size: 15px; cursor: pointer; }
        .rbp-confirmar:hover:not(:disabled) { background: #9f1239; }
        .rbp-confirmar:disabled { background: #d1d5db; color: #6b7280; cursor: not-allowed; }
        .rbp-ayuda { margin-top: 6px; font-size: 12px; color: #6b7280; text-align: center; min-height: 16px; }
        .rbp-error { color: #dc2626; font-size: 12px; margin-top: 4px; }
        @media (max-width: 1100px) { .rbp-lado { width: 100%; position: static; } }
        @media (max-width: 520px) { .rbp-item { flex-direction: column; align-items: stretch; } .rbp-stepper { justify-content: space-between; } }
    </style>
    @endpush

    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
        <p class="text-xl font-bold text-gray-800 dark:text-white">{{ $titulo }}</p>

        <a href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]) }}" class="transparent-button border-2 border-gray-200 dark:border-gray-800">
            ← @lang('ventasasesor::app.reembolso.volver')
        </a>
    </div>

    <div class="rbp-card mt-3.5">
        <div class="rbp-info">
            <div><small>@lang('ventasasesor::app.reembolso.info-pedido')</small><b>#{{ $pedido->increment_id }}</b></div>
            <div><small>@lang('ventasasesor::app.reembolso.info-cliente')</small><b>{{ $pedido->customer_full_name }}</b></div>
            <div><small>@lang('ventasasesor::app.reembolso.info-total')</small><b>{{ core()->formatBasePrice($pedido->base_grand_total) }}</b></div>
            <div><small>@lang('ventasasesor::app.reembolso.info-estado')</small><b>{{ $pedido->status_label }}</b></div>
        </div>
    </div>

    <form method="POST" action="{{ route('admin.ventas_asesor.pedidos.reembolso.store', $pedido->id) }}" id="form-reembolso" class="mt-3.5 flex gap-2.5 max-xl:flex-wrap">
        @csrf

        <div class="flex min-w-0 flex-1 flex-col gap-2.5">
            {{-- Paso 1: que prendas --}}
            <div class="rbp-card">
                <div class="rbp-paso"><span class="rbp-num">1</span> @lang('ventasasesor::app.reembolso.paso-prendas')</div>

                <div class="rbp-rapidos">
                    <button type="button" class="rbp-link" data-todas>@lang('ventasasesor::app.reembolso.todas')</button>
                    <button type="button" class="rbp-link" data-ninguna>@lang('ventasasesor::app.reembolso.ninguna')</button>
                </div>

                @foreach ($items as $item)
                    @php
                        $atributos = collect($item->additional['attributes'] ?? [])->map(fn ($a) => ($a['option_label'] ?? null))->filter()->implode(' · ');
                        $max = (int) $item->qty_to_refund;
                    @endphp
                    <div class="rbp-item" data-fila>
                        <div class="min-w-0">
                            <p class="font-semibold text-gray-800 dark:text-white">{{ $item->name }}</p>
                            <p class="text-xs text-gray-500">{{ $item->getTypeInstance()->getOrderedItem($item)->sku }}@if ($atributos) · {{ $atributos }}@endif</p>
                            <p class="mt-0.5 text-sm text-gray-700 dark:text-gray-300">{{ core()->formatBasePrice($item->base_price) }} <span class="text-xs text-gray-500">@lang('ventasasesor::app.reembolso.por-unidad')</span></p>
                        </div>
                        <div class="rbp-stepper">
                            <button type="button" data-menos aria-label="@lang('ventasasesor::app.reembolso.menos')">−</button>
                            <input type="number" min="0" max="{{ $max }}" step="1" value="0" name="refund[items][{{ $item->id }}]" data-qty>
                            <button type="button" data-mas aria-label="@lang('ventasasesor::app.reembolso.mas')">+</button>
                            <span class="rbp-de">@lang('ventasasesor::app.reembolso.de-maximo', ['max' => $max])</span>
                        </div>
                    </div>
                @endforeach
            </div>

            {{-- Paso 2: ajustes, plegado porque casi nunca se usan --}}
            <div class="rbp-card">
                <details class="rbp-det">
                    <summary><span class="rbp-num">2</span> @lang('ventasasesor::app.reembolso.paso-ajustes') <span class="text-xs font-normal text-gray-500">@lang('ventasasesor::app.reembolso.opcional')</span></summary>

                    <label class="rbp-campo">@lang('ventasasesor::app.reembolso.envio') <span class="text-xs text-gray-500">(max. {{ core()->formatBasePrice($maxEnvio) }})</span>
                        <input type="number" min="0" max="{{ $maxEnvio }}" step="any" value="0" name="refund[shipping]" data-campo>
                        <small>@lang('ventasasesor::app.reembolso.ayuda-envio')</small>
                    </label>
                    <label class="rbp-campo">@lang('ventasasesor::app.reembolso.ajuste-reembolso')
                        <input type="number" min="0" step="any" value="0" name="refund[adjustment_refund]" data-campo>
                        <small>@lang('ventasasesor::app.reembolso.ayuda-ajuste')</small>
                    </label>
                    <label class="rbp-campo">@lang('ventasasesor::app.reembolso.ajuste-cargo')
                        <input type="number" min="0" step="any" value="0" name="refund[adjustment_fee]" data-campo>
                        <small>@lang('ventasasesor::app.reembolso.ayuda-cargo')</small>
                    </label>
                </details>
            </div>
        </div>

        {{-- Paso 3: revisar y confirmar --}}
        <div class="rbp-lado rbp-card">
            <div class="rbp-paso"><span class="rbp-num">3</span> @lang('ventasasesor::app.reembolso.paso-confirmar')</div>

            <p class="text-sm text-gray-700 dark:text-gray-300" data-resumen-prendas>@lang('ventasasesor::app.reembolso.elige-prendas')</p>

            <div class="mt-2" data-totales>
                <div class="rbp-fila"><span>@lang('ventasasesor::app.reembolso.subtotal')</span><span data-t="subtotal">—</span></div>
                <div class="rbp-fila"><span>@lang('ventasasesor::app.reembolso.descuento')</span><span data-t="discount">—</span></div>
                <div class="rbp-fila"><span>@lang('ventasasesor::app.reembolso.impuesto')</span><span data-t="tax">—</span></div>
                <div class="rbp-fila"><span>@lang('ventasasesor::app.reembolso.envio')</span><span data-t="shipping">—</span></div>
                <div class="rbp-total"><span>@lang('ventasasesor::app.reembolso.total')</span><b data-t="grand_total">—</b></div>
                <p class="rbp-error" data-error-totales></p>
            </div>

            <div class="rbp-resultado" data-resultado hidden></div>

            <div class="rbp-aviso mt-3.5" data-reembolso-aviso>
                <p class="font-semibold">@lang('ventasasesor::app.reembolso.aviso-titulo')</p>
                <ul>
                    <li>@lang('ventasasesor::app.reembolso.aviso-inventario')</li>
                    <li>@lang('ventasasesor::app.reembolso.aviso-cierre')</li>
                    <li>@lang('ventasasesor::app.reembolso.aviso-posventa')</li>
                </ul>
            </div>

            <label class="rbp-check"><input type="checkbox" data-entiendo> <span>@lang('ventasasesor::app.reembolso.entiendo')</span></label>

            <button type="submit" class="rbp-confirmar" data-confirmar-reembolso disabled>@lang('ventasasesor::app.reembolso.confirmar')</button>
            <p class="rbp-ayuda" data-ayuda></p>
        </div>
    </form>

    @pushOnce('scripts')
        <script>
            (function () {
                // Vue monta el panel en el evento load y REEMPLAZA el DOM: nada se engancha a elementos antes de eso.
                // Los eventos van delegados en document y los elementos se buscan en el momento de usarlos.
                const T = @json($textosJs);
                const totalPrendas = {{ $totalPrendas }};
                const urlTotales = @json(route('admin.ventas_asesor.pedidos.reembolso.totales', $pedido->id));
                const F = () => document.getElementById('form-reembolso');
                const q = sel => { const f = F(); return f ? f.querySelector(sel) : null; };
                const inputs = () => [...F().querySelectorAll('[data-qty]')];
                let espera = null, enviando = false;

                const cantidad = i => Math.min(parseInt(i.max, 10), Math.max(0, parseInt(i.value, 10) || 0));
                const seleccionadas = () => inputs().reduce((s, i) => s + cantidad(i), 0);

                const refrescarEstado = () => {
                    if (! F()) return;
                    inputs().forEach(i => { i.value = cantidad(i); i.closest('[data-fila]').classList.toggle('rbp-sel', cantidad(i) > 0); });
                    const n = seleccionadas();
                    const resultado = q('[data-resultado]');
                    q('[data-resumen-prendas]').textContent = n === 0 ? T.elige : (n === 1 ? T.n_uno : T.n_varias.replace(':n', n));
                    resultado.hidden = n === 0;
                    resultado.classList.toggle('rbp-cierra', n === totalPrendas);
                    resultado.textContent = n === totalPrendas ? T.cierra : T.abierto;
                    const entiende = q('[data-entiendo]').checked;
                    q('[data-confirmar-reembolso]').disabled = enviando || n === 0 || ! entiende;
                    q('[data-ayuda]').textContent = n === 0 ? T.falta_prendas : (! entiende ? T.falta_check : '');
                };

                const calcular = () => {
                    if (! F()) return;
                    const refund = { items: {}, shipping: 0, adjustment_refund: 0, adjustment_fee: 0 };
                    inputs().forEach(i => { refund.items[i.name.match(/\[items\]\[(\d+)\]/)[1]] = cantidad(i); });
                    F().querySelectorAll('[data-campo]').forEach(i => { refund[i.name.match(/\[(\w+)\]$/)[1]] = i.value || 0; });

                    fetch(urlTotales, {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': q('input[name=_token]').value },
                        body: JSON.stringify({ refund }),
                    }).then(r => r.json().then(d => ({ ok: r.ok, d }))).then(({ ok, d }) => {
                        q('[data-error-totales]').textContent = ok ? '' : (d.message || '');
                        if (ok) Object.keys(d).forEach(k => { const el = q('[data-t="' + k + '"]'); if (el && d[k] && d[k].formatted_price) el.textContent = d[k].formatted_price; });
                    }).catch(() => { q('[data-error-totales]').textContent = T.error; });
                };

                const cambio = () => { refrescarEstado(); clearTimeout(espera); espera = setTimeout(calcular, 300); };
                const dentro = e => e.target.closest && e.target.closest('#form-reembolso');

                document.addEventListener('input', e => { if (dentro(e)) cambio(); });
                document.addEventListener('change', e => { if (dentro(e)) cambio(); });
                document.addEventListener('click', e => {
                    if (! dentro(e)) return;
                    const fila = e.target.closest('[data-fila]');
                    if (fila && (e.target.closest('[data-mas]') || e.target.closest('[data-menos]'))) {
                        const i = fila.querySelector('[data-qty]');
                        i.value = cantidad(i) + (e.target.closest('[data-mas]') ? 1 : -1);
                        cambio();
                    } else if (e.target.closest('[data-todas]')) { inputs().forEach(i => { i.value = i.max; }); cambio(); }
                    else if (e.target.closest('[data-ninguna]')) { inputs().forEach(i => { i.value = 0; }); cambio(); }
                });
                document.addEventListener('submit', e => {
                    if (! dentro(e)) return;
                    if (seleccionadas() === 0 || ! q('[data-entiendo]').checked) { e.preventDefault(); return; }
                    enviando = true; q('[data-confirmar-reembolso]').disabled = true;
                });

                // Despues de que Vue monte el panel (su handler de load se registra mas abajo y corre despues del nuestro).
                window.addEventListener('load', () => setTimeout(() => { refrescarEstado(); calcular(); }, 150));
            })();
        </script>
    @endPushOnce
</x-admin::layouts>
