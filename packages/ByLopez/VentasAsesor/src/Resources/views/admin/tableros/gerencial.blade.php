@php
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $a = $datos['actual'];
    $b = $datos['anterior'];
    $dinero = $datos['dinero'];

    // Variacion contra el periodo anterior. Si ese periodo no esta completo en los datos no se muestra en ninguna tarjeta: un solo
    // aviso bajo el encabezado lo explica (evita repetir el mismo mensaje en siete tarjetas).
    $comparable = $datos['comparable'];
    $desdeCuando = $datos['primer_pedido'] ? F::fecha($datos['primer_pedido']) : null;
    $comparacion = function (float|int|null $actual, float|int|null $anterior, bool $conEtiqueta = true) use ($comparable): string {
        if (! $comparable) {
            return '';
        }
        $v = F::variacion($actual, $anterior);
        $pastilla = $v === null
            ? '<span class="tg-var sin">Sin datos para comparar</span>'
            : '<span class="tg-var '.($v['sube'] ? 'sube' : 'baja').'">'.($v['sube'] ? '▲' : '▼').' '.e(F::numero(abs($v['pct']), 1)).' %</span>';

        return '<div class="tg-kpi-pie">'.$pastilla.($conEtiqueta ? '<span class="tg-vs">vs. periodo anterior</span>' : '').'</div>';
    };

    $iconos = [
        'camiseta' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><path d="M8 3 3 6l2 4 2-1v12h10V9l2 1 2-4-5-3c0 2-1.8 3-4 3S8 5 8 3Z"/></svg>',
        'factura' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M6 3h12v18l-3-2-3 2-3-2-3 2V3Z"/><path d="M9 8h6M9 12h6"/></svg>',
        'ganancia' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="m3 17 6-6 4 4 8-8"/><path d="M15 7h6v6"/></svg>',
        'cobrar' => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linejoin="round"><rect x="3" y="6" width="18" height="13" rx="2"/><path d="M3 10h18M16 15h2"/></svg>',
    ];

    $tendencia = $datos['tendencia'];
    $maximo = F::maximo($tendencia, 'venta');
    $paso = $maximo > 0 ? pow(10, floor(log10($maximo))) : 1;
    $tope = ceil($maximo / $paso) * $paso;
    $tope = $tope / $maximo > 1.6 ? ceil($maximo / ($paso / 2)) * ($paso / 2) : $tope;
    $cadaEtiqueta = max(1, (int) ceil(count($tendencia) / 12));

    $tramosTotal = max(1, array_sum($dinero['tramos']));
    $coloresTramos = ['0-15' => '#22c55e', '16-30' => '#f59e0b', '31-60' => '#f97316', '60+' => '#dc2626'];
    $nombresTramos = ['0-15' => 'Hasta 15 días', '16-30' => '16 a 30 días', '31-60' => '31 a 60 días', '60+' => 'Más de 60 días'];
    $masDe30 = $dinero['tramos']['31-60'] + $dinero['tramos']['60+'];

    $maxGrupo = F::maximo($datos['grupos'], 'venta');
    $maxAsesora = F::maximo($datos['asesoras'], 'venta');
    $maxCategoria = F::maximo($datos['categorias'], 'unidades');
    $coloresCategoria = ['Hombre' => '#2563eb', 'Mujer' => '#db2777', 'Niño' => '#f59e0b', 'Crop top' => '#8b5cf6'];
    $medios = ['efectivo' => 'Efectivo', 'transferencia' => 'Transferencia'];
@endphp

@push('styles')
    @include('ventasasesor::admin.tableros.estilos')
@endpush

