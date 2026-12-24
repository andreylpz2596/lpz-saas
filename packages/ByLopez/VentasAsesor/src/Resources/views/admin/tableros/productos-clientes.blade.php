@php
    use ByLopez\VentasAsesor\Services\Tableros\TableroGerencialService as S;
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $r = $datos['resumen'];
    $coloresCategoria = ['Hombre' => '#2563eb', 'Mujer' => '#db2777', 'Niño' => '#f59e0b', 'Crop top' => '#8b5cf6'];
    $maxProducto = F::maximo($datos['productos'], 'unidades');
    $maxColor = F::maximo($datos['colores'], 'unidades');
    $maxTalla = F::maximo($datos['tallas'], 'unidades');
    $maxCategoria = F::maximo($datos['categorias'], 'unidades');
    $maxCliente = F::maximo($datos['clientes'], 'venta');
    $hoy = \Carbon\CarbonImmutable::now(\ByLopez\VentasAsesor\Support\Tableros\PeriodoTablero::ZONA)->startOfDay();
    $hace = function ($fecha) use ($hoy) {
        if (! $fecha) {
            return '—';
        }
        $d = (int) $fecha->setTimezone($hoy->getTimezone())->startOfDay()->diffInDays($hoy);

        return $d === 0 ? 'Hoy' : ($d === 1 ? 'Ayer' : 'Hace '.$d.' días');
    };
    $nuevos = $datos['nuevos'];
    $recurrentes = $datos['recurrentes'];
    $totalClientes = max(1, $nuevos['clientes'] + $recurrentes['clientes']);
    $agotados = $datos['agotandose']['agotados'];
    $porAgotarse = $datos['agotandose']['por_agotarse'];
@endphp

@push('styles')
    @include('ventasasesor::admin.tableros.estilos')
@endpush

