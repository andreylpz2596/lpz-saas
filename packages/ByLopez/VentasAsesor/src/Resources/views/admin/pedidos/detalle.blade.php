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
        {{-- Mascara monetaria visual compartida (<v-moneda>): el valor que se envia no cambia. --}}
        @include('corteconfeccion::admin.partials.moneda')

        @pushOnce('scripts')
            <script type="text/x-template" id="v-registrar-pago-template">
                <div>
                    <button type="button" class="primary-button" @click="abrir">
                        @{{ textos.bloque.registrar }}
                    </button>

                    <x-admin::modal ref="modalPago" @toggle="alCambiarModal" @close="alCambiarModal">
                        <x-slot:header>
                            <p class="text-lg font-bold text-gray-800 dark:text-white">@{{ textos.modal.titulo }}</p>
                        </x-slot>

                        <x-slot:content>
                            <div class="grid gap-3 text-sm">
                                <p class="rounded-lg bg-gray-100 px-3 py-2 dark:bg-gray-950">
                                    @{{ textos.modal['saldo-actual'] }}:
                                    <span class="font-bold">@{{ saldoFormateado }}</span>
                                </p>

                                <div v-if="! esCombinado">
                                    <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.monto }} *</label>
                                    {{-- Solo visual: se muestra «$ 51.000» y form.monto sigue siendo el texto crudo de siempre ("51000"). --}}
                                    <v-moneda
                                        class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                        :style="estiloMarca('unico', 'monto')"
                                        v-model="form.monto"
                                        :max-enteros="10"
                                    ></v-moneda>
                                    <p v-if="marca('unico', 'monto')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'monto') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-monto>@{{ marca('unico', 'monto') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                                </div>

                                <div>
                                    <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.medio }} *</label>
                                    <select
                                        class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                        v-model="form.medio_cobro"
                                    >
                                        <option v-for="m in medios" :key="m.codigo" :value="m.codigo">@{{ m.etiqueta }}</option>
                                        <option v-if="puedeCombinar" value="__combinado">@{{ textos.modal.combinado }}</option>
                                    </select>
                                </div>

                                <div v-if="esTransferencia">
                                    <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.plataforma }} *</label>
                                    <select
                                        class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                        :style="estiloMarca('unico', 'plataforma')"
                                        v-model="form.plataforma"
                                    >
                                        <option value="">@{{ textos.modal['plataforma-elegir'] }}</option>
                                        <option v-for="p in plataformas" :key="p.codigo" :value="p.codigo">@{{ p.etiqueta }}</option>
                                    </select>
                                    <p v-if="marca('unico', 'plataforma')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'plataforma') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-plataforma>@{{ marca('unico', 'plataforma') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                                </div>

                                <div v-if="esCombinado" class="grid gap-3">
                                    <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['combinado-ayuda'] }}</p>
                                    <p v-if="! esTactil" class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['pegar-ayuda-combinado'] }}</p>

                                    <div
                                        v-for="(parte, i) in partes"
                                        :key="i"
                                        class="grid gap-2 rounded-lg border p-3 dark:border-gray-800"
                                        :style="destino === i ? 'border-color:#2563eb;box-shadow:0 0 0 2px rgba(37,99,235,.25)' : ''"
                                    >
                                        <div class="flex items-center justify-between">
                                            <p class="text-xs font-semibold uppercase text-gray-500">@{{ textos.modal.parte.replace(':n', i + 1) }}</p>
                                            <button v-if="partes.length > 2" type="button" class="text-xs font-semibold text-red-600" @click="quitarParte(i)">@{{ textos.modal['quitar-parte'] }}</button>
                                        </div>
                                        <select class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" :style="estiloMarca(i, 'plataforma')" v-model="parte.plataforma">
                                            <option value="">@{{ textos.modal['plataforma-elegir'] }}</option>
                                            <option v-for="p in plataformas" :key="p.codigo" :value="p.codigo">@{{ p.etiqueta }}</option>
                                        </select>
                                        <v-moneda :placeholder="textos.modal.monto" class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" :style="estiloMarca(i, 'monto')" v-model="parte.monto" :max-enteros="10"></v-moneda>
                                        <input type="text" maxlength="100" :placeholder="textos.modal.referencia" class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" :style="estiloMarca(i, 'referencia')" v-model="parte.referencia" />
                                        <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.comprobante }}</label>
                                        <div class="flex flex-wrap items-center gap-2" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
                                            <label class="secondary-button relative cursor-pointer">
                                                @{{ textos.modal['comprobante-adjuntar'] }}
                                                <input type="file" :key="claveInput" :aria-label="textos.modal.comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" class="absolute inset-0 w-full cursor-pointer opacity-0" @change="elegirArchivo($event, i)" :disabled="enviando" />
                                            </label>
                                            <button v-if="puedePegarBoton" type="button" class="secondary-button" :disabled="enviando" @click="pegarDesdeBoton(i)">@{{ textos.modal['pegar-imagen'] }}</button>
                                            <button v-if="! esTactil" type="button" class="secondary-button" :disabled="enviando" @click="destino = i">@{{ textos.modal['pegar-en-parte'] }}</button>
                                        </div>
                                        <p v-if="destino === i && ! esTactil" class="text-xs font-semibold text-blue-600">@{{ textos.modal['parte-elegida'] }}</p>
                                        <div v-if="parte.comprobante" class="flex items-center gap-3" style="display:flex;align-items:center;gap:12px">
                                            <img v-if="vistas[i]" :src="vistas[i]" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid #d1d5db" />
                                            <span v-else class="text-xs font-semibold text-gray-500" style="display:inline-block;width:64px;text-align:center;border:1px solid #d1d5db;border-radius:6px;padding:20px 0">PDF</span>
                                            <div class="grid gap-1" style="display:grid;gap:4px">
                                                <p class="break-all text-xs text-gray-500">@{{ parte.comprobante.name }} · @{{ tamanoLegible(parte.comprobante.size) }}</p>
                                                <button type="button" class="text-xs font-semibold text-red-600" :disabled="enviando" @click="quitarComprobante(i)">@{{ textos.modal['quitar-comprobante'] }}</button>
                                            </div>
                                        </div>
                                        <div v-if="lecturas[i]" style="display:grid;gap:4px">
                                            <p v-if="lecturas[i].cargando" class="text-xs font-semibold text-blue-600">@{{ textos.modal.leyendo }}</p>
                                            <template v-else>
                                                <p v-if="lecturas[i].completados.length" class="text-xs font-semibold" style="color:#15803d">@{{ textos.modal['lectura-completado'].replace(':campos', lecturas[i].completados.join(', ')) }}</p>
                                                <p v-if="lecturas[i].mensaje" class="text-xs text-gray-500 dark:text-gray-400">@{{ lecturas[i].mensaje }}</p>
                                                <p v-for="(a, n) in lecturas[i].advertencias" :key="'a' + n" class="text-xs" style="color:#b45309">@{{ a }}</p>
                                                <p v-for="d in lecturas[i].duplicados" :key="d.pago_id" class="text-xs font-semibold text-red-600">@{{ textos.modal['lectura-duplicado'].replace(':id', d.pago_id).replace(':fecha', d.fecha).replace(':monto', d.monto).replace(':estado', d.estado) }}</p>
                                                <button type="button" class="text-xs font-semibold text-blue-600" style="text-align:left" :disabled="enviando" @click="leerComprobante(i)">@{{ textos.modal['volver-leer'] }}</button>
                                            </template>
                                        </div>
                                        <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['comprobante-ayuda'] }}</p>
                                    </div>

                                    <button v-if="partes.length < 6" type="button" class="secondary-button" @click="agregarParte">@{{ textos.modal['agregar-parte'] }}</button>

                                    <div class="rounded-lg bg-gray-100 px-3 py-2 text-xs dark:bg-gray-950">
                                        <p>@{{ textos.modal.suma }}: <span class="font-bold">@{{ sumaPartes }}</span></p>
                                        <p>@{{ textos.modal.falta }}: <span class="font-bold" :class="faltaPartes < 0 ? 'text-red-600' : ''">@{{ faltaPartes }}</span></p>
                                    </div>
                                </div>
                                <div>
                                    <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.fecha }} *</label>
                                    <input
                                        type="date"
                                        :max="hoy"
                                        class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                        :style="estiloMarca('unico', 'fecha_pago')"
                                        v-model="form.fecha_pago"
                                    />
                                    <p v-if="marca('unico', 'fecha_pago')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'fecha_pago') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-fecha-pago>@{{ marca('unico', 'fecha_pago') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                                </div>

                                <div v-if="! esCombinado && politica !== 'no_aplica'">
                                    <label class="text-gray-600 dark:text-gray-300">
                                        @{{ textos.modal.referencia }}
                                        <span v-if="politica === 'requerida' && ! esTransferencia">*</span>
                                        <span v-else class="text-xs">(@{{ textos.modal.opcional }})</span>
                                    </label>
                                    <input
                                        type="text"
                                        maxlength="100"
                                        class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                        :style="estiloMarca('unico', 'referencia')"
                                        v-model="form.referencia"
                                    />
                                    <p v-if="marca('unico', 'referencia')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'referencia') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-referencia>@{{ marca('unico', 'referencia') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                                </div>

                                <div v-if="esTransferencia" class="grid gap-2">
                                    <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.comprobante }}</label>
                                    <div class="flex flex-wrap items-center gap-2" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
                                        <label class="secondary-button relative cursor-pointer">
                                            @{{ textos.modal['comprobante-adjuntar'] }}
                                            <input type="file" :key="claveInput" :aria-label="textos.modal.comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" class="absolute inset-0 w-full cursor-pointer opacity-0" @change="elegirArchivo($event, 'unico')" :disabled="enviando" />
                                        </label>
                                        <button v-if="puedePegarBoton" type="button" class="secondary-button" :disabled="enviando" @click="pegarDesdeBoton('unico')">@{{ textos.modal['pegar-imagen'] }}</button>
                                    </div>
                                    <div v-if="comprobante" class="flex items-center gap-3" style="display:flex;align-items:center;gap:12px">
                                        <img v-if="vistas.unico" :src="vistas.unico" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid #d1d5db" />
                                        <span v-else class="text-xs font-semibold text-gray-500" style="display:inline-block;width:64px;text-align:center;border:1px solid #d1d5db;border-radius:6px;padding:20px 0">PDF</span>
                                        <div class="grid gap-1" style="display:grid;gap:4px">
                                            <p class="break-all text-xs text-gray-500">@{{ comprobante.name }} · @{{ tamanoLegible(comprobante.size) }}</p>
                                            <button type="button" class="text-xs font-semibold text-red-600" :disabled="enviando" @click="quitarComprobante('unico')">@{{ textos.modal['quitar-comprobante'] }}</button>
                                        </div>
                                    </div>
                                    <div v-if="lecturas.unico" style="display:grid;gap:4px">
                                        <p v-if="lecturas.unico.cargando" class="text-xs font-semibold text-blue-600">@{{ textos.modal.leyendo }}</p>
                                        <template v-else>
                                            <p v-if="lecturas.unico.completados.length" class="text-xs font-semibold" style="color:#15803d">@{{ textos.modal['lectura-completado'].replace(':campos', lecturas.unico.completados.join(', ')) }}</p>
                                            <p v-if="lecturas.unico.mensaje" class="text-xs text-gray-500 dark:text-gray-400">@{{ lecturas.unico.mensaje }}</p>
                                            <p v-for="(a, n) in lecturas.unico.advertencias" :key="'a' + n" class="text-xs" style="color:#b45309">@{{ a }}</p>
                                            <p v-for="d in lecturas.unico.duplicados" :key="d.pago_id" class="text-xs font-semibold text-red-600">@{{ textos.modal['lectura-duplicado'].replace(':id', d.pago_id).replace(':fecha', d.fecha).replace(':monto', d.monto).replace(':estado', d.estado) }}</p>
                                            <button type="button" class="text-xs font-semibold text-blue-600" style="text-align:left" :disabled="enviando" @click="leerComprobante('unico')">@{{ textos.modal['volver-leer'] }}</button>
                                        </template>
                                    </div>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['comprobante-ayuda'] }}</p>
                                    <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['lectura-ayuda'] }}</p>
                                    <p v-if="! esTactil" class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['pegar-ayuda'] }}</p>
                                </div>
                                <div>
                                    <label class="text-gray-600 dark:text-gray-300">
                                        @{{ textos.modal.observacion }}
                                        <span class="text-xs">(@{{ textos.modal.opcional }})</span>
                                    </label>
                                    <textarea
                                        rows="2"
                                        maxlength="1000"
                                        class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                        v-model="form.observacion"
                                    ></textarea>
                                </div>

                                <p v-if="error" class="text-sm font-medium text-red-600 dark:text-red-400">@{{ error }}</p>
                            </div>
                        </x-slot:content>

                        <x-slot:footer>
                            <button type="button" class="transparent-button" :disabled="enviando" @click="$refs.modalPago.close()">
                                @{{ textos.modal.cancelar }}
                            </button>

                            <button type="button" class="primary-button" :disabled="enviando" @click="registrar">
                                @{{ enviando ? textos.modal.registrando : textos.modal.guardar }}
                            </button>
                        </x-slot:footer>
                    </x-admin::modal>
                </div>
            </script>

            <script type="module">
                app.component('v-registrar-pago', {
                    template: '#v-registrar-pago-template',

                    props: ['saldo', 'saldoFormateado', 'medios', 'plataformas', 'url', 'textos'],

                    data() {
                        return {
                            form: {},
                            comprobante: null,
                            partes: [],
                            // Vistas previas (URL temporales) por destino: 'unico' o el indice de la parte. Se liberan al quitar, reemplazar y cerrar.
                            vistas: {},
                            // Lectura asistida del comprobante por destino ('unico' o indice de parte): { cargando, mensaje, completados, advertencias, duplicados }.
                            lecturas: {},
                            claveInput: 0,
                            // Pago combinado: parte elegida explicitamente para recibir el pegado (null = ninguna).
                            destino: null,
                            // Solo ayuda de interfaz: el servidor valida tipo y tamano de nuevo.
                            tiposPermitidos: ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
                            maxBytes: 10 * 1024 * 1024,
                            puedePegarBoton: !! (navigator.clipboard && typeof navigator.clipboard.read === 'function' && window.isSecureContext),
                            esTactil: !! (window.matchMedia && window.matchMedia('(hover: none)').matches),
                            hoy: new Date(new Date().getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10),
                            // Una clave por intento de registro: un reintento (doble clic, red) la reutiliza y el
                            // servidor no duplica el pago; se renueva al abrir de nuevo.
                            clave: null,
                            enviando: false,
                            error: null,
                        };
                    },

                    beforeUnmount() {
                        document.removeEventListener('paste', this.alPegar);
                        this.liberarVistas();
                    },

                    computed: {
                        // «Combinado» solo se ofrece si existe el medio transferencia y hay plataformas configuradas.
                        puedeCombinar() {
                            return this.medios.some(m => m.plataforma) && this.plataformas.length > 0;
                        },

                        esCombinado() {
                            return this.form.medio_cobro === '__combinado';
                        },

                        esTransferencia() {
                            return !! (this.medios.find(m => m.codigo === this.form.medio_cobro) || {}).plataforma;
                        },

                        sumaPartes() {
                            return this.sumaNumerica().toLocaleString('es-CO', { maximumFractionDigits: 2 });
                        },

                        faltaPartes() {
                            return Math.round((this.saldo - this.sumaNumerica()) * 100) / 100;
                        },

                        politica() {
                            return (this.medios.find(m => m.codigo === this.form.medio_cobro) || {}).referencia || 'opcional';
                        },
                    },

                    methods: {
                        sumaNumerica() {
                            return this.partes.reduce((t, p) => t + (parseFloat(String(p.monto || '').trim()) || 0), 0);
                        },

                        agregarParte() {
                            this.partes.push({ plataforma: '', monto: '', referencia: '', comprobante: null });
                        },

                        quitarParte(i) {
                            this.liberarVista(i);
                            this.partes.splice(i, 1);
                            // Los indices cambian: se reubican las vistas y se pide elegir de nuevo la parte destino.
                            this.destino = null;
                            const previas = this.vistas;
                            const nuevas = {};
                            Object.keys(previas).forEach(k => {
                                if (k === 'unico') nuevas.unico = previas[k];
                                else if (Number(k) < i) nuevas[k] = previas[k];
                                else if (Number(k) > i) nuevas[Number(k) - 1] = previas[k];
                            });
                            this.vistas = nuevas;

                            const lecPrevias = this.lecturas;
                            const lecNuevas = {};
                            Object.keys(lecPrevias).forEach(k => {
                                if (k === 'unico') lecNuevas.unico = lecPrevias[k];
                                else if (Number(k) < i) lecNuevas[k] = lecPrevias[k];
                                else if (Number(k) > i) lecNuevas[Number(k) - 1] = lecPrevias[k];
                            });
                            this.lecturas = lecNuevas;
                        },

                        // ---- Comprobante: selector, pegado (Ctrl/Cmd+V) y boton «Pegar imagen» ----
                        // Todos terminan en fijarComprobante(), que deja un File en el mismo campo «comprobante» de siempre.

                        modalAbierta() {
                            return !! (this.$refs.modalPago && this.$refs.modalPago.isOpen);
                        },

                        tamanoLegible(bytes) {
                            return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
                        },

                        liberarVista(destino) {
                            if (this.vistas[destino]) {
                                URL.revokeObjectURL(this.vistas[destino]);
                                delete this.vistas[destino];
                            }
                        },

                        liberarVistas() {
                            Object.values(this.vistas).forEach(url => URL.revokeObjectURL(url));
                            this.vistas = {};
                        },

                        // Valida (solo ayuda visual: el servidor vuelve a validar) y deja el archivo en su destino.
                        fijarComprobante(destino, archivo) {
                            if (! archivo) {
                                return false;
                            }

                            if (! this.tiposPermitidos.includes(archivo.type)) {
                                this.error = this.textos.modal['archivo-tipo'];
                                return false;
                            }

                            if (archivo.size > this.maxBytes) {
                                this.error = this.textos.modal['archivo-tamano'];
                                return false;
                            }

                            this.liberarVista(destino);
                            if (destino === 'unico') this.comprobante = archivo;
                            else this.partes[destino].comprobante = archivo;
                            if (archivo.type.startsWith('image/')) this.vistas[destino] = URL.createObjectURL(archivo);
                            this.error = null;
                            this.leerComprobante(destino);

                            return true;
                        },

                        archivoDe(destino) {
                            return destino === 'unico' ? this.comprobante : (this.partes[destino] || {}).comprobante;
                        },

                        // Lectura asistida: manda el archivo al servidor SOLO para leerlo (no se guarda ni se registra nada) y propone los
                        // datos en el formulario. Todo queda editable; si no hay lector o falla, se completa a mano como siempre.
                        async leerComprobante(destino) {
                            const archivo = this.archivoDe(destino);

                            if (! archivo) {
                                return;
                            }

                            this.lecturas = { ...this.lecturas, [destino]: { cargando: true, mensaje: null, completados: [], advertencias: [], duplicados: [], campos: {} } };

                            const datos = new FormData();
                            datos.append('comprobante', archivo);

                            let respuesta = null;
                            let fallo = null;

                            try {
                                respuesta = (await this.$axios.post(this.url.replace(/\/$/, '') + '/leer-comprobante', datos, { timeout: 150000 })).data;
                            } catch (e) {
                                fallo = (e.response && e.response.data && e.response.data.mensaje) || this.textos.modal['lectura-fallo'];
                            }

                            // Si mientras tanto se quito o reemplazo el archivo, esta lectura ya no corresponde.
                            if (this.archivoDe(destino) !== archivo) {
                                return;
                            }

                            this.aplicarLectura(destino, respuesta, fallo);
                        },

                        aplicarLectura(destino, respuesta, fallo) {
                            const t = this.textos.modal;
                            const estado = { cargando: false, mensaje: fallo || (respuesta && respuesta.mensaje) || null, completados: [], advertencias: [], duplicados: [], campos: {} };
                            const objetivo = destino === 'unico' ? this.form : this.partes[destino];
                            // Semaforo por campo: 'ok' = se lleno desde el comprobante (verde); 'falla' = no se leyo o no coincide (rojo).
                            // Se guarda el valor del campo en ese momento: si la persona lo cambia, la marca desaparece (ya lo reviso).
                            const marcar = (campo, resultado) => {
                                const valor = campo === 'fecha_pago' ? this.form.fecha_pago : objetivo[campo];
                                estado.campos[campo] = { estado: resultado, valor: String(valor ?? '') };
                            };

                            if (respuesta && respuesta.estado === 'leida' && respuesta.lectura) {
                                const l = respuesta.lectura;
                                estado.advertencias = [...(l.advertencias || [])];
                                estado.duplicados = respuesta.posibles_duplicados || [];

                                if (l.monto) {
                                    const m = parseFloat(l.monto);

                                    if (destino === 'unico' && m > this.saldo) {
                                        estado.advertencias.push(t['lectura-monto-mayor'].replace(':monto', l.monto));
                                    } else if (m > 0) {
                                        objetivo.monto = String(l.monto);
                                        estado.completados.push(t.monto);
                                    }
                                }
                                marcar('monto', estado.completados.includes(t.monto) ? 'ok' : 'falla');

                                if (l.fecha) {
                                    if (! /^\d{4}-\d{2}-\d{2}$/.test(l.fecha) || l.fecha > this.hoy) {
                                        estado.advertencias.push(t['lectura-fecha-invalida'].replace(':fecha', l.fecha));
                                    } else if (destino === 'unico' || this.form.fecha_pago === this.hoy || this.form.fecha_pago === l.fecha) {
                                        this.form.fecha_pago = l.fecha;
                                        estado.completados.push(t.fecha);
                                    } else {
                                        estado.advertencias.push(t['lectura-fecha-distinta'].replace(':fecha', l.fecha));
                                    }
                                }
                                marcar('fecha_pago', estado.completados.includes(t.fecha) ? 'ok' : 'falla');

                                if (l.plataforma && this.plataformas.some(p => p.codigo === l.plataforma)) {
                                    objetivo.plataforma = l.plataforma;
                                    estado.completados.push(t.plataforma);
                                }
                                marcar('plataforma', estado.completados.includes(t.plataforma) ? 'ok' : 'falla');

                                const refLeida = l.referencia ? String(l.referencia).slice(0, 100) : '';

                                if (refLeida && ! String(objetivo.referencia || '').trim()) {
                                    objetivo.referencia = refLeida;
                                    estado.completados.push(t.referencia);
                                }
                                // Verde si quedo la del comprobante (o ya estaba escrita igual); rojo si no se leyo o la escrita no coincide.
                                marcar('referencia', refLeida && String(objetivo.referencia || '').trim() === refLeida ? 'ok' : 'falla');

                                if (! estado.completados.length && ! estado.mensaje) {
                                    estado.mensaje = t['lectura-sin-campos'];
                                }
                            } else if (respuesta && ['sin_datos', 'error'].includes(respuesta.estado)) {
                                // Se intento leer y no salio nada: todo en rojo para que se complete mirando la imagen.
                                // (Sin lector disponible o archivo no legible no se pinta nada: no hubo lectura.)
                                ['monto', 'fecha_pago', 'plataforma', 'referencia'].forEach(c => marcar(c, 'falla'));
                            }

                            this.lecturas = { ...this.lecturas, [destino]: estado };
                        },

                        // 'ok' | 'falla' | null para un campo. La fecha es una sola para todo el pago: vale la marca de cualquier lectura.
                        marca(destino, campo) {
                            const fuentes = campo === 'fecha_pago' ? Object.values(this.lecturas) : [this.lecturas[destino]];
                            const actual = String((campo === 'fecha_pago' ? this.form.fecha_pago : ((destino === 'unico' ? this.form : this.partes[destino]) || {})[campo]) ?? '');
                            const iguales = (a, b) => campo === 'monto' ? (parseFloat(a) || 0) === (parseFloat(b) || 0) : a.trim() === b.trim();
                            let resultado = null;

                            fuentes.forEach(l => {
                                const c = l && ! l.cargando && l.campos ? l.campos[campo] : null;

                                if (c && iguales(actual, c.valor) && resultado !== 'ok') {
                                    resultado = c.estado;
                                }
                            });

                            return resultado;
                        },

                        // Borde y fondo suaves (funcionan en claro y oscuro); estilos en linea porque el CSS del panel no trae estas utilidades.
                        estiloMarca(destino, campo) {
                            const m = this.marca(destino, campo);

                            return m === 'ok' ? 'border-color:#16a34a;background-color:rgba(22,163,74,.12);box-shadow:0 0 0 1px #16a34a'
                                : (m === 'falla' ? 'border-color:#dc2626;background-color:rgba(220,38,38,.10);box-shadow:0 0 0 1px #dc2626' : '');
                        },

                        quitarComprobante(destino) {
                            this.liberarVista(destino);
                            const { [destino]: _quitada, ...restantes } = this.lecturas;
                            this.lecturas = restantes;
                            if (destino === 'unico') this.comprobante = null;
                            else this.partes[destino].comprobante = null;
                            // El input se recrea para poder elegir de nuevo el mismo archivo.
                            this.claveInput += 1;
                        },

                        elegirArchivo(evento, destino) {
                            const archivo = evento.target.files[0] || null;

                            if (! archivo) {
                                this.quitarComprobante(destino);
                                return;
                            }

                            if (! this.fijarComprobante(destino, archivo)) {
                                evento.target.value = '';
                            }
                        },

                        // La imagen pegada llega como «image.png»: se renombra para que quien la descargue sepa que es un comprobante.
                        nombrar(archivo) {
                            if (! archivo.type.startsWith('image/')) {
                                return archivo;
                            }

                            const d = new Date();
                            const p = n => String(n).padStart(2, '0');
                            const ext = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }[archivo.type] || 'png';

                            return new File([archivo], 'comprobante-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds()) + '.' + ext, { type: archivo.type });
                        },

                        // Destino del pegado: pago normal = su unico campo (solo transferencias); combinado = SOLO la parte elegida explicitamente.
                        destinoDelPegado() {
                            if (this.esCombinado) {
                                return this.destino !== null && this.partes[this.destino] ? this.destino : null;
                            }

                            return this.esTransferencia ? 'unico' : false;
                        },

                        // Evento «paste» del documento: solo actua con la modal abierta y solo si el portapapeles trae un archivo.
                        // El texto pegado en Monto, Referencia u Observaciones sigue su camino normal.
                        alPegar(evento) {
                            if (! this.modalAbierta()) {
                                document.removeEventListener('paste', this.alPegar);
                                return;
                            }

                            const cb = evento.clipboardData;

                            if (! cb || this.enviando) {
                                return;
                            }

                            let archivos = Array.from(cb.files || []);
                            if (! archivos.length) {
                                archivos = Array.from(cb.items || []).filter(i => i.kind === 'file').map(i => i.getAsFile()).filter(Boolean);
                            }

                            const enCampo = !! (evento.target && evento.target.closest && evento.target.closest('input:not([type=file]), textarea, select, [contenteditable]'));

                            if (! archivos.length) {
                                // Texto o HTML sin imagen: dentro de un campo es un pegado normal; fuera de uno se avisa. Nunca se baja nada de una URL.
                                if (! enCampo) this.error = this.textos.modal['pegar-sin-imagen'];
                                return;
                            }

                            // Si trae texto ademas de la imagen y se esta escribiendo en un campo, gana el texto.
                            if (enCampo && cb.getData('text/plain')) {
                                return;
                            }

                            const destino = this.destinoDelPegado();
                            evento.preventDefault();

                            if (destino === false) {
                                this.error = this.textos.modal['pegar-solo-transferencia'];
                            } else if (destino === null) {
                                this.error = this.textos.modal['pegar-elegir-parte'];
                            } else {
                                this.fijarComprobante(destino, this.nombrar(archivos[0]));
                            }
                        },

                        // Boton «Pegar imagen»: lectura del portapapeles solo por clic del usuario (navigator.clipboard.read).
                        async pegarDesdeBoton(destino) {
                            if (destino !== 'unico') this.destino = destino;

                            try {
                                const items = await navigator.clipboard.read();

                                for (const item of items) {
                                    const tipo = item.types.find(t => this.tiposPermitidos.includes(t));

                                    if (tipo) {
                                        this.fijarComprobante(destino, this.nombrar(new File([await item.getType(tipo)], 'imagen', { type: tipo })));
                                        return;
                                    }
                                }

                                this.error = this.textos.modal['pegar-sin-imagen'];
                            } catch (e) {
                                this.error = e && e.name === 'NotAllowedError' ? this.textos.modal['pegar-sin-permiso'] : this.textos.modal['pegar-sin-imagen'];
                            }
                        },

                        // La modal se cerro (X, Cancelar o clic fuera): se sueltan el escuchador y las vistas previas.
                        alCambiarModal(e) {
                            if (e && e.isActive === false) {
                                document.removeEventListener('paste', this.alPegar);
                                this.liberarVistas();
                            }
                        },

                        abrir() {
                            this.liberarVistas();
                            this.lecturas = {};
                            this.destino = null;
                            document.removeEventListener('paste', this.alPegar);
                            document.addEventListener('paste', this.alPegar);
                            this.partes = [{ plataforma: '', monto: '', referencia: '', comprobante: null }, { plataforma: '', monto: '', referencia: '', comprobante: null }];
                            this.comprobante = null;
                            this.form = {
                                // Pago total por defecto (mas rapido); se puede editar para un pago parcial.
                                monto: String(this.saldo),
                                medio_cobro: this.medios.length ? this.medios[0].codigo : '',
                                fecha_pago: this.hoy,
                                plataforma: '',
                                referencia: '',
                                observacion: '',
                            };
                            this.clave = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('pago-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12));
                            this.error = null;
                            this.$refs.modalPago.open();
                        },

                        // Solo ayudas de interfaz: el servidor valida de nuevo todo con el saldo recalculado.
                        validar() {
                            if (this.esCombinado) {
                                if (this.partes.length < 2) {
                                    return this.textos.modal['combinado-minimo'];
                                }

                                for (const p of this.partes) {
                                    const texto = String(p.monto || '').trim();

                                    if (! /^\d{1,10}(\.\d{1,2})?$/.test(texto) || parseFloat(texto) <= 0) {
                                        return this.textos.modal['combinado-monto'];
                                    }

                                    if (! p.plataforma) {
                                        return this.textos.modal['plataforma-requerida'];
                                    }

                                    if (! String(p.referencia || '').trim() && ! p.comprobante) {
                                        return this.textos.modal['evidencia-requerida'];
                                    }
                                }

                                return this.sumaNumerica() > this.saldo + 0.000001 ? this.textos.modal['combinado-excede'] : null;
                            }

                            if (this.esTransferencia && ! this.form.plataforma) {
                                return this.textos.modal['plataforma-requerida'];
                            }

                            const monto = parseFloat(this.form.monto);

                            if (! /^\d{1,10}(\.\d{1,2})?$/.test(String(this.form.monto).trim()) || monto <= 0) {
                                return this.textos.modal.error;
                            }

                            if (monto > this.saldo) {
                                return this.textos.modal['monto-mayor'];
                            }

                            if (this.esTransferencia && ! String(this.form.referencia || '').trim() && ! this.comprobante) {
                                return this.textos.modal['evidencia-requerida'];
                            }
                            if (! this.esTransferencia && this.politica === 'requerida' && ! String(this.form.referencia || '').trim()) {
                                return this.textos.modal['referencia-requerida'];
                            }

                            return null;
                        },

                        registrar() {
                            if (this.enviando) {
                                return;
                            }

                            // Una lectura en curso va a completar campos: se espera a que termine para no registrar a medias.
                            if (Object.values(this.lecturas).some(l => l.cargando)) {
                                this.error = this.textos.modal['lectura-espera'];
                                return;
                            }

                            this.error = this.validar();

                            if (this.error) {
                                return;
                            }

                            this.enviando = true;

                            const carga = this.esCombinado
                                ? { partes: this.partes, fecha_pago: this.form.fecha_pago, observacion: this.form.observacion, idempotency_key: this.clave }
                                : { ...this.form, plataforma: this.esTransferencia ? this.form.plataforma : '', idempotency_key: this.clave };

                            const datos = new FormData();
                            Object.entries(carga).forEach(([clave, valor]) => {
                                if (clave === 'partes') {
                                    valor.forEach((parte, i) => Object.entries(parte).forEach(([campo, contenido]) => {
                                        if (contenido !== null && contenido !== undefined) datos.append('partes[' + i + '][' + campo + ']', contenido);
                                    }));
                                } else if (valor !== null && valor !== undefined) datos.append(clave, valor);
                            });
                            if (this.esTransferencia && this.comprobante) datos.append('comprobante', this.comprobante);
                            this.$axios.post(this.url, datos)
                                .then(respuesta => {
                                    const r = respuesta.data;
                                    const aviso = r.aviso_confirmacion;

                                    this.$emitter.emit('add-flash', {
                                        type: aviso ? 'warning' : 'success',
                                        message: r.duplicado ? this.textos.modal.duplicado
                                            : (aviso ? this.textos.modal['auto-no-confirmado'].replace(':motivo', aviso)
                                            : (r.confirmado ? this.textos.modal['exito-confirmado']
                                            : (r.combinado ? this.textos.modal['exito-combinado'] : this.textos.modal.exito))),
                                    });

                                    // Las cifras del bloque salen del servidor: se recarga en vez de recalcular aqui (con aviso, se deja leer antes).
                                    setTimeout(() => window.location.reload(), aviso ? 4000 : 0);
                                })
                                .catch(e => {
                                    const datos = (e.response && e.response.data) || {};
                                    const primero = datos.errors ? Object.values(datos.errors)[0][0] : null;

                                    this.error = datos.mensaje || primero || this.textos.modal.error;
                                    this.enviando = false;
                                });
                        },
                    },
                });
            </script>
        @endPushOnce
    @endif
</x-admin::layouts>
