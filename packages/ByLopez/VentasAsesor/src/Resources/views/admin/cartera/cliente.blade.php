@php
    use ByLopez\VentasAsesor\Support\Pedidos\EstadoPagoPedido;

    $dinero = fn (float|int|null $valor) => \ByLopez\Logistica\Support\Moneda::formatear((float) $valor);

    $tonoPago = ['pagado' => 'verde', 'parcial' => 'cian', 'pendiente' => 'amarillo', 'revisar' => 'indigo', 'no_aplica' => 'gris', 'devuelto' => 'gris'];
    $iconoPago = ['pagado' => 'check', 'parcial' => 'moneda', 'pendiente' => 'reloj', 'revisar' => 'alerta', 'no_aplica' => 'menos', 'devuelto' => 'menos'];

    $iconos = [
        'check' => '<polyline points="20 6 9 17 4 12"/>',
        'alerta' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
        'reloj' => '<circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/>',
        'moneda' => '<line x1="12" y1="2" x2="12" y2="22"/><path d="M17 6H9.5a3.5 3.5 0 0 0 0 7h5a3.5 3.5 0 0 1 0 7H6"/>',
        'menos' => '<line x1="6" y1="12" x2="18" y2="12"/>',
    ];

    $pill = fn (string $tono, string $texto, string $icono, string $extra = '') => '<span class="va-pill va-pill--'.$tono.' '.$extra.'"><svg viewBox="0 0 24 24" aria-hidden="true">'.($iconos[$icono] ?? '').'</svg><span>'.e($texto).'</span></span>';

    // Estado de pago del pedido (la misma regla de Mis ventas: EstadoPagoPedido::desdeCartera) y la señal de revision.
    $pillPago = function ($pedido) use ($pill, $tonoPago, $iconoPago): string {
        [$estado] = EstadoPagoPedido::desdeCartera($pedido);

        return $pill($tonoPago[$estado] ?? 'gris', trans('ventasasesor::app.pedidos.pago.'.$estado), $iconoPago[$estado] ?? 'menos');
    };

    $pillRevision = function ($pedido) use ($pill): string {
        if ($pedido->requiereRevision) {
            return $pill('indigo', trans('ventasasesor::app.cartera.cliente.requiere-revision'), 'alerta', 'va-pill--sm');
        }

        if (($pedido->sinRevisar ?? 0) > 0) {
            return $pill('amarillo', trans('ventasasesor::app.cartera.cliente.sin-revisar'), 'alerta', 'va-pill--sm');
        }

        return ($pedido->verificado ?? 0) > 0 ? $pill('verde', trans('ventasasesor::app.cartera.cliente.verificado'), 'check', 'va-pill--sm') : '';
    };

    // Solo se listan pedidos con saldo o en revision; los saldados se cuentan aparte.
    $pendientes = array_values(array_filter($cartera->pedidos, fn ($p) => ($p->saldo ?? 0) > 0 || $p->requiereRevision));
    $saldados = count($cartera->pedidos) - count($pendientes);

    $hayElegibles = $puedeAbonar && $cartera->carteraActiva && $elegibles !== [];

    // Pago de UN pedido desde la lista: misma regla que el boton del detalle (en Cartera, sin revision y con saldo).
    $cobrable = fn ($p) => ($puedeRegistrarPago ?? false) && $cartera->carteraActiva && $p->enCartera && ! $p->requiereRevision && ($p->saldo ?? 0) > 0;
    $hayCobrables = collect($pendientes)->contains(fn ($p) => $cobrable($p));
    // Para el bloque de cupo (que lista los mismos pedidos): saldo de Cartera por pedido.
    $pedidoCartera = collect($cartera->pedidos)->keyBy('orderId')->all();
    $datosPago = fn ($p) => json_encode([
        'saldo' => (float) $p->saldo,
        'saldoFormateado' => $dinero($p->saldo),
        'url' => route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $p->orderId]),
        'numero' => (string) $p->incrementId,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $urlPedido = fn (int $id) => route('admin.ventas_asesor.pedidos.index', ['pedido' => $id]);
    $urlCartera = route('admin.ventas_asesor.cartera.index', ['cliente' => $cliente['id']]);

    // Abono a varios pedidos (modo abono de <v-registrar-pago>). La lectura del comprobante va por la ruta de un pedido del
    // cliente (misma clave ACL que «registrar pago»); sin esa clave no se ofrece la lectura.
    $datosAbono = $hayElegibles ? [
        'elegibles' => $elegibles,
        'deuda' => (float) $deuda_elegible,
        'deudaFormateada' => $dinero($deuda_elegible),
        'url' => route('admin.ventas_asesor.cartera.abonos.store', ['cliente' => $cliente['id']]),
        'urlLectura' => ($puedeRegistrarPago ?? false) ? route('admin.ventas_asesor.pedidos.pagos.store', ['pedido' => $elegibles[0]['id']]) : '',
        'urlCartera' => $urlCartera,
        'clienteId' => (int) $cliente['id'],
    ] : null;
