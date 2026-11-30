@php
    $moneda = $pedido->order_currency_code;
    $etiquetaEstado = trans('admin::app.sales.orders.index.datagrid.'.str_replace('_', '-', $pedido->status));
    $clasePago = ['devuelto' => 'label-closed', 'pagado' => 'label-completed', 'parcial' => 'label-processing', 'pendiente' => 'label-pending', 'revisar' => 'label-closed'][$estado_pago] ?? 'label-info';
    $claseDespacho = ['despachado' => 'label-completed', 'parcial' => 'label-processing', 'pendiente' => 'label-pending'][$estado_despacho] ?? 'label-info';
    $titulo = trans('ventasasesor::app.pedidos.detalle.title', ['numero' => $pedido->increment_id]);
@endphp

<x-admin::layouts>
    <x-slot:title>
        {{ $titulo }}
    </x-slot>

    <!-- Cabecera -->
    <div class="flex items-center justify-between gap-4 max-sm:flex-wrap">
        <div class="flex flex-wrap items-center gap-2.5" data-refrescable="cabecera">
            <p class="text-xl font-bold text-gray-800 dark:text-white">{{ $titulo }}</p>

            <span class="label-{{ $pedido->status }}">{{ $etiquetaEstado }}</span>
            <span class="{{ $clasePago }}">@lang('ventasasesor::app.pedidos.columnas.pago'): @lang('ventasasesor::app.pedidos.pago.'.$estado_pago)</span>
            <span class="{{ $claseDespacho }}">@lang('ventasasesor::app.pedidos.despacho.'.$estado_despacho)</span>
        </div>

        <a href="{{ $volver }}" class="transparent-button border-2 border-gray-200 dark:border-gray-800">
            ← @lang('ventasasesor::app.pedidos.detalle.volver')
        </a>
    </div>

    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">{{ core()->formatDate($pedido->created_at, 'd/m/Y H:i') }}</p>

    <div class="mt-3.5 flex gap-2.5 max-xl:flex-wrap">
        <!-- Productos y totales -->
        <div class="flex flex-1 flex-col gap-2 max-xl:flex-auto">
            <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900" data-refrescable="productos">
                <p class="mb-3 text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.pedidos.detalle.productos')</p>

                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b text-xs uppercase text-gray-600 dark:border-gray-800 dark:text-gray-300">
                            <tr>
                                <th class="py-2 pr-2">@lang('ventasasesor::app.pedidos.detalle.producto') / @lang('ventasasesor::app.pedidos.detalle.talla')</th>
                                <th class="px-2 py-2 text-right">@lang('ventasasesor::app.pedidos.detalle.cantidad')</th>
                                <th class="px-2 py-2 text-right">@lang('ventasasesor::app.pedidos.detalle.enviadas')</th>
                                <th class="px-2 py-2 text-right">@lang('ventasasesor::app.pedidos.detalle.precio')</th>
                                <th class="py-2 pl-2 text-right">@lang('ventasasesor::app.pedidos.detalle.total')</th>
                            </tr>
                        </thead>

                        <tbody>
                            {{-- Un bloque por producto (linea x color) con una fila por talla. --}}
                            @foreach ($productos as $producto)
                                <tr class="bg-gray-50 dark:bg-gray-950" data-pedido-producto="{{ $producto['producto_id'] }}">
                                    <td colspan="5" class="px-2 py-2">
                                        <p class="font-semibold text-gray-800 dark:text-white">{{ $producto['nombre'] }}</p>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.pedidos.detalle.sku'): {{ $producto['sku'] }}</p>
                                    </td>
                                </tr>

                                @foreach ($producto['filas'] as $fila)
                                    <tr class="border-b dark:border-gray-800">
                                        <td class="py-2 pl-4 pr-2 font-medium text-gray-800 dark:text-white">{{ $fila['talla'] }}</td>
                                        <td class="px-2 py-2 text-right text-gray-700 dark:text-gray-300">{{ $fila['qty_ordered'] }}</td>
                                        <td class="px-2 py-2 text-right text-gray-700 dark:text-gray-300">{{ $fila['qty_shipped'] }}</td>
                                        <td class="px-2 py-2 text-right text-gray-700 dark:text-gray-300">{{ \ByLopez\Logistica\Support\Moneda::formatear($fila['price']) }}</td>
                                        <td class="py-2 pl-2 text-right font-semibold text-gray-800 dark:text-white">{{ \ByLopez\Logistica\Support\Moneda::formatear($fila['total']) }}</td>
                                    </tr>
                                @endforeach
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <dl class="ml-auto mt-3 grid max-w-xs grid-cols-2 gap-x-4 gap-y-1 text-sm">
                    <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.pedidos.detalle.subtotal')</dt>
                    <dd class="text-right text-gray-800 dark:text-white">{{ \ByLopez\Logistica\Support\Moneda::formatear($pedido->sub_total) }}</dd>

                    <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.pedidos.detalle.envio')</dt>
                    <dd class="text-right text-gray-800 dark:text-white">{{ \ByLopez\Logistica\Support\Moneda::formatear($pedido->shipping_amount) }}</dd>

                    @if ((float) $pedido->discount_amount > 0)
                        <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.pedidos.detalle.descuento')</dt>
                        <dd class="text-right text-gray-800 dark:text-white">-{{ \ByLopez\Logistica\Support\Moneda::formatear($pedido->discount_amount) }}</dd>
                    @endif

                    <dt class="font-bold text-gray-800 dark:text-white">@lang('ventasasesor::app.pedidos.detalle.total')</dt>
                    <dd class="text-right font-bold text-gray-800 dark:text-white">{{ \ByLopez\Logistica\Support\Moneda::formatear($pedido->grand_total) }}</dd>

                    @if ($saldo > 0 && $estado_pago !== 'no_aplica')
                        <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.pedidos.detalle.saldo')</dt>
                        <dd class="text-right font-semibold text-yellow-700 dark:text-yellow-300">{{ \ByLopez\Logistica\Support\Moneda::formatear($saldo) }}</dd>
                    @endif
                </dl>
            </div>

            {{-- Despacho V1: envio y guia. El numero/tracking es el DATO del envio; el PDF es el documento (aparte). --}}
            @php
                $envioGuia = (object) [
                    'id' => $pedido->id, 'increment_id' => $pedido->increment_id, 'status' => $pedido->status, 'estado_despacho' => $estado_despacho,
                    'shipping_method' => $pedido->shipping_method, 'guias' => $guias, 'factura' => $factura ?? null,
                ];
            @endphp

            <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900" data-bloque-envio data-refrescable="envio">
                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <p class="text-base font-semibold text-gray-800 dark:text-white">@lang('logistica::app.despachos.modal.guias')</p>

                    @include('ventasasesor::admin.pedidos.acciones-envio', ['pedido' => $envioGuia])
                </div>

                @forelse ($guias as $g)
                    <div class="mb-2 grid gap-0.5 rounded-lg border p-3 text-sm dark:border-gray-800" data-guia="{{ $g['id'] }}">
                        <p class="font-bold text-gray-800 dark:text-white">{{ $g['transportadora'] }} &middot; {{ $g['numero_guia'] }}</p>

                        @if ($g['tracking'])
                            <p class="text-xs text-gray-600 dark:text-gray-300">
                                @lang('logistica::app.despachos.modal.tracking-l'):
                                @if ($g['tracking_es_url'])
                                    <a href="{{ $g['tracking'] }}" target="_blank" rel="noopener noreferrer" class="text-blue-600 hover:underline">{{ $g['tracking'] }}</a>
                                @else
                                    {{ $g['tracking'] }}
                                @endif
                            </p>
                        @endif

                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            @lang('logistica::app.despachos.modal.registrada', ['nombre' => $g['registrada_por'], 'fecha' => \Illuminate\Support\Str::of($g['registrada_en'])->substr(0, 16)])
                            &middot;
                            @if ($g['tiene_pdf'])
                                @lang('logistica::app.despachos.modal.pdf-l'): @lang('logistica::app.despachos.modal.version', ['n' => $g['archivo_version']])
                            @else
                                @lang('logistica::app.despachos.modal.sin-pdf')
                            @endif
                        </p>
                    </div>
                @empty
                    <p class="text-sm text-gray-600 dark:text-gray-300">@lang('logistica::app.despachos.modal.sin-guias')</p>
                @endforelse
            </div>

            @if ($puedeDespachar || $puedeVerEnvio)
                @include('logistica::admin.despachos.componente')
            @endif

            {{-- Mensaje de WhatsApp del pedido (mismo contrato y componente que Despachos y Entregas). --}}
            @include('logistica::admin.mensajes.whatsapp', [
                'urlOpciones' => route('admin.ventas_asesor.pedidos.mensajes.opciones', ['pedido' => '__ID__']),
                'urlMensaje' => route('admin.ventas_asesor.pedidos.mensajes.mensaje', ['pedido' => '__ID__', 'clave' => '__CLAVE__']),
            ])

            @if ($verCartera && $cartera !== null)
                {{-- PAG-C: todas las cifras salen de CarteraConsultaService; aqui no se calcula nada. --}}
                <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900" data-bloque-cartera>
                    <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                        <p class="text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.cartera.bloque.titulo')</p>

                        @if ($puedeRegistrarPago && $cartera->enCartera && ! $cartera->requiereRevision && $cartera->saldo > 0)
                            <v-registrar-pago
                                :saldo="{{ $cartera->saldo }}"
                                saldo-formateado="{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->saldo) }}"
                                :medios='@json($mediosCobro)'
                                :plataformas='@json($plataformasTransferencia)'
                                url="{{ route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $pedido->id]) }}"
                                :textos='@json(trans('ventasasesor::app.cartera'))'
                            ></v-registrar-pago>
                        @endif
                    </div>

                    @if (! $cartera->enCartera)
                        <p class="text-sm text-gray-600 dark:text-gray-300" data-cartera-fuera="{{ $cartera->motivoFuera }}">
                            {{ $cartera->motivoFuera === \ByLopez\VentasAsesor\DataObjects\SaldoPedido::FUERA_CARTERA_INACTIVA
                                ? trans('ventasasesor::app.cartera.bloque.inactiva')
                                : trans('ventasasesor::app.cartera.bloque.fuera') }}
                        </p>
                    @else
                        {{-- C5: el numero protagonista es SIEMPRE lo que realmente falta por cobrar (el total original es dato secundario, abajo),
                             para que nadie vuelva a cobrar mercancia que Bodega ya recibio devuelta. Un saldo a favor NUNCA se muestra como deuda negativa. --}}
                        <div class="mb-3" data-cartera-protagonista>
                            <p class="mb-1 text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.cartera.bloque.saldo-real')</p>
                            <p class="text-3xl font-bold leading-tight {{ $cartera->saldo > 0 ? 'text-gray-900 dark:text-white' : 'text-green-700 dark:text-green-400' }}" data-cartera-saldo-real>{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->saldo) }}</p>
                            <p class="mt-1 text-sm font-medium {{ $cartera->saldo > 0 ? 'text-yellow-700 dark:text-yellow-300' : ($cartera->saldoAFavor > 0 ? 'text-blue-700 dark:text-blue-300' : 'text-green-700 dark:text-green-400') }}" data-cartera-estado-humano>
                                @if ($cartera->saldo > 0)
                                    @lang('ventasasesor::app.cartera.bloque.estado-pendiente', ['monto' => \ByLopez\Logistica\Support\Moneda::formatear($cartera->saldo)])
                                @elseif ($cartera->saldoAFavor > 0)
                                    @lang('ventasasesor::app.cartera.bloque.estado-a-favor', ['monto' => \ByLopez\Logistica\Support\Moneda::formatear($cartera->saldoAFavor)])
                                @elseif ($cartera->devolucionTotal() && (float) $cartera->aplicadoTotal <= 0)
                                    @lang('ventasasesor::app.cartera.bloque.estado-devuelto')
                                @else
                                    @lang('ventasasesor::app.cartera.bloque.estado-pagado')
                                @endif
                            </p>
                            <p class="mt-1 text-xs text-gray-600 dark:text-gray-300">
                                @lang('ventasasesor::app.cartera.bloque.pagado'): {{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->aplicadoTotal) }}
                                @if ($cartera->devuelto > 0)
                                    &middot; <span data-cartera-devoluciones>@lang('ventasasesor::app.cartera.bloque.devoluciones'): −{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->devuelto) }}</span>
                                @endif
                            </p>
                            @if ($cartera->devuelto > 0)
                                <p class="mt-1 text-xs text-gray-500 dark:text-gray-400" data-cartera-secundario>
                                    @lang('ventasasesor::app.cartera.bloque.total-original'): {{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->total) }}
                                    &middot; @lang('ventasasesor::app.cartera.bloque.mercancia-devuelta', ['n' => $cartera->unidadesDevueltas, 'monto' => \ByLopez\Logistica\Support\Moneda::formatear($cartera->devuelto)])
                                </p>
                                @if ($cartera->saldoAFavor > 0)
                                    <p class="mt-1 text-xs text-blue-700 dark:text-blue-300" data-cartera-a-favor>@lang('ventasasesor::app.cartera.bloque.a-favor-nota', ['monto' => \ByLopez\Logistica\Support\Moneda::formatear($cartera->saldoAFavor)])</p>
                                @endif
                                @if ($cartera->devolucionTotal())
                                    <p class="mt-1 text-xs font-semibold text-gray-700 dark:text-gray-200" data-cartera-devolucion-total>@lang('ventasasesor::app.cartera.bloque.devolucion-total-nota')</p>
                                @endif
                            @endif
                        </div>

                        <dl class="grid grid-cols-2 gap-x-4 gap-y-1 text-sm sm:grid-cols-5">
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang($cartera->devuelto > 0 ? 'ventasasesor::app.cartera.bloque.total-original' : 'ventasasesor::app.cartera.bloque.total')</dt>
                                <dd class="font-semibold text-gray-800 dark:text-white">{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->total) }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.cartera.bloque.aplicado')</dt>
                                <dd class="font-semibold text-gray-800 dark:text-white" data-cartera-aplicado>{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->aplicadoTotal) }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.cartera.bloque.sin-revisar')</dt>
                                <dd class="font-semibold {{ $cartera->sinRevisar > 0 ? 'text-yellow-700 dark:text-yellow-300' : 'text-gray-800 dark:text-white' }}" data-cartera-sin-revisar>{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->sinRevisar) }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.cartera.bloque.verificado')</dt>
                                <dd class="font-semibold {{ $cartera->verificado > 0 ? 'text-green-700 dark:text-green-400' : 'text-gray-800 dark:text-white' }}" data-cartera-verificado>{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->verificado) }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.cartera.bloque.saldo')</dt>
                                <dd class="font-bold text-gray-900 dark:text-white" data-cartera-saldo>{{ \ByLopez\Logistica\Support\Moneda::formatear($cartera->saldo) }}</dd>
                            </div>
                        </dl>

                        @if ($cartera->sinRevisar > 0)
                            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.cartera.bloque.nota-sin-revisar')</p>
                        @endif

                        @if ($cartera->requiereRevision)
                            <p class="mt-2 text-sm font-medium text-red-600 dark:text-red-400">@lang('ventasasesor::app.cartera.bloque.revision')</p>
                        @elseif ($cartera->saldo <= 0)
                            <p class="mt-2 text-sm text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.cartera.bloque.sin-saldo')</p>
                        @endif
                    @endif

                    {{-- Pagos registrados de este pedido: como se pago (medio y plataforma), referencia, estado y comprobante.
                         La miniatura y «Ver comprobante» abren el archivo en otra pestaña. Solo lectura. --}}
                    @if (! empty($pagosPedido))
                        @php
                            $tonosPago = [
                                'sin_revisar' => 'background:rgba(234,179,8,.15);color:#a16207',
                                'confirmado' => 'background:rgba(34,197,94,.15);color:#15803d',
                                'rechazado' => 'background:rgba(239,68,68,.15);color:#b91c1c',
                                'reversado' => 'background:rgba(148,163,184,.2);color:#475569',
                            ];
                        @endphp
                        <div class="mt-4 border-t pt-3 dark:border-gray-800" data-pagos-pedido>
                            <p class="mb-2 text-sm font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.cartera.bloque.pagos-titulo', ['n' => count($pagosPedido)])</p>

                            <ul style="display:flex;flex-direction:column;gap:10px;list-style:none;margin:0;padding:0">
                                @foreach ($pagosPedido as $pagoPedido)
                                    @php
                                        $imagenPago = collect($pagoPedido['comprobantes'])->firstWhere('es_imagen', true);
                                    @endphp
                                    <li style="display:flex;gap:12px;align-items:flex-start;padding:10px;border:1px solid rgba(148,163,184,.35);border-radius:8px" data-pago-pedido="{{ $pagoPedido['id'] }}">
                                        @if ($imagenPago)
                                            <a href="{{ $imagenPago['url_ver'] }}" target="_blank" rel="noopener" style="flex:0 0 auto" title="@lang('ventasasesor::app.cartera.bloque.pagos-ver-comprobante')" data-pago-miniatura>
                                                <img src="{{ $imagenPago['url_ver'] }}" alt="@lang('ventasasesor::app.cartera.bloque.pagos-ver-comprobante')" loading="lazy" style="display:block;width:56px;height:72px;object-fit:cover;border-radius:6px;border:1px solid rgba(148,163,184,.5);background:#f8fafc">
                                            </a>
                                        @endif

                                        <div style="flex:1 1 auto;min-width:0">
                                            <div style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:4px 8px">
                                                <span class="text-base font-semibold text-gray-900 dark:text-white">{{ \ByLopez\Logistica\Support\Moneda::formatear($pagoPedido['aplicado'] > 0 ? $pagoPedido['aplicado'] : $pagoPedido['monto']) }}</span>
                                                <span style="display:inline-block;padding:2px 8px;border-radius:999px;font-size:12px;font-weight:600;{{ $tonosPago[$pagoPedido['estado']] ?? $tonosPago['reversado'] }}" data-pago-estado="{{ $pagoPedido['estado'] }}">@lang('ventasasesor::app.cartera.pagos.estado-'.$pagoPedido['estado'])</span>
                                            </div>

                                            <p class="text-sm font-medium text-gray-700 dark:text-gray-200" data-pago-medio>{{ $pagoPedido['medio'] }}</p>

                                            <p class="text-xs text-gray-600 dark:text-gray-300" style="overflow-wrap:anywhere">
                                                @lang('ventasasesor::app.cartera.bloque.pagos-fecha', ['fecha' => core()->formatDate($pagoPedido['fecha_pago'], 'd/m/Y')])
                                                &middot;
                                                @if ($pagoPedido['referencia'])
                                                    @lang('ventasasesor::app.cartera.bloque.pagos-referencia', ['referencia' => $pagoPedido['referencia']])
                                                @else
                                                    @lang('ventasasesor::app.cartera.bloque.pagos-sin-referencia')
                                                @endif
                                            </p>

                                            @if ($pagoPedido['aplicado'] <= 0)
                                                <p class="text-xs font-medium text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.cartera.bloque.pagos-anulado')</p>
                                            @elseif (abs($pagoPedido['monto'] - $pagoPedido['aplicado']) >= 0.01)
                                                <p class="text-xs text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.cartera.bloque.pagos-parcial', ['monto' => \ByLopez\Logistica\Support\Moneda::formatear($pagoPedido['monto']), 'aplicado' => \ByLopez\Logistica\Support\Moneda::formatear($pagoPedido['aplicado'])])</p>
                                            @endif

                                            <p class="text-xs text-gray-500 dark:text-gray-400">
                                                @lang('ventasasesor::app.cartera.bloque.pagos-registrado', ['quien' => $pagoPedido['registrado_por'] ?: '—', 'cuando' => core()->formatDate($pagoPedido['registrado_en'], 'd/m/Y h:i A')])
                                            </p>

                                            <div style="display:flex;flex-wrap:wrap;gap:4px 14px;margin-top:4px">
                                                @foreach ($pagoPedido['comprobantes'] as $comprobantePago)
                                                    @if ($comprobantePago['es_imagen'] || $comprobantePago['es_pdf'])
                                                        <a href="{{ $comprobantePago['url_ver'] }}" target="_blank" rel="noopener" class="text-xs font-semibold text-blue-600 hover:underline" data-pago-comprobante>@lang('ventasasesor::app.cartera.bloque.pagos-ver-comprobante')@if (count($pagoPedido['comprobantes']) > 1) {{ $loop->iteration }}@endif</a>
                                                    @else
                                                        <a href="{{ $comprobantePago['url_descargar'] }}" class="text-xs font-semibold text-blue-600 hover:underline" data-pago-comprobante>@lang('ventasasesor::app.cartera.bloque.pagos-descargar')</a>
                                                    @endif
                                                @endforeach
                                                <a href="{{ $pagoPedido['url_detalle'] }}" class="text-xs font-semibold text-blue-600 hover:underline" data-pago-detalle>@lang('ventasasesor::app.cartera.bloque.pagos-ver-detalle', ['id' => $pagoPedido['id']])</a>
                                            </div>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endif
                </div>
            @endif

            {{-- D10 V1: saldo a favor de ESTE pedido (origen) y credito recibido de otros pedidos (destino). Solo con permiso de ver credito. --}}
            @if (! empty($creditoPedido))
                @push('styles')
                    @include('ventasasesor::admin.cartera.estilos')
                @endpush
                @include('ventasasesor::admin.cartera.credito', $creditoPedido + [
                    'modo' => 'pedido',
                    'dinero' => fn ($valor) => \ByLopez\Logistica\Support\Moneda::formatear((float) $valor),
                ])
            @endif

            @if ($verCartera && $caja !== null && ($caja['aplica'] || $caja['historico_sin_vinculo'] > 0))
                {{-- C6: ¿dónde está el dinero? Complementa a Cartera (¿el cliente debe?); no la reemplaza ni cambia el saldo. --}}
                <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900" data-bloque-caja>
                    <p class="mb-2 text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.caja.titulo')</p>

                    @if ($caja['aplica'])
                        @php($quien = collect($caja['guias'])->pluck('transportadora')->filter()->unique()->implode(', '))
                        <dl class="grid grid-cols-2 gap-x-4 gap-y-3 text-sm max-sm:grid-cols-1">
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.caja.cliente-pago')</dt>
                                <dd class="font-semibold text-gray-800 dark:text-white" data-caja-cobrado>{{ \ByLopez\Logistica\Support\Moneda::formatear($caja['cobrado']) }}</dd>
                                <dd class="text-xs text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.caja.a') {{ $quien }} &middot; {{ collect($caja['guias'])->pluck('guia')->filter()->implode(', ') }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.caja.en-custodia', ['transportadora' => $quien])</dt>
                                <dd class="font-semibold {{ $caja['en_custodia'] > 0 ? 'text-yellow-700 dark:text-yellow-300' : 'text-gray-800 dark:text-white' }}" data-caja-custodia>{{ \ByLopez\Logistica\Support\Moneda::formatear($caja['en_custodia']) }}</dd>
                            </div>
                            <div>
                                <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.caja.conciliado')</dt>
                                <dd class="font-semibold text-gray-800 dark:text-white" data-caja-conciliado>{{ \ByLopez\Logistica\Support\Moneda::formatear($caja['conciliado']) }}</dd>
                                @if ($caja['conciliado'] > 0)
                                    <dd class="text-xs text-gray-500 dark:text-gray-400">
                                        @lang('ventasasesor::app.caja.efectivo'): <span data-caja-efectivo>{{ \ByLopez\Logistica\Support\Moneda::formatear($caja['efectivo']) }}</span>
                                        &middot; @lang('ventasasesor::app.caja.compensado'): <span data-caja-compensado>{{ \ByLopez\Logistica\Support\Moneda::formatear($caja['compensado']) }}</span>
                                    </dd>
                                @endif
                            </div>
                            @if (! empty($caja['liquidaciones']))
                                <div>
                                    <dt class="text-gray-600 dark:text-gray-300">@lang('ventasasesor::app.caja.liquidacion')</dt>
                                    <dd class="font-semibold text-gray-800 dark:text-white">{{ implode(', ', $caja['liquidaciones']) }}</dd>
                                </div>
                            @endif
                        </dl>

                        @if ($caja['pendiente_transportador'] > 0)
                            <p class="mt-3 text-sm font-medium text-red-600 dark:text-red-400" data-caja-pendiente>
                                @lang('ventasasesor::app.caja.pendiente', ['transportadora' => $quien]): {{ \ByLopez\Logistica\Support\Moneda::formatear($caja['pendiente_transportador']) }}
                            </p>
                            <p class="text-xs text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.caja.pendiente-nota')</p>
                        @endif
                    @endif

                    @if ($caja['historico_sin_vinculo'] > 0)
                        <p class="mt-3 text-xs text-gray-500 dark:text-gray-400" data-caja-historico>@lang('ventasasesor::app.caja.historico', ['monto' => \ByLopez\Logistica\Support\Moneda::formatear($caja['historico_sin_vinculo'])])</p>
                    @endif
                </div>
            @endif
            <p class="text-xs text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.pedidos.detalle.solo-lectura')</p>
        </div>

        <!-- Cliente, entrega y propietario -->
        <div class="flex w-[360px] max-w-full flex-col gap-2 max-sm:w-full">
            <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900">
                <p class="mb-2 text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.pedidos.detalle.cliente')</p>

                <p class="font-medium text-gray-800 dark:text-white">{{ trim($pedido->customer_first_name.' '.$pedido->customer_last_name) }}</p>
                <p class="text-sm text-gray-600 dark:text-gray-300">{{ $envio?->phone ?: trans('ventasasesor::app.pedidos.sin-telefono') }}</p>

                @if ($pedido->customer_email)
                    <p class="text-sm text-gray-600 dark:text-gray-300">{{ $pedido->customer_email }}</p>
                @endif

                {{-- PAG-D: acceso contextual a la cartera del cliente (solo con alcance de cartera sobre este pedido). --}}
                @if ($verCartera && $pedido->customer_id)
                    <a
                        href="{{ route('admin.ventas_asesor.cartera.index', ['cliente' => $pedido->customer_id]) }}"
                        class="secondary-button mt-3"
                        data-ver-cartera-cliente
                    >
                        @lang('ventasasesor::app.cartera.cliente.ver-cartera-detalle')
                    </a>
                @endif
            </div>

            <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900">
                <p class="mb-2 text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.pedidos.detalle.entrega')</p>

                <p class="font-medium text-gray-800 dark:text-white">{{ $pedido->shipping_title ?: '—' }}</p>

                @if ($envio)
                    <p class="mt-1 text-sm text-gray-600 dark:text-gray-300">
                        {{ $envio->address }}<br>
                        {{ collect([$envio->city, $envio->state])->filter()->implode(', ') }}
                    </p>
                @endif

                @if ($metodo_pago)
                    <p class="mt-3 text-xs text-gray-500 dark:text-gray-400">@lang('ventasasesor::app.pedidos.detalle.metodo-pago')</p>
                    <p class="text-sm font-medium text-gray-800 dark:text-white">{{ $metodo_pago }}</p>
                @endif
            </div>

            @if ($verTodos)
                <div class="box-shadow rounded bg-white p-4 dark:bg-gray-900">
                    <p class="mb-2 text-base font-semibold text-gray-800 dark:text-white">@lang('ventasasesor::app.pedidos.detalle.propietario')</p>

                    <p class="font-medium text-gray-800 dark:text-white" data-propietario>{{ $pedido->propietario }}</p>
                </div>
            @endif
        </div>
    </div>

    @if ($verCartera && $puedeRegistrarPago)
        @include('ventasasesor::admin.cartera.registrar-pago')
    @endif
</x-admin::layouts>