<x-admin::layouts>
    <x-slot:title>Productos y clientes</x-slot>

    <div class="tg" data-tablero="productos-clientes">
        @include('ventasasesor::admin.tableros.encabezado', ['titulo' => 'Productos y clientes', 'subtitulo' => 'Qué se vende y quién compra'])

        <div class="tg-grid-4 tg-mt" data-seccion="indicadores">
            <div class="tg-card tg-kpi" style="--tg-acento:#2563eb">
                <p class="tg-kpi-label">Camisetas vendidas</p>
                <p class="tg-kpi-valor">{{ F::numero($r['unidades']) }}</p>
                <p class="tg-kpi-nota">{{ F::dinero($r['venta']) }} facturados</p>
            </div>
            <div class="tg-card tg-kpi" style="--tg-acento:#6366f1">
                <p class="tg-kpi-label">Lo más vendido</p>
                @php $top = $datos['productos'][0] ?? null; @endphp
                <p class="tg-kpi-valor" style="font-size: 21px">{{ $top['nombre'] ?? '—' }}</p>
                <p class="tg-kpi-nota">{{ $top ? F::numero($top['unidades']).' camisetas · '.F::pct($top['part_unidades']).' del total' : 'Sin ventas' }}</p>
            </div>
            <div class="tg-card tg-kpi" style="--tg-acento:#0ea5e9">
                <p class="tg-kpi-label">Clientes que compraron</p>
                <p class="tg-kpi-valor">{{ F::numero($datos['clientes_total']) }}</p>
                <p class="tg-kpi-nota">{{ F::numero($nuevos['clientes']) }} nuevos · {{ F::numero($recurrentes['clientes']) }} que ya habían comprado</p>
            </div>
            <div class="tg-card tg-kpi" style="--tg-acento:{{ $agotados > 0 ? '#dc2626' : '#16a34a' }}">
                <p class="tg-kpi-label">Tallas agotadas que se venden</p>
                <p class="tg-kpi-valor {{ $agotados > 0 ? 'tg-rojo' : 'tg-verde' }}">{{ F::numero($agotados) }}</p>
                <p class="tg-kpi-nota">{{ $porAgotarse > 0 ? F::numero($porAgotarse).' más se agotan en menos de '.S::DIAS_AGOTARSE.' días' : 'Ninguna otra se agota en menos de '.S::DIAS_AGOTARSE.' días' }}</p>
            </div>
        </div>

        {{-- Lo mas vendido --}}
        <section class="tg-card tg-mt" data-seccion="productos">
            <div class="tg-sec-cab">
                <div>
                    <h2 class="tg-sec-titulo">Lo que más se vende</h2>
                    <p class="tg-sec-sub">Las 15 referencias (color y tipo) con más camisetas vendidas</p>
                </div>
            </div>
            @if ($datos['productos'] === [])
                <p class="tg-vacio">Sin ventas en el periodo.</p>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Referencia</th>
                                <th class="n">Camisetas</th>
                                <th style="width: 20%"></th>
                                <th class="n">Facturación</th>
                                <th class="n">Ganancia</th>
                                <th class="n">Margen</th>
                                <th class="n">Stock hoy</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($datos['productos'] as $p)
                                <tr>
                                    <td><span class="tg-pos {{ $loop->index < 3 ? 'oro' : '' }}">{{ $loop->iteration }}</span></td>
                                    <td>
                                        <div class="tg-producto">
                                            <span class="tg-muestra" style="background: {{ F::colorHex($p['color']) }}"></span>
                                            <span><span class="tg-fuerte">{{ $p['color'] }}</span> <span class="tg-gris">· {{ $p['categoria'] }}</span></span>
                                        </div>
                                    </td>
                                    <td class="n tg-fuerte">{{ F::numero($p['unidades']) }}</td>
                                    <td><div class="tg-barra" style="--tg-barra: {{ $coloresCategoria[$p['categoria']] ?? '#64748b' }}"><span style="width: {{ round($p['unidades'] / $maxProducto * 100, 2) }}%"></span></div></td>
                                    <td class="n">{{ F::dinero($p['venta']) }}</td>
                                    <td class="n {{ $p['margen'] === null ? 'tg-gris' : 'tg-verde' }}">{{ $p['margen'] === null ? 'Sin costo' : F::dinero($p['neta']) }}</td>
                                    <td class="n">{{ F::pct($p['margen']) }}</td>
                                    <td class="n">
                                        @if ($p['stock'] <= 0)
                                            <span class="tg-pill alerta">Agotado</span>
                                        @elseif ($p['stock'] < 50)
                                            <span class="tg-pill aviso">{{ F::numero($p['stock']) }}</span>
                                        @else
                                            {{ F::numero($p['stock']) }}
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="tg-2col tg-mt">
            <section class="tg-card" data-seccion="categorias">
                <div class="tg-sec-cab"><div><h2 class="tg-sec-titulo">Por categoría</h2><p class="tg-sec-sub">Camisetas, facturación y margen</p></div></div>
                @forelse ($datos['categorias'] as $nombre => $c)
                    <div class="tg-fila-barra" style="margin-bottom: 12px">
                        <span class="tg-fuerte">{{ $nombre }}</span>
                        <div class="tg-barra" style="--tg-barra: {{ $coloresCategoria[$nombre] ?? '#64748b' }}"><span style="width: {{ round($c['unidades'] / $maxCategoria * 100, 2) }}%"></span></div>
                        <span class="v">{{ F::numero($c['unidades']) }} <small>{{ F::corto($c['venta']) }} · margen {{ F::pct($c['margen']) }}</small></span>
                    </div>
                @empty
                    <p class="tg-vacio">Sin ventas en el periodo.</p>
                @endforelse
            </section>

            <section class="tg-card" data-seccion="tallas">
                <div class="tg-sec-cab"><div><h2 class="tg-sec-titulo">Tallas más vendidas</h2><p class="tg-sec-sub">Camisetas vendidas por talla</p></div></div>
                @if ($datos['tallas'] === [])
                    <p class="tg-vacio">Sin ventas en el periodo.</p>
                @else
                    <div class="tg-tallas">
                        @foreach ($datos['tallas'] as $talla => $t)
                            <div class="tg-talla" title="{{ $talla }}: {{ F::numero($t['unidades']) }} camisetas ({{ F::pct($t['part_unidades']) }})">
                                <b>{{ F::numero($t['unidades']) }}</b>
                                <span style="height: {{ max(2, round($t['unidades'] / $maxTalla * 100, 2)) }}%; background: {{ in_array($talla, ['2-4', '6-8', '10-12', '14-16'], true) ? '#f59e0b' : ($talla === 'Única' ? '#8b5cf6' : '#6366f1') }}"></span>
                            </div>
                        @endforeach
                    </div>
                    <div class="tg-tallas-x">
                        @foreach ($datos['tallas'] as $talla => $t)
                            <span>{{ $talla }}</span>
                        @endforeach
                    </div>
                    <div class="tg-leyenda" style="margin-top: 10px"><span><i style="background:#6366f1"></i>Adulto</span><span><i style="background:#f59e0b"></i>Niño</span><span><i style="background:#8b5cf6"></i>Única (crop top)</span></div>
                @endif
            </section>
        </div>

        <div class="tg-2col tg-mt">
            <section class="tg-card" data-seccion="colores">
                <div class="tg-sec-cab"><div><h2 class="tg-sec-titulo">Colores más vendidos</h2><p class="tg-sec-sub">Todas las categorías juntas</p></div></div>
                <div class="tg-filas-barra">
                    @forelse ($datos['colores'] as $nombre => $c)
                        <div class="tg-fila-barra">
                            <span class="tg-producto" style="min-width: 0"><span class="tg-muestra" style="background: {{ F::colorHex($nombre) }}"></span>{{ $nombre }}</span>
                            <div class="tg-barra" style="--tg-barra: #64748b"><span style="width: {{ round($c['unidades'] / $maxColor * 100, 2) }}%"></span></div>
                            <span class="v">{{ F::numero($c['unidades']) }} <small>{{ F::pct($c['part_unidades']) }}</small></span>
                        </div>
                    @empty
                        <p class="tg-vacio">Sin ventas en el periodo.</p>
                    @endforelse
                </div>
            </section>

            <section class="tg-card" data-seccion="agotandose">
                <div class="tg-sec-cab">
                    <div>
                        <h2 class="tg-sec-titulo">Agotados y por agotarse</h2>
                        <p class="tg-sec-sub">
                            Tallas que se venden y no alcanzan para {{ S::DIAS_AGOTARSE }} días, al ritmo de los últimos 30 días (alerta de hoy)@if ($agotados + $porAgotarse > count($datos['agotandose']['filas'])). Se ven las {{ count($datos['agotandose']['filas']) }} más urgentes de {{ F::numero($agotados + $porAgotarse) }}.@endif
                        </p>
                    </div>
                </div>
                @if ($datos['agotandose']['filas'] === [])
                    <p class="tg-vacio">Ninguna talla se va a agotar pronto.</p>
                @else
                    <div class="tg-tabla-caja">
                        <table class="tg-tabla">
                            <thead><tr><th>Talla</th><th class="n">Vendidas 30 días</th><th class="n">Disponibles</th><th class="n">Estado</th></tr></thead>
                            <tbody>
                                @foreach ($datos['agotandose']['filas'] as $v)
                                    <tr>
                                        <td><span class="tg-producto"><span class="tg-muestra" style="background: {{ F::colorHex($v['producto']) }}"></span><span><span class="tg-fuerte">{{ $v['producto'] }}</span> <span class="tg-gris">· {{ $v['talla'] }}</span></span></span></td>
                                        <td class="n">{{ F::numero($v['vendidas_30d']) }}</td>
                                        <td class="n">{{ F::numero($v['disponible']) }}</td>
                                        <td class="n">
                                            @if ($v['disponible'] <= 0)
                                                <span class="tg-pill alerta">Agotado</span>
                                            @else
                                                <span class="tg-pill aviso">{{ $v['dias'] <= 0 ? 'Menos de 1 día' : 'Quedan '.$v['dias'].' días' }}</span>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>

        {{-- Mejores clientes --}}
        <section class="tg-card tg-mt" data-seccion="clientes">
            <div class="tg-sec-cab">
                <div>
                    <h2 class="tg-sec-titulo">Mejores clientes</h2>
                    <p class="tg-sec-sub">Los 15 que más compraron en el periodo</p>
                </div>
            </div>
            @if ($datos['clientes'] === [])
                <p class="tg-vacio">Sin compras de clientes en el periodo.</p>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Cliente</th>
                                <th class="n">Pedidos</th>
                                <th class="n">Camisetas</th>
                                <th class="n">Facturación</th>
                                <th class="n">Ganancia</th>
                                <th class="n">Margen</th>
                                <th class="n">Última compra</th>
                                <th class="n">Debe hoy</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($datos['clientes'] as $c)
                                <tr>
                                    <td><span class="tg-pos {{ $loop->index < 3 ? 'oro' : '' }}">{{ $loop->iteration }}</span></td>
                                    <td style="min-width: 190px">
                                        <a class="tg-fuerte" style="color: inherit" href="{{ route('admin.ventas_asesor.cartera.index', ['cliente' => $c['customer_id']]) }}">{{ \Illuminate\Support\Str::title(mb_strtolower($c['nombre'])) }}</a>
                                        <span class="tg-pill" style="margin-left: 4px">{{ $c['grupo'] }}</span>
                                        @if ($c['nuevo'])<span class="tg-pill ok">Nuevo</span>@endif
                                        <div class="tg-barra" style="margin-top: 6px; --tg-barra: #0ea5e9"><span style="width: {{ round($c['venta'] / $maxCliente * 100, 2) }}%"></span></div>
                                    </td>
                                    <td class="n">{{ F::numero($c['pedidos']) }}</td>
                                    <td class="n">{{ F::numero($c['unidades']) }}</td>
                                    <td class="n tg-fuerte">{{ F::dinero($c['venta']) }}</td>
                                    <td class="n {{ $c['margen'] === null ? 'tg-gris' : 'tg-verde' }}">{{ $c['margen'] === null ? 'Sin costo' : F::dinero($c['neta']) }}</td>
                                    <td class="n">{{ F::pct($c['margen']) }}</td>
                                    <td class="n tg-gris">{{ $hace($c['ultima_compra']) }}</td>
                                    <td class="n">{!! $c['deuda'] > 0 ? '<span class="tg-rojo tg-fuerte">'.e(F::dinero($c['deuda'])).'</span>' : '<span class="tg-pill ok">Al día</span>' !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        <div class="tg-2col tg-mt">
            <section class="tg-card" data-seccion="nuevos">
                <div class="tg-sec-cab"><div><h2 class="tg-sec-titulo">Clientes nuevos y recurrentes</h2><p class="tg-sec-sub">Nuevo = su primera compra fue en este periodo</p></div></div>
                <div class="tg-dos-cifras">
                    <div class="tg-caja-suave">
                        <p class="tg-kpi-label">Nuevos</p>
                        <p class="tg-kpi-valor">{{ F::numero($nuevos['clientes']) }}</p>
                        <p class="tg-kpi-nota">Compraron {{ F::dinero($nuevos['venta']) }}</p>
                    </div>
                    <div class="tg-caja-suave">
                        <p class="tg-kpi-label">Ya habían comprado</p>
                        <p class="tg-kpi-valor">{{ F::numero($recurrentes['clientes']) }}</p>
                        <p class="tg-kpi-nota">Compraron {{ F::dinero($recurrentes['venta']) }}</p>
                    </div>
                </div>
                <div class="tg-tramos" style="margin-top: 14px">
                    <span style="width: {{ round($nuevos['clientes'] / $totalClientes * 100, 2) }}%; background: #22c55e"></span>
                    <span style="width: {{ round($recurrentes['clientes'] / $totalClientes * 100, 2) }}%; background: #0ea5e9"></span>
                </div>
                <div class="tg-leyenda" style="margin-top: 8px"><span><i style="background:#22c55e"></i>Nuevos {{ F::pct($nuevos['clientes'] / $totalClientes * 100, 0) }}</span><span><i style="background:#0ea5e9"></i>Recurrentes {{ F::pct($recurrentes['clientes'] / $totalClientes * 100, 0) }}</span></div>
            </section>

            <section class="tg-card" data-seccion="inactivos">
                <div class="tg-sec-cab"><div><h2 class="tg-sec-titulo">Dejaron de comprar</h2><p class="tg-sec-sub">Clientes con 2 o más pedidos que llevan más de {{ S::DIAS_SIN_COMPRAR }} días sin comprar (alerta de hoy)</p></div></div>
                @if ($datos['dejaron_de_comprar'] === [])
                    <p class="tg-vacio">Ningún cliente que compraba seguido lleva más de {{ S::DIAS_SIN_COMPRAR }} días sin pedir.</p>
                @else
                    <div class="tg-tabla-caja">
                        <table class="tg-tabla">
                            <thead><tr><th>Cliente</th><th class="n">Pedidos</th><th class="n">Compró en total</th><th class="n">Última compra</th></tr></thead>
                            <tbody>
                                @foreach ($datos['dejaron_de_comprar'] as $c)
                                    <tr>
                                        <td><a class="tg-fuerte" style="color: inherit" href="{{ route('admin.ventas_asesor.cartera.index', ['cliente' => $c['customer_id']]) }}">{{ \Illuminate\Support\Str::title(mb_strtolower($c['nombre'])) }}</a> <span class="tg-pill">{{ $c['grupo'] }}</span></td>
                                        <td class="n">{{ F::numero($c['pedidos']) }}</td>
                                        <td class="n">{{ F::dinero($c['total']) }}</td>
                                        <td class="n tg-rojo">{{ $hace($c['ultima_compra']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </section>
        </div>
    </div>
</x-admin::layouts>
