{{--
    Pagos registrados de un pedido (bloque Pago / Cartera del detalle). Solo lectura.
    Una fila compacta por pago: miniatura del comprobante (abre en otra pestaña), monto, medio y plataforma, estado,
    fecha, referencia y quien lo registro. Se adapta al ANCHO DEL BLOQUE (container query), no al de la pantalla:
    angosto = monto y estado arriba, medio debajo; ancho = monto y medio en la misma linea.
    Estilos propios con prefijo .vpp- (Tailwind no escanea ByLopez), enviados al <head> con @pushOnce('styles'); modo oscuro con .dark de Bagisto.

    @param  list<array<string, mixed>>  $pagos  BandejaPagosService::delPedido()
--}}
@if (! empty($pagos))
    {{-- En el <head>: Vue (montado sobre todo el panel) descarta las etiquetas <style> dentro del contenido. --}}
    @pushOnce('styles', 'vpp-pagos-registrados')
        <style>
            .vpp { margin-top: 16px; padding-top: 12px; border-top: 1px solid rgba(148, 163, 184, .28); container-type: inline-size; }
            .vpp__cab { display: flex; align-items: center; gap: 6px; margin-bottom: 2px; }
            .vpp__titulo { font-size: 11px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: #6b7280; }
            .vpp__n { min-width: 18px; padding: 0 6px; border-radius: 999px; background: rgba(148, 163, 184, .2); color: #4b5563; font-size: 11px; font-weight: 700; line-height: 18px; text-align: center; }
            .vpp__lista { list-style: none; margin: 0; padding: 0; }

            .vpp-pago {
                display: grid; align-items: center; column-gap: 10px; padding: 9px 0;
                grid-template-columns: 40px minmax(0, 1fr) auto;
                grid-template-areas: "img monto estado" "img medio medio" "img meta acciones" "img nota nota";
            }
            .vpp-pago + .vpp-pago { border-top: 1px solid rgba(148, 163, 184, .2); }

            .vpp-pago__img {
                grid-area: img; align-self: start; width: 40px; height: 40px; border-radius: 8px; overflow: hidden;
                display: flex; align-items: center; justify-content: center;
                border: 1px solid rgba(148, 163, 184, .45); background: #f8fafc; color: #64748b;
                font-size: 10px; font-weight: 800; letter-spacing: .03em; text-decoration: none; transition: border-color .15s, box-shadow .15s;
            }
            .vpp-pago__img img { width: 100%; height: 100%; object-fit: cover; display: block; }
            .vpp-pago__img svg { width: 18px; height: 18px; }
            a.vpp-pago__img:hover, a.vpp-pago__img:focus-visible { border-color: #2563eb; box-shadow: 0 0 0 2px rgba(37, 99, 235, .2); outline: none; }

            .vpp-pago__monto { grid-area: monto; font-size: 14px; font-weight: 700; color: #111827; white-space: nowrap; font-variant-numeric: tabular-nums; }
            .vpp-pago__medio { grid-area: medio; font-size: 13px; color: #4b5563; min-width: 0; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
            .vpp-pago__estado { grid-area: estado; justify-self: end; display: inline-flex; align-items: center; gap: 5px; font-size: 12px; font-weight: 600; white-space: nowrap; }
            .vpp-pago__estado::before { content: ""; width: 7px; height: 7px; border-radius: 50%; background: currentColor; }
            .vpp-pago__meta { grid-area: meta; font-size: 12px; color: #6b7280; min-width: 0; overflow-wrap: anywhere; }
            .vpp-pago__meta b { font-weight: 600; color: #374151; }
            .vpp-pago__quien { display: none; }
            .vpp-pago__acciones { grid-area: acciones; justify-self: end; align-self: end; display: flex; gap: 12px; }
            .vpp-pago__acciones a { font-size: 12px; font-weight: 600; color: #2563eb; text-decoration: none; white-space: nowrap; }
            .vpp-pago__acciones a:hover { text-decoration: underline; }
            .vpp-pago__nota { grid-area: nota; margin-top: 2px; font-size: 12px; color: #6b7280; }

            .vpp-pago--sin_revisar .vpp-pago__estado { color: #b45309; }
            .vpp-pago--confirmado .vpp-pago__estado { color: #15803d; }
            .vpp-pago--rechazado .vpp-pago__estado { color: #b91c1c; }
            .vpp-pago--reversado .vpp-pago__estado { color: #64748b; }
            .vpp-pago--rechazado .vpp-pago__monto, .vpp-pago--reversado .vpp-pago__monto { color: #9ca3af; text-decoration: line-through; }

            /* Bloque ancho: monto y medio en la misma linea; el estado sigue a la derecha. */
            @container (min-width: 520px) {
                .vpp-pago {
                    grid-template-columns: 40px auto minmax(0, 1fr) auto;
                    grid-template-areas: "img monto medio estado" "img meta meta acciones" "img nota nota nota";
                }
                .vpp-pago__medio { align-self: baseline; }
                .vpp-pago__quien { display: inline; }
            }

            .dark .vpp { border-top-color: #1f2937; }
            .dark .vpp__titulo, .dark .vpp-pago__meta, .dark .vpp-pago__nota { color: #9ca3af; }
            .dark .vpp__n { color: #d1d5db; }
            .dark .vpp-pago + .vpp-pago { border-top-color: #1f2937; }
            .dark .vpp-pago__img { background: #111827; border-color: #374151; color: #9ca3af; }
            .dark .vpp-pago__monto { color: #f9fafb; }
            .dark .vpp-pago__medio, .dark .vpp-pago__meta b { color: #d1d5db; }
            .dark .vpp-pago__acciones a { color: #60a5fa; }
            .dark .vpp-pago--sin_revisar .vpp-pago__estado { color: #fbbf24; }
            .dark .vpp-pago--confirmado .vpp-pago__estado { color: #4ade80; }
            .dark .vpp-pago--rechazado .vpp-pago__estado { color: #f87171; }
            .dark .vpp-pago--rechazado .vpp-pago__monto, .dark .vpp-pago--reversado .vpp-pago__monto { color: #6b7280; }
        </style>
    @endPushOnce

    <div class="vpp" data-pagos-pedido>
        <div class="vpp__cab">
            <p class="vpp__titulo">@lang('ventasasesor::app.cartera.bloque.pagos-titulo')</p>
            <span class="vpp__n">{{ count($pagos) }}</span>
        </div>

        <ul class="vpp__lista">
            @foreach ($pagos as $pagoPedido)
                @php
                    $comprobantes = collect($pagoPedido['comprobantes']);
                    $principal = $comprobantes->first(fn ($c) => $c['es_imagen']) ?? $comprobantes->first(fn ($c) => $c['es_pdf']);
                    $extra = $comprobantes->count() - ($principal ? 1 : 0);
                    $verTexto = trans('ventasasesor::app.cartera.bloque.pagos-ver-comprobante');
                    $registrado = trans('ventasasesor::app.cartera.bloque.pagos-registrado', [
                        'quien' => $pagoPedido['registrado_por'] ?: '—',
                        'cuando' => core()->formatDate($pagoPedido['registrado_en'], 'd/m/Y h:i A'),
                    ]);
                    $montoVisible = $pagoPedido['aplicado'] > 0 ? $pagoPedido['aplicado'] : $pagoPedido['monto'];
                    // Espacio duro: «$» y la cifra nunca quedan en lineas distintas dentro de la nota.
                    $dineroNota = fn ($v) => str_replace(' ', "\u{00A0}", \ByLopez\Logistica\Support\Moneda::formatear($v));
                @endphp
                <li class="vpp-pago vpp-pago--{{ $pagoPedido['estado'] }}" data-pago-pedido="{{ $pagoPedido['id'] }}">
                    @if ($principal && $principal['es_imagen'])
                        <a class="vpp-pago__img" href="{{ $principal['url_ver'] }}" target="_blank" rel="noopener" title="{{ $verTexto }}" aria-label="{{ $verTexto }}" data-pago-miniatura>
                            <img src="{{ $principal['url_ver'] }}" alt="" loading="lazy" decoding="async">
                        </a>
                    @elseif ($principal)
                        <a class="vpp-pago__img" href="{{ $principal['url_ver'] }}" target="_blank" rel="noopener" title="{{ $verTexto }}" aria-label="{{ $verTexto }}" data-pago-miniatura>PDF</a>
                    @else
                        <span class="vpp-pago__img" title="@lang('ventasasesor::app.cartera.bloque.pagos-sin-comprobante')" aria-hidden="true">
                            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/><path d="M6 12h.01M18 12h.01"/></svg>
                        </span>
                    @endif

                    <span class="vpp-pago__monto">{{ \ByLopez\Logistica\Support\Moneda::formatear($montoVisible) }}</span>
                    <span class="vpp-pago__medio" title="{{ $pagoPedido['medio'] }}" data-pago-medio>{{ $pagoPedido['medio'] }}</span>
                    <span class="vpp-pago__estado" data-pago-estado="{{ $pagoPedido['estado'] }}">@lang('ventasasesor::app.cartera.pagos.estado-'.$pagoPedido['estado'])</span>

                    <span class="vpp-pago__meta" title="{{ $registrado }}">
                        {{ core()->formatDate($pagoPedido['fecha_pago'], 'd/m/Y') }} @if (! empty($pagoPedido['hora_pago'])) {{ $pagoPedido['hora_pago'] }}@endif
                        &middot;
                        @if ($pagoPedido['referencia'])
                            @lang('ventasasesor::app.cartera.bloque.pagos-ref') <b>{{ $pagoPedido['referencia'] }}</b>
                        @else
                            @lang('ventasasesor::app.cartera.bloque.pagos-sin-referencia')
                        @endif
                        @if ($pagoPedido['registrado_por'])
                            {{-- Espacio duro inicial: Blade quita el salto de linea tras @endif y el separador quedaba pegado a la referencia. --}}
                            <span class="vpp-pago__quien">&nbsp;&middot; {{ $pagoPedido['registrado_por'] }}</span>
                        @endif
                    </span>

                    <span class="vpp-pago__acciones">
                        @if ($extra > 0)
                            <a href="{{ $pagoPedido['url_detalle'] }}" title="@lang('ventasasesor::app.cartera.bloque.pagos-mas-comprobantes', ['n' => $extra])" aria-label="@lang('ventasasesor::app.cartera.bloque.pagos-mas-comprobantes', ['n' => $extra])" data-pago-comprobante>+{{ $extra }}</a>
                        @endif
                        <a href="{{ $pagoPedido['url_detalle'] }}" data-pago-detalle>@lang('ventasasesor::app.cartera.bloque.pagos-detalle')</a>
                    </span>

                    @if ($pagoPedido['aplicado'] <= 0)
                        <span class="vpp-pago__nota">@lang('ventasasesor::app.cartera.bloque.pagos-anulado')</span>
                    @elseif (abs($pagoPedido['monto'] - $pagoPedido['aplicado']) >= 0.01)
                        <span class="vpp-pago__nota">@lang('ventasasesor::app.cartera.bloque.pagos-parcial', ['monto' => $dineroNota($pagoPedido['monto']), 'aplicado' => $dineroNota($pagoPedido['aplicado'])])</span>
                    @endif
                </li>
            @endforeach
        </ul>
    </div>
@endif
