@php
    $items = $pedido->items->filter(fn ($i) => $i->qty_to_refund > 0)->values();
    $titulo = trans('ventasasesor::app.reembolso.titulo', ['numero' => $pedido->increment_id]);
    $maxEnvio = max(0, (float) $pedido->base_shipping_invoiced - (float) $pedido->base_shipping_refunded);
@endphp

<x-admin::layouts>
    <x-slot:title>{{ $titulo }}</x-slot>

    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
        <p class="text-xl font-bold text-gray-800 dark:text-white">{{ $titulo }}</p>

        <a href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $pedido->id]) }}" class="transparent-button border-2 border-gray-200 dark:border-gray-800">
            ← @lang('ventasasesor::app.reembolso.volver')
        </a>
    </div>

    <div class="mt-3.5 rounded border border-amber-300 bg-amber-50 p-3 text-sm text-amber-900" data-reembolso-aviso>
        <p class="font-semibold">@lang('ventasasesor::app.reembolso.aviso-titulo')</p>
        <ul class="mt-1 list-disc pl-5">
            <li>@lang('ventasasesor::app.reembolso.aviso-inventario')</li>
            <li>@lang('ventasasesor::app.reembolso.aviso-cierre')</li>
            <li>@lang('ventasasesor::app.reembolso.aviso-posventa')</li>
        </ul>
    </div>

    <form method="POST" action="{{ route('admin.ventas_asesor.pedidos.reembolso.store', $pedido->id) }}" id="form-reembolso" class="mt-3.5 flex gap-2.5 max-xl:flex-wrap">
        @csrf

        <div class="box-shadow flex-1 rounded bg-white p-4 dark:bg-gray-900">
            <p class="mb-3 text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.reembolso.prendas')</p>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="border-b text-xs uppercase text-gray-600 dark:border-gray-800 dark:text-gray-300">
                        <tr>
                            <th class="py-2 pr-2">@lang('ventasasesor::app.reembolso.producto')</th>
                            <th class="px-2 py-2 text-right">@lang('ventasasesor::app.reembolso.precio')</th>
                            <th class="px-2 py-2 text-right">@lang('ventasasesor::app.reembolso.facturadas')</th>
                            <th class="py-2 pl-2 text-right">@lang('ventasasesor::app.reembolso.cantidad')</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($items as $item)
                            @php
                                $atributos = collect($item->additional['attributes'] ?? [])->map(fn ($a) => ($a['option_label'] ?? null))->filter()->implode(' · ');
                            @endphp
                            <tr class="border-b dark:border-gray-800">
                                <td class="py-2 pr-2">
                                    <p class="font-semibold text-gray-800 dark:text-white">{{ $item->name }}</p>
                                    <p class="text-xs text-gray-500">{{ $item->getTypeInstance()->getOrderedItem($item)->sku }}@if ($atributos) · {{ $atributos }}@endif</p>
                                </td>
                                <td class="px-2 py-2 text-right">{{ core()->formatBasePrice($item->base_price) }}</td>
                                <td class="px-2 py-2 text-right">{{ (int) $item->qty_to_refund }} / {{ (int) $item->qty_ordered }}</td>
                                <td class="py-2 pl-2 text-right">
                                    <input type="number" min="0" max="{{ (int) $item->qty_to_refund }}" step="1" value="{{ (int) $item->qty_to_refund }}"
                                        name="refund[items][{{ $item->id }}]" data-qty class="w-20 rounded border border-gray-300 px-2 py-1 text-right dark:border-gray-800 dark:bg-gray-900 dark:text-white">
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>

        <div class="box-shadow flex w-[360px] max-w-full flex-col gap-3 rounded bg-white p-4 max-xl:w-full dark:bg-gray-900">
            <p class="text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.reembolso.resumen')</p>

            <label class="text-sm text-gray-700 dark:text-gray-300">@lang('ventasasesor::app.reembolso.envio') (max. {{ core()->formatBasePrice($maxEnvio) }})
                <input type="number" min="0" max="{{ $maxEnvio }}" step="any" value="0" name="refund[shipping]" data-campo class="mt-1 block w-full rounded border border-gray-300 px-2 py-1 dark:border-gray-800 dark:bg-gray-900 dark:text-white">
            </label>
            <label class="text-sm text-gray-700 dark:text-gray-300">@lang('ventasasesor::app.reembolso.ajuste-reembolso')
                <input type="number" min="0" step="any" value="0" name="refund[adjustment_refund]" data-campo class="mt-1 block w-full rounded border border-gray-300 px-2 py-1 dark:border-gray-800 dark:bg-gray-900 dark:text-white">
            </label>
            <label class="text-sm text-gray-700 dark:text-gray-300">@lang('ventasasesor::app.reembolso.ajuste-cargo')
                <input type="number" min="0" step="any" value="0" name="refund[adjustment_fee]" data-campo class="mt-1 block w-full rounded border border-gray-300 px-2 py-1 dark:border-gray-800 dark:bg-gray-900 dark:text-white">
            </label>

            <div class="border-t pt-3 text-sm dark:border-gray-800" data-totales>
                <div class="flex justify-between"><span>@lang('ventasasesor::app.reembolso.subtotal')</span><b data-t="subtotal">—</b></div>
                <div class="flex justify-between"><span>@lang('ventasasesor::app.reembolso.descuento')</span><b data-t="discount">—</b></div>
                <div class="flex justify-between"><span>@lang('ventasasesor::app.reembolso.impuesto')</span><b data-t="tax">—</b></div>
                <div class="flex justify-between"><span>@lang('ventasasesor::app.reembolso.envio')</span><b data-t="shipping">—</b></div>
                <div class="mt-1 flex justify-between text-base"><span>@lang('ventasasesor::app.reembolso.total')</span><b data-t="grand_total">—</b></div>
                <p class="mt-1 text-xs text-red-600" data-error-totales></p>
            </div>

            <button type="submit" class="primary-button" data-confirmar-reembolso>@lang('ventasasesor::app.reembolso.confirmar')</button>
        </div>
    </form>

    @pushOnce('scripts')
        <script>
            (function () {
                const form = document.getElementById('form-reembolso');
                if (! form) return;

                const csrf = form.querySelector('input[name=_token]').value;
                const error = form.querySelector('[data-error-totales]');
                let espera = null;

                const calcular = () => {
                    const refund = { items: {}, shipping: 0, adjustment_refund: 0, adjustment_fee: 0 };
                    form.querySelectorAll('[data-qty]').forEach(i => { refund.items[i.name.match(/\[items\]\[(\d+)\]/)[1]] = i.value || 0; });
                    form.querySelectorAll('[data-campo]').forEach(i => { refund[i.name.match(/\[(\w+)\]$/)[1]] = i.value || 0; });

                    fetch(@json(route('admin.ventas_asesor.pedidos.reembolso.totales', $pedido->id)), {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': csrf },
                        body: JSON.stringify({ refund }),
                    }).then(r => r.json().then(d => ({ ok: r.ok, d }))).then(({ ok, d }) => {
                        error.textContent = ok ? '' : (d.message || '');
                        if (ok) Object.keys(d).forEach(k => { const el = form.querySelector('[data-t="' + k + '"]'); if (el) el.textContent = d[k].formatted_price; });
                    }).catch(() => { error.textContent = @json(trans('ventasasesor::app.reembolso.error-totales')); });
                };

                form.addEventListener('input', () => { clearTimeout(espera); espera = setTimeout(calcular, 300); });
                form.addEventListener('submit', e => {
                    if (! window.confirm(@json(trans('ventasasesor::app.reembolso.confirmar-pregunta')))) { e.preventDefault(); return; }
                    form.querySelector('[data-confirmar-reembolso]').disabled = true;
                });
                calcular();
            })();
        </script>
    @endPushOnce
</x-admin::layouts>