@endphp

@once
    @push('styles')
        @include('ventasasesor::admin.cartera.estilos')
    @endpush
@endonce

<x-admin::layouts>
    <x-slot:title>
        @lang('ventasasesor::app.cartera.cliente.titulo') · {{ $cliente['nombre'] }}
    </x-slot>

    <div class="va-orders-page bylopez-scope">
        {{-- Encabezado al estilo de las vistas de detalle de Bagisto: miga, nombre, datos secundarios y acciones a la derecha. --}}
        <nav class="va-miga text-sm" aria-label="breadcrumb">
            <a href="{{ route('admin.ventas_asesor.pedidos.index') }}" class="text-blue-600 hover:underline dark:text-blue-400">← @lang('ventasasesor::app.cartera.cliente.volver')</a>
            <span class="text-slate-400">/</span>
            <span class="text-slate-500 dark:text-gray-400">@lang('ventasasesor::app.cartera.cliente.titulo')</span>
        </nav>

        <div class="va-cli-enc mt-2">
            <div class="min-w-0">
                <h1 class="text-2xl font-bold leading-8 text-gray-900 dark:text-white" data-cliente>{{ $cliente['nombre'] ?: '#'.$cliente['id'] }}</h1>

                <p class="mt-1 text-sm text-slate-500 dark:text-gray-400">
                    {{ $cliente['telefono'] ?: trans('ventasasesor::app.pedidos.sin-telefono') }}
                    @if ($cliente['grupo'])
                        &middot; @lang('ventasasesor::app.cartera.cliente.grupo'): {{ $cliente['grupo'] }}
                    @endif
                </p>
            </div>

            <div class="va-cli-acciones">
            @if ($puedeMensaje ?? false)
                <div class="flex items-center gap-2" data-estado-cuenta>
                    @include('logistica::admin.mensajes.boton', [
                        'pedidoId' => $cliente['id'],
                        'numero' => $cliente['id'],
                        'etiqueta' => $cliente['nombre'] ?: '#'.$cliente['id'],
                        'titulo' => trans('ventasasesor::app.mensajes.etiquetas.estado_cuenta'),
                        'conTexto' => true,
                    ])
                </div>

                {{-- Mismo componente de los mensajes del pedido; solo cambian las URL y los textos del sujeto. --}}
                @include('logistica::admin.mensajes.whatsapp', [
                    'urlOpciones' => route('admin.ventas_asesor.cartera.mensajes.opciones', ['cliente' => '__ID__']),
                    'urlMensaje' => route('admin.ventas_asesor.cartera.mensajes.mensaje', ['cliente' => '__ID__', 'clave' => '__CLAVE__']),
                    'textos' => [
                        'pedido' => trans('ventasasesor::app.mensajes.cliente'),
                        'sinMensajes' => trans('ventasasesor::app.cartera.cliente.inactiva'),
                        'cambio' => trans('ventasasesor::app.mensajes.cambio_cartera'),
                    ],
                ])
            @endif

            @if ($hayElegibles)
                {{-- Abono a varios pedidos: el MISMO formulario de «Registrar pago» (comprobante, lectura, semaforo y combinado)
                     en modo abono, con la distribucion entre pedidos. La lectura usa la ruta de un pedido del cliente y la
                     clave de «registrar pago»; sin ella el comprobante se adjunta igual, pero no se lee. --}}
                <v-registrar-pago
                    :abono='@json($datosAbono)'
                    :medios='@json($mediosCobro)'
                    :plataformas='@json($plataformasTransferencia)'
                    :textos='@json(trans('ventasasesor::app.cartera'))'
                ></v-registrar-pago>
            @endif
            </div>
        </div>

        @if ($abono)
            <div class="va-panel mt-4 flex items-start gap-3 p-4" style="border-color:#86efac;background:#f0fdf4" data-abono-registrado="{{ $abono['id'] }}">
                <span class="va-pill va-pill--verde va-pill--sm"><svg viewBox="0 0 24 24" aria-hidden="true">{!! $iconos['check'] !!}</svg></span>

                <div>
                    <p class="font-bold" style="color:#166534">@lang('ventasasesor::app.cartera.cliente.abono-registrado')</p>
                    <p class="text-sm" style="color:#166534">
                        @lang($abono['estado'] === 'confirmado' ? 'ventasasesor::app.cartera.cliente.abono-detalle-confirmado' : 'ventasasesor::app.cartera.cliente.abono-detalle', ['monto' => $dinero($abono['monto']), 'pedidos' => $abono['pedidos']])
                    </p>
                </div>
            </div>
        @endif

        {{-- Doc. 35: CUPO DE CARTERA (limite autorizado − exposicion derivada de Cartera). Solo con la hoja cartera.cupo.ver. --}}
        @if (! empty($cupo))
            @include('ventasasesor::admin.cartera.cupo')
        @endif

        @if (! $cartera->carteraActiva)
            <div class="va-panel mt-5 p-5 text-sm text-gray-600 dark:text-gray-300" data-cartera-inactiva>
                @lang('ventasasesor::app.cartera.cliente.inactiva')
            </div>
        @else
            {{-- Todas las cifras salen de CarteraConsultaService (carteraDelCliente): aqui no se calcula nada. --}}
            <div class="mt-5 grid grid-cols-2 gap-3 xl:grid-cols-4">
                <div class="va-panel va-kpi-box va-kpi-box--saldo">
                    <p class="va-kpi-label">@lang('ventasasesor::app.cartera.cliente.deuda-total')</p>
                    <p class="va-kpi-value" data-cartera-deuda>{{ $dinero($cartera->carteraTotal) }}</p>
                </div>

                <div class="va-panel va-kpi-box">
                    <p class="va-kpi-label">@lang('ventasasesor::app.cartera.cliente.sin-revisar')</p>
                    <p class="va-kpi-value" data-cartera-sin-revisar>{{ $dinero($cartera->sinRevisarTotal()) }}</p>
                </div>

                <div class="va-panel va-kpi-box">
                    <p class="va-kpi-label">@lang('ventasasesor::app.cartera.cliente.verificado')</p>
                    <p class="va-kpi-value" data-cartera-verificado>{{ $dinero($cartera->verificadoTotal()) }}</p>
                </div>

                <div class="va-panel va-kpi-box">
                    <p class="va-kpi-label">@lang('ventasasesor::app.cartera.cliente.pedidos-con-saldo')</p>
                    <p class="va-kpi-value" data-cartera-pedidos>{{ $cartera->pedidosConSaldo() }}</p>
                </div>
            </div>

            {{-- D10 V1: saldo a favor del cliente (solo con permiso de ver credito y alcance «todos»). --}}
            @if (! empty($credito))
                @include('ventasasesor::admin.cartera.credito')
            @endif

            @if ($cartera->porRevisarTotal > 0 || $cartera->pedidosPorRevisar() > 0)
                <p class="mt-3 text-sm font-medium" style="color:#3730a3">
                    @lang('ventasasesor::app.cartera.cliente.por-revisar', ['monto' => $dinero($cartera->porRevisarTotal)])
                </p>
            @endif

            @if ($pendientes === [])
                <div class="va-panel mt-5 p-6 text-center text-gray-500 dark:text-gray-400">
                    @lang('ventasasesor::app.cartera.cliente.vacio')
                </div>
            @else
                <p class="mt-5 text-base font-semibold text-gray-900 dark:text-white">@lang('ventasasesor::app.cartera.cliente.pedidos')</p>

                @if ($hayCobrables && $hayElegibles)
                    <p class="mt-1 text-xs text-slate-500 dark:text-gray-400" data-ayuda-cobro>@lang('ventasasesor::app.cartera.cliente.ayuda-cobro')</p>
                @endif

                @if ($hayCobrables)
                    {{-- Un solo formulario para toda la lista: cada boton «Registrar pago» lo abre cargado con su pedido. --}}
                    <v-registrar-pago
                        escuchar
                        :medios='@json($mediosCobro)'
                        :plataformas='@json($plataformasTransferencia)'
                        :textos='@json(trans('ventasasesor::app.cartera'))'
                    ></v-registrar-pago>
                @endif

                {{-- Escritorio / portatil --}}
                <div class="va-panel va-desktop-table mt-2 overflow-hidden">
                    <table class="va-orders-table text-left text-sm">
                        <colgroup>
                            <col style="width: {{ $hayCobrables ? 15 : 17 }}%">
                            <col style="width: {{ $hayCobrables ? 10 : 12 }}%">
                            <col style="width: {{ $hayCobrables ? 10 : 12 }}%">
                            <col style="width: {{ $hayCobrables ? 10 : 12 }}%">
                            <col style="width: {{ $hayCobrables ? 10 : 12 }}%">
                            <col style="width: {{ $hayCobrables ? 11 : 12 }}%">
                            <col style="width: {{ $hayCobrables ? 14 : 15 }}%">
                            <col style="width: {{ $hayCobrables ? 20 : 8 }}%">
                        </colgroup>

                        <thead class="bg-slate-50 dark:bg-gray-950">
                            <tr>
                                <th>@lang('ventasasesor::app.cartera.cliente.pedido-fecha')</th>
                                <th class="text-right">@lang('ventasasesor::app.cartera.cliente.total')</th>
                                <th class="text-right">@lang('ventasasesor::app.cartera.cliente.aplicado')</th>
                                <th class="text-right">@lang('ventasasesor::app.cartera.cliente.sin-revisar')</th>
                                <th class="text-right">@lang('ventasasesor::app.cartera.cliente.verificado')</th>
                                <th class="text-right">@lang('ventasasesor::app.cartera.cliente.saldo')</th>
                                <th>@lang('ventasasesor::app.cartera.cliente.pago')</th>
                                <th></th>
                            </tr>
                        </thead>

                        <tbody>
                            @foreach ($pendientes as $pedido)
                                <tr data-pedido="{{ $pedido->orderId }}">
                                    <td>
                                        <p class="va-order-id text-gray-900 dark:text-white">#{{ $pedido->incrementId }}</p>
                                        <p class="va-sub">{{ core()->formatDate($fechas[$pedido->orderId] ?? null, 'd/m/Y') }}</p>
                                    </td>
                                    <td class="va-money text-right text-gray-800 dark:text-gray-200">{{ $dinero($pedido->total) }}</td>
                                    <td class="va-money text-right text-gray-800 dark:text-gray-200">{{ $dinero($pedido->aplicadoTotal) }}</td>
                                    <td class="va-money text-right text-gray-800 dark:text-gray-200">{{ $dinero($pedido->sinRevisar) }}</td>
                                    <td class="va-money text-right text-gray-800 dark:text-gray-200">{{ $dinero($pedido->verificado) }}</td>
                                    <td class="va-money--strong text-right text-gray-900 dark:text-white">{{ $dinero($pedido->saldo) }}</td>
                                    <td>
                                        <div class="va-stack">
                                            {!! $pillPago($pedido) !!}
                                            {!! $pillRevision($pedido) !!}
                                        </div>
                                    </td>
                                    <td class="text-right">
                                        @if ($cobrable($pedido))
                                            <button
                                                type="button"
                                                class="primary-button mr-1 inline-flex whitespace-nowrap align-middle"
                                                data-cobrar-pedido="{{ $pedido->orderId }}"
                                                @click="$emitter.emit('registrar-pago-pedido', {{ $datosPago($pedido) }})"
                                            >
                                                @lang('ventasasesor::app.cartera.cliente.registrar-pago')
                                            </button>
                                        @endif

                                        <a
                                            href="{{ $urlPedido($pedido->orderId) }}"
                                            class="icon-view inline-flex h-9 w-9 items-center justify-center rounded-lg border border-slate-200 bg-white text-xl text-blue-600 transition-all hover:bg-blue-50 dark:border-gray-800 dark:bg-gray-900 dark:hover:bg-gray-950"
                                            title="@lang('ventasasesor::app.pedidos.ver-detalle')"
                                            aria-label="@lang('ventasasesor::app.pedidos.ver-detalle') #{{ $pedido->incrementId }}"
                                        ></a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Tablet y movil: tarjetas --}}
                <div class="va-mobile-orders mt-2 gap-3">
                    @foreach ($pendientes as $pedido)
                        <div class="va-panel p-4">
                            <div class="flex items-start justify-between gap-3">
                                <div>
                                    <p class="va-order-id text-gray-900 dark:text-white">#{{ $pedido->incrementId }}</p>
                                    <p class="va-sub">{{ core()->formatDate($fechas[$pedido->orderId] ?? null, 'd/m/Y') }}</p>
                                </div>

                                <a href="{{ $urlPedido($pedido->orderId) }}" class="secondary-button shrink-0">
                                    <span class="icon-view text-xl"></span>
                                    @lang('ventasasesor::app.pedidos.ver-detalle')
                                </a>
                            </div>

                            <div class="mt-3 grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3 dark:bg-gray-950">
                                <div>
                                    <p class="va-caption">@lang('ventasasesor::app.cartera.cliente.total')</p>
                                    <p class="va-money text-gray-900 dark:text-white">{{ $dinero($pedido->total) }}</p>
                                    <p class="va-caption mt-2">@lang('ventasasesor::app.cartera.cliente.aplicado')</p>
                                    <p class="va-money text-gray-900 dark:text-white">{{ $dinero($pedido->aplicadoTotal) }}</p>
                                </div>

                                <div class="text-right">
                                    <p class="va-caption">@lang('ventasasesor::app.cartera.cliente.saldo')</p>
                                    <p class="va-money--strong text-gray-900 dark:text-white">{{ $dinero($pedido->saldo) }}</p>
                                    <p class="va-caption mt-2">@lang('ventasasesor::app.cartera.cliente.sin-revisar')</p>
                                    <p class="va-money text-gray-900 dark:text-white">{{ $dinero($pedido->sinRevisar) }}</p>
                                </div>
                            </div>

                            <div class="va-stack mt-3">
                                <span class="va-caption">@lang('ventasasesor::app.cartera.cliente.pago')</span>
                                {!! $pillPago($pedido) !!}
                                {!! $pillRevision($pedido) !!}
                            </div>

                            @if ($cobrable($pedido))
                                <button
                                    type="button"
                                    class="primary-button mt-3 w-full justify-center"
                                    data-cobrar-pedido-movil="{{ $pedido->orderId }}"
                                    @click="$emitter.emit('registrar-pago-pedido', {{ $datosPago($pedido) }})"
                                >
                                    @lang('ventasasesor::app.cartera.cliente.registrar-pago') · {{ $dinero($pedido->saldo) }}
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @if ($saldados > 0 || $cartera->fueraDeCartera > 0)
                <p class="mt-3 text-xs text-slate-500 dark:text-gray-400">
                    @if ($saldados > 0)
                        @lang('ventasasesor::app.cartera.cliente.saldados', ['cantidad' => $saldados])
                    @endif
                    @if ($cartera->fueraDeCartera > 0)
                        @lang('ventasasesor::app.cartera.cliente.fuera', ['cantidad' => $cartera->fueraDeCartera])
                    @endif
                </p>
            @endif
        @endif
    </div>

    @if ($hayCobrables || $hayElegibles)
        @include('ventasasesor::admin.cartera.registrar-pago')
    @endif

</x-admin::layouts>