<x-admin::layouts>
    <x-slot:title>Tablero gerencial</x-slot>

    <div class="tg" data-tablero="gerencial">
        @include('ventasasesor::admin.tableros.encabezado', ['titulo' => 'Tablero gerencial', 'subtitulo' => 'Cómo va el negocio'])

        @unless ($comparable)
            <p class="tg-aviso" data-aviso="sin-comparacion">
                Sin comparación con el periodo anterior:
                {{ $desdeCuando ? 'hay ventas registradas desde el '.$desdeCuando.' y ese periodo no está completo.' : 'aún no hay ventas registradas.' }}
            </p>
        @endunless

        {{-- Indicadores principales --}}
        <div class="tg-grid-4 tg-mt" data-seccion="indicadores">
            <div class="tg-card tg-kpi" style="--tg-acento:#2563eb; --tg-fondo:#eff6ff">
                <div class="tg-kpi-cab"><span class="tg-icono">{!! $iconos['camiseta'] !!}</span><span class="tg-kpi-label">Camisetas vendidas</span></div>
                <p class="tg-kpi-valor" data-kpi="unidades">{{ F::numero($a['unidades']) }}</p>
                {!! $comparacion($a['unidades'], $b['unidades']) !!}
                <p class="tg-kpi-nota">{{ F::numero($a['prendas_por_pedido'], 1) }} camisetas por pedido</p>
            </div>

            <div class="tg-card tg-kpi" style="--tg-acento:#0ea5e9; --tg-fondo:#f0f9ff">
                <div class="tg-kpi-cab"><span class="tg-icono">{!! $iconos['factura'] !!}</span><span class="tg-kpi-label">Facturación</span></div>
                <p class="tg-kpi-valor" data-kpi="venta">{{ F::dinero($a['venta']) }}</p>
                {!! $comparacion($a['venta'], $b['venta']) !!}
                <p class="tg-kpi-nota">Venta de camisetas · + {{ F::dinero($a['envios']) }} de envíos cobrados</p>
            </div>

            <div class="tg-card tg-kpi" style="--tg-acento:#16a34a; --tg-fondo:#f0fdf4">
                <div class="tg-kpi-cab"><span class="tg-icono">{!! $iconos['ganancia'] !!}</span><span class="tg-kpi-label">Ganancia neta</span></div>
                <p class="tg-kpi-valor tg-verde" data-kpi="neta">{{ F::dinero($a['neta']) }}</p>
                {!! $comparacion($a['neta'], $b['neta']) !!}
                <p class="tg-kpi-nota">Margen neto <b class="tg-fuerte" data-kpi="margen">{{ F::pct($a['margen']) }}</b> · de cada $ 10.000 quedan {{ F::dinero(($a['margen'] ?? 0) * 100) }}</p>
            </div>

            <div class="tg-card tg-kpi" style="--tg-acento:#f59e0b; --tg-fondo:#fffbeb">
                <div class="tg-kpi-cab"><span class="tg-icono">{!! $iconos['cobrar'] !!}</span><span class="tg-kpi-label">Por cobrar hoy</span></div>
                <p class="tg-kpi-valor" data-kpi="por-cobrar">{{ F::dinero($dinero['por_cobrar']) }}</p>
                <div class="tg-kpi-pie">
                    <span class="tg-pill">{{ F::numero($dinero['clientes_con_deuda']) }} clientes</span>
                    @if ($masDe30 > 0)
                        <span class="tg-pill alerta">{{ F::corto($masDe30) }} con más de 30 días</span>
                    @endif
                </div>
                <p class="tg-kpi-nota">Saldo pendiente de Cartera, sin importar el periodo</p>
            </div>
        </div>

        <div class="tg-grid-5 tg-mt" data-seccion="secundarios">
            <div class="tg-card tg-mini">
                <p class="tg-kpi-label">Pedidos</p>
                <p class="tg-kpi-valor">{{ F::numero($a['pedidos']) }}</p>
                {!! $comparacion($a['pedidos'], $b['pedidos'], false) !!}
            </div>
            <div class="tg-card tg-mini">
                <p class="tg-kpi-label">Ticket promedio</p>
                <p class="tg-kpi-valor">{{ F::dinero($a['ticket']) }}</p>
                {!! $comparacion($a['ticket'], $b['ticket'], false) !!}
            </div>
            <div class="tg-card tg-mini">
                <p class="tg-kpi-label">Clientes que compraron</p>
                <p class="tg-kpi-valor">{{ F::numero($a['clientes']) }}</p>
                {!! $comparacion($a['clientes'], $b['clientes'], false) !!}
            </div>
            <div class="tg-card tg-mini">
                <p class="tg-kpi-label">Precio promedio por camiseta</p>
                <p class="tg-kpi-valor">{{ F::dinero($a['precio_promedio']) }}</p>
                <div class="tg-kpi-pie"><span class="tg-vs">Costo promedio {{ F::dinero($a['unidades'] > 0 ? $a['costo'] / max(1, $a['unidades']) : 0) }}</span></div>
            </div>
            <div class="tg-card tg-mini">
                <p class="tg-kpi-label">Dinero recibido</p>
                <p class="tg-kpi-valor">{{ F::dinero($dinero['recaudado']) }}</p>
                <div class="tg-kpi-pie"><span class="tg-vs">{{ F::numero($dinero['pagos']) }} {{ (int) $dinero['pagos'] === 1 ? 'pago confirmado' : 'pagos confirmados' }} en el periodo</span></div>
            </div>
        </div>

        {{-- Tendencia --}}
        <section class="tg-card tg-mt" data-seccion="tendencia">
            <div class="tg-sec-cab">
                <div>
                    <h2 class="tg-sec-titulo">Facturación y ganancia {{ ['dia' => 'por día', 'semana' => 'por semana', 'mes' => 'por mes'][$periodo->agrupar] }}</h2>
                    <p class="tg-sec-sub">Pasa el cursor (o toca) una barra para ver el detalle</p>
                </div>
                <div class="tg-leyenda"><span><i style="background:#bfdbfe"></i>Facturación</span><span><i style="background:#16a34a"></i>Ganancia neta</span></div>
            </div>

            @if ($a['venta'] <= 0)
                <p class="tg-vacio">No hay ventas en este periodo.</p>
            @else
                <div class="tg-graf">
                    @foreach ([1, .75, .5, .25] as $nivel)
                        <div class="tg-graf-linea" style="top: {{ (1 - $nivel) * 100 }}%"><span>{{ F::corto($tope * $nivel) }}</span></div>
                    @endforeach
                    <div class="tg-graf-cols">
                        @foreach ($tendencia as $t)
                            <div class="tg-graf-col" tabindex="0">
                                <div class="tg-graf-v" style="height: {{ round($t['venta'] / $tope * 100, 2) }}%">
                                    <div class="tg-graf-g" style="height: {{ $t['venta'] > 0 ? round(max(0, $t['neta']) / $t['venta'] * 100, 2) : 0 }}%"></div>
                                </div>
                                <div class="tg-tip">
                                    <b>{{ F::etiquetaCubo($t['cubo'], $periodo->agrupar) }}</b><br>
                                    Facturación {{ F::dinero($t['venta']) }}<br>
                                    Ganancia {{ F::dinero($t['neta']) }}<br>
                                    {{ F::numero($t['unidades']) }} camisetas
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="tg-graf-x">
                    @foreach ($tendencia as $i => $t)
                        <span>{{ $i % $cadaEtiqueta === 0 ? F::etiquetaCubo($t['cubo'], $periodo->agrupar) : '' }}</span>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="tg-3-2 tg-mt">
            {{-- De la facturacion a la ganancia --}}
            <section class="tg-card" data-seccion="cascada">
                <div class="tg-sec-cab">
                    <div>
                        <h2 class="tg-sec-titulo">De la facturación a la ganancia</h2>
                        <p class="tg-sec-sub">Qué se lleva cada peso que entra por camisetas</p>
                    </div>
                </div>

                @php
                    $base = max(1, $a['venta_con_costo']);
                    $pasos = [
                        ['Facturación', $a['venta_con_costo'], 0, $a['venta_con_costo'], '#3b82f6', ''],
                        ['Costo de las camisetas', $a['costo'], $a['venta_con_costo'] - $a['costo'], $a['costo'], '#f87171', '−'],
                        ['Comisiones', $a['comision'], $a['venta_con_costo'] - $a['costo'] - $a['comision'], $a['comision'], '#fb923c', '−'],
                        ['Envíos y devoluciones asumidos', $a['asumido'], max(0, $a['neta']), $a['asumido'], '#fbbf24', '−'],
                    ];
                @endphp

                <div class="tg-cascada">
                    @foreach ($pasos as [$nombre, $valor, $desde, $ancho, $color, $signo])
                        <div class="tg-cascada-fila">
                            <span>{{ $nombre }}</span>
                            <div class="tg-cascada-pista"><span style="left: {{ round(max(0, $desde) / $base * 100, 2) }}%; width: {{ max($valor > 0 ? .6 : 0, round($ancho / $base * 100, 2)) }}%; background: {{ $color }}"></span></div>
                            <span class="v">{{ $signo }} {{ F::dinero($valor) }} <small class="tg-gris">{{ F::pct($valor / $base * 100) }}</small></span>
                        </div>
                    @endforeach
                    <div class="tg-cascada-fila total">
                        <span class="tg-fuerte">Ganancia neta</span>
                        <div class="tg-cascada-pista"><span style="left: 0; width: {{ round(max(0, $a['neta']) / $base * 100, 2) }}%; background: #16a34a"></span></div>
                        <span class="v tg-verde">{{ F::dinero($a['neta']) }} <small>{{ F::pct($a['margen']) }}</small></span>
                    </div>
                </div>

                <p class="tg-nota">
                    Costo = costo estándar de cada camiseta guardado al confirmar la venta.
                    @if ((float) $a['comision'] == 0.0) Comisiones en $ 0: no hay acuerdos de comisión configurados. @endif
                    No incluye gastos fijos (arriendo, nómina, servicios) ni pérdidas: esos están en
                    <a class="tg-link" href="{{ route('admin.ventas_asesor.finanzas.index') }}">Finanzas del mes</a>, con lo que sobra después de todo.
                    @if ($a['lineas_sin_costo'] > 0) <b class="tg-rojo">{{ $a['lineas_sin_costo'] }} líneas sin costo quedan fuera de la ganancia.</b> @endif
                </p>
            </section>

            {{-- Categorias --}}
            <section class="tg-card" data-seccion="categorias">
                <div class="tg-sec-cab">
                    <div>
                        <h2 class="tg-sec-titulo">Qué tipo de camiseta se vende</h2>
                        <p class="tg-sec-sub">Camisetas vendidas por categoría</p>
                    </div>
                    <a class="tg-link" href="{{ route('admin.ventas_asesor.tableros.productos_clientes', request()->only(['periodo', 'desde', 'hasta'])) }}">Ver productos →</a>
                </div>
                @forelse ($datos['categorias'] as $nombre => $c)
                    <div class="tg-fila-barra" style="margin-bottom: 12px">
                        <span class="tg-fuerte">{{ $nombre }}</span>
                        <div class="tg-barra" style="--tg-barra: {{ $coloresCategoria[$nombre] ?? '#64748b' }}"><span style="width: {{ round($c['unidades'] / $maxCategoria * 100, 2) }}%"></span></div>
                        <span class="v">{{ F::numero($c['unidades']) }} <small>{{ F::pct($c['part_unidades']) }} · {{ F::corto($c['venta']) }}</small></span>
                    </div>
                @empty
                    <p class="tg-vacio">Sin ventas en el periodo.</p>
                @endforelse
            </section>
        </div>

        {{-- Ganancia por grupo de cliente --}}
        <section class="tg-card tg-mt" data-seccion="grupos">
            <div class="tg-sec-cab">
                <div>
                    <h2 class="tg-sec-titulo">Ganancia por grupo de cliente</h2>
                    <p class="tg-sec-sub">Cuánto vende y cuánto deja cada lista de precios</p>
                </div>
            </div>

            @if ($datos['grupos'] === [])
                <p class="tg-vacio">Sin ventas en el periodo.</p>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla">
                        <thead>
                            <tr>
                                <th>Grupo</th>
                                <th class="n">Clientes</th>
                                <th class="n">Camisetas</th>
                                <th class="n">Facturación</th>
                                <th style="width: 18%">Participación</th>
                                <th class="n">Precio prom.</th>
                                <th class="n">Ganancia neta</th>
                                <th class="n">Margen</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($datos['grupos'] as $nombre => $g)
                                <tr>
                                    <td class="tg-fuerte">{{ $nombre }}</td>
                                    <td class="n">{{ F::numero($g['clientes']) }}</td>
                                    <td class="n">{{ F::numero($g['unidades']) }}</td>
                                    <td class="n">{{ F::dinero($g['venta']) }}</td>
                                    <td><div style="display:flex;align-items:center;gap:8px"><div class="tg-barra" style="flex:1"><span style="width: {{ round($g['venta'] / $maxGrupo * 100, 2) }}%"></span></div><span class="tg-gris" style="font-size:11.5px;min-width:40px;text-align:right">{{ F::pct($g['part_venta']) }}</span></div></td>
                                    <td class="n">{{ F::dinero($g['precio_promedio']) }}</td>
                                    <td class="n tg-fuerte tg-verde">{{ F::dinero($g['neta']) }}</td>
                                    <td class="n"><span class="tg-pill {{ ($g['margen'] ?? 0) >= 30 ? 'ok' : (($g['margen'] ?? 0) >= 25 ? '' : 'aviso') }}">{{ F::pct($g['margen']) }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                        <tfoot>
                            <tr>
                                <td>Total</td>
                                <td class="n">{{ F::numero($a['clientes']) }}</td>
                                <td class="n">{{ F::numero($a['unidades']) }}</td>
                                <td class="n">{{ F::dinero($a['venta']) }}</td>
                                <td></td>
                                <td class="n">{{ F::dinero($a['precio_promedio']) }}</td>
                                <td class="n tg-verde">{{ F::dinero($a['neta']) }}</td>
                                <td class="n">{{ F::pct($a['margen']) }}</td>
                            </tr>
                        </tfoot>
                    </table>
                </div>
                <p class="tg-nota">El grupo es el que el cliente tiene hoy. Precio prom. = lo que paga en promedio por camiseta.</p>
            @endif
        </section>

        <div class="tg-2col tg-mt">
            {{-- Asesoras --}}
            <section class="tg-card" data-seccion="asesoras">
                <div class="tg-sec-cab">
                    <div>
                        <h2 class="tg-sec-titulo">Ventas por asesora</h2>
                        <p class="tg-sec-sub">Pedidos atribuidos a cada asesora</p>
                    </div>
                </div>
                @if ($datos['asesoras'] === [])
                    <p class="tg-vacio">Sin ventas en el periodo.</p>
                @else
                    <div class="tg-tabla-caja">
                        <table class="tg-tabla">
                            <thead><tr><th>Asesora</th><th class="n">Pedidos</th><th class="n">Camisetas</th><th class="n">Facturación</th><th class="n">Ganancia</th></tr></thead>
                            <tbody>
                                @foreach ($datos['asesoras'] as $s)
                                    <tr>
                                        <td>
                                            <span class="tg-fuerte">{{ \Illuminate\Support\Str::title(mb_strtolower($s['nombre'] ?? $s['etiqueta'])) }}</span>
                                            <div class="tg-barra" style="margin-top:6px;--tg-barra:#6366f1"><span style="width: {{ round($s['venta'] / $maxAsesora * 100, 2) }}%"></span></div>
                                        </td>
                                        <td class="n">{{ F::numero($s['pedidos']) }}</td>
                                        <td class="n">{{ F::numero($s['unidades']) }}</td>
                                        <td class="n">{{ F::dinero($s['venta']) }}<br><small class="tg-gris">{{ F::pct($s['part_venta']) }}</small></td>
                                        <td class="n tg-verde">{{ F::dinero($s['neta']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>

            {{-- Canal y dinero --}}
            <section class="tg-card" data-seccion="dinero">
                <div class="tg-sec-cab">
                    <div>
                        <h2 class="tg-sec-titulo">Dinero</h2>
                        <p class="tg-sec-sub">Lo que entró en el periodo y lo que falta por cobrar</p>
                    </div>
                    <a class="tg-link" href="{{ route('admin.ventas_asesor.cartera.morosos') }}">Ver clientes morosos →</a>
                </div>

                <div class="tg-dos-cifras">
                    <div class="tg-caja-suave">
                        <p class="tg-kpi-label">Recibido en el periodo</p>
                        <p class="tg-kpi-valor">{{ F::dinero($dinero['recaudado']) }}</p>
                        <p class="tg-kpi-nota">
                            @forelse ($dinero['recaudado_por_medio'] as $medio => $valor)
                                {{ $medios[$medio] ?? \Illuminate\Support\Str::headline($medio) }} {{ F::corto($valor) }}@if (! $loop->last) · @endif
                            @empty
                                Sin pagos confirmados
                            @endforelse
                        </p>
                    </div>
                    <div class="tg-caja-suave">
                        <p class="tg-kpi-label">Por cobrar hoy</p>
                        <p class="tg-kpi-valor">{{ F::dinero($dinero['por_cobrar']) }}</p>
                        <p class="tg-kpi-nota">{{ F::numero($dinero['pedidos_con_deuda']) }} pedidos de {{ F::numero($dinero['clientes_con_deuda']) }} clientes</p>
                    </div>
                </div>

                <p class="tg-kpi-label" style="margin-top: 18px">Antigüedad de lo que falta por cobrar</p>
                <div class="tg-tramos" style="margin-top: 8px">
                    @foreach ($dinero['tramos'] as $tramo => $valor)
                        @if ($valor > 0)
                            <span style="width: {{ round($valor / $tramosTotal * 100, 2) }}%; background: {{ $coloresTramos[$tramo] }}" title="{{ $nombresTramos[$tramo] }}: {{ F::dinero($valor) }}"></span>
                        @endif
                    @endforeach
                </div>
                <div class="tg-tramos-leyenda">
                    @foreach ($dinero['tramos'] as $tramo => $valor)
                        <div><i style="background: {{ $coloresTramos[$tramo] }}"></i>{{ $nombresTramos[$tramo] }}<b>{{ F::corto($valor) }}</b></div>
                    @endforeach
                </div>

                <p class="tg-kpi-label" style="margin-top: 18px">Por dónde llegan los pedidos</p>
                <div class="tg-filas-barra" style="margin-top: 10px">
                    @forelse ($datos['canales'] as $nombre => $c)
                        <div class="tg-fila-barra">
                            <span>{{ $nombre }}</span>
                            <div class="tg-barra" style="--tg-barra: {{ str_starts_with($nombre, 'Auto') ? '#0ea5e9' : '#6366f1' }}"><span style="width: {{ $c['part_venta'] }}%"></span></div>
                            <span class="v">{{ F::pct($c['part_venta']) }} <small>{{ F::numero($c['pedidos']) }} pedidos</small></span>
                        </div>
                    @empty
                        <p class="tg-vacio">Sin ventas en el periodo.</p>
                    @endforelse
                </div>
            </section>
        </div>
    </div>
</x-admin::layouts>
