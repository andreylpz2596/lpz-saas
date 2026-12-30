{{-- Doc. 38 — Finanzas del mes: las cuatro preguntas del dueño. Solo lectura. --}}
@php
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $d = $datos;
    $ingresos = (float) $d['entra']['resultado'];
    $pct = fn (float $v) => $ingresos > 0 ? F::pct($v / $ingresos * 100) : '—';
    $estados = ['registrado' => 'Registrado', 'estimado' => 'Estimado', 'parcial' => 'Incompleto'];
    $utilidad = (float) $d['sobra']['utilidad'];
    // Negativos con el mismo signo que las líneas de la cascada: «− $ 8.925.500».
    $signo = fn (float $v) => $v < 0 ? '− '.F::dinero(abs($v)) : F::dinero($v);
    $eq = $d['equilibrio'];
    $maxDestino = max(1, ...array_map(fn ($f) => abs((float) $f['valor']), $d['destino'] ?: [['valor' => 1]]));
    $coloresDestino = ['gasto' => '#64748b', 'perdida' => '#dc2626', 'utilidad' => '#16a34a'];
    $medios = \ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas::MEDIOS + ['contraentrega' => 'Contra entrega'];
@endphp

@push('styles')
    @include('ventasasesor::admin.tableros.estilos')
    @include('ventasasesor::admin.finanzas.estilos')
@endpush

<x-admin::layouts>
    <x-slot:title>Finanzas del mes</x-slot>

    <div class="tg fz" data-finanzas="mes" data-mes="{{ $mes->clave }}">
        @include('ventasasesor::admin.finanzas.encabezado', ['titulo' => 'Finanzas del mes', 'subtitulo' => 'Las cuatro preguntas del negocio'])

        @if ($d['avisos'] !== [])
            <div class="fz-avisos" data-seccion="avisos">
                @foreach ($d['avisos'] as $a)
                    <p class="fz-aviso {{ $a['tono'] }}">
                        <span class="fz-aviso-icono" aria-hidden="true">{{ $a['tono'] === 'alerta' ? '⚠' : 'ℹ' }}</span>
                        <span>{{ $a['texto'] }}</span>
                        @if ($a['enlace'])<a href="{{ $a['enlace'] }}">Resolver →</a>@endif
                    </p>
                @endforeach
            </div>
        @endif

        {{-- Las cuatro preguntas --}}
        <div class="fz-preguntas" data-seccion="preguntas">
            <div class="fz-pregunta" style="--fz-acento:#2563eb; --fz-fondo:#dbeafe; --fz-valor:#1d4ed8" data-pregunta="entra">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-num">1</span>¿Cuánto entra?</div>
                <p class="fz-pregunta-valor">{{ F::dinero($d['entra']['resultado']) }}</p>
                <p class="fz-pregunta-nota">Vendido en el mes: {{ F::numero($d['ventas']['unidades']) }} camisetas en {{ F::numero($d['ventas']['pedidos']) }} pedidos{{ $d['ventas']['envios'] > 0 ? ' + envíos cobrados' : '' }}.</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>Plata recibida en el mes</span><b>{{ F::dinero($d['entra']['caja']) }}</b></div>
            </div>

            <div class="fz-pregunta" style="--fz-acento:#f59e0b; --fz-fondo:#fef3c7" data-pregunta="sale">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-num">2</span>¿Cuánto sale?</div>
                <p class="fz-pregunta-valor">{{ F::dinero($d['sale']['resultado']) }}</p>
                <p class="fz-pregunta-nota">Costo de las camisetas, asesoras, transporte y gastos del mes ({{ $pct($d['sale']['resultado']) }} de lo que entra).</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>Plata pagada en el mes</span><b>{{ F::dinero($d['sale']['caja']) }}</b></div>
            </div>

            <div class="fz-pregunta" style="--fz-acento:{{ $utilidad >= 0 ? '#16a34a' : '#dc2626' }}; --fz-fondo:{{ $utilidad >= 0 ? '#dcfce7' : '#fee2e2' }}; --fz-valor:{{ $utilidad >= 0 ? '#15803d' : '#b91c1c' }}" data-pregunta="sobra">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-num">3</span>¿Cuánto me sobra?</div>
                <p class="fz-pregunta-valor" data-utilidad="{{ $utilidad }}">{{ $signo($utilidad) }}</p>
                <p class="fz-pregunta-nota">
                    <span class="fz-estado {{ $d['sobra']['estimada'] ? 'estimado' : 'registrado' }}" data-utilidad-estado="{{ $d['sobra']['estimada'] ? 'estimada' : 'real' }}">{{ $d['sobra']['estimada'] ? 'Utilidad estimada' : 'Utilidad real' }}</span>
                    @if ($d['sobra']['margen'] !== null) · margen {{ F::pct($d['sobra']['margen']) }} @endif
                </p>
                <p class="fz-pregunta-nota">Lo que entra − lo que sale − lo que se pierde.</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>Quedó en caja (recibido − pagado)</span><b class="{{ $d['sobra']['caja'] < 0 ? 'tg-rojo' : '' }}">{{ $signo($d['sobra']['caja']) }}</b></div>
            </div>

            <div class="fz-pregunta" style="--fz-acento:#dc2626; --fz-fondo:#fee2e2; --fz-valor:#b91c1c" data-pregunta="pierdo">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-num">4</span>¿Cuánto pierdo?</div>
                <p class="fz-pregunta-valor">{{ F::dinero($d['pierdo']['total']) }}</p>
                <p class="fz-pregunta-nota">Devoluciones asumidas, prendas perdidas, robos, daños y dinero no recuperado.</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>En riesgo (aún no es pérdida)</span><b>{{ F::dinero(array_sum(array_column($d['pierdo']['riesgo'], 'valor'))) }}</b></div>
            </div>
        </div>

        {{-- De lo que entra a lo que sobra --}}
        <section class="tg-card tg-mt" data-seccion="cascada">
            <div class="tg-sec-cab">
                <h2 class="tg-sec-titulo">De lo que entra a lo que sobra</h2>
                <span class="tg-sec-sub">Cada peso en el mes al que corresponde · % sobre lo que entra</span>
            </div>

            <div class="fz-lineas">
                <div class="fz-linea entra">
                    <span class="tg-fuerte">Entra: ventas de camisetas<small>{{ F::numero($d['ventas']['unidades']) }} camisetas vendidas</small></span>
                    <span class="p">{{ $pct($d['ventas']['venta']) }}</span>
                    <span class="v">{{ F::dinero($d['ventas']['venta']) }}</span>
                </div>
                @if ($d['ventas']['envios'] > 0)
                    <div class="fz-linea entra">
                        <span class="tg-fuerte">Entra: envíos cobrados a clientes</span>
                        <span class="p">{{ $pct($d['ventas']['envios']) }}</span>
                        <span class="v">{{ F::dinero($d['ventas']['envios']) }}</span>
                    </div>
                @endif

                <div class="fz-linea grupo"><span>Lo que sale</span></div>
                @foreach ($d['sale']['lineas'] as $l)
                    <div class="fz-linea sale" data-linea="{{ $l['clave'] }}">
                        <span>{{ $l['etiqueta'] }} @if ($l['valor'] > 0 || $l['estado'] !== 'registrado')<span class="fz-estado {{ $l['estado'] }}">{{ $estados[$l['estado']] ?? $l['estado'] }}</span>@endif<small>{{ $l['nota'] }}</small></span>
                        <span class="p">{{ $pct($l['valor']) }}</span>
                        <span class="v">{{ $l['valor'] > 0 ? '− '.F::dinero($l['valor']) : F::dinero(0) }}</span>
                    </div>
                @endforeach

                <div class="fz-linea grupo"><span>Lo que se pierde</span></div>
                @foreach ($d['pierdo']['lineas'] as $l)
                    <div class="fz-linea pierde" data-linea="{{ $l['clave'] }}">
                        <span>{{ $l['etiqueta'] }}<small>{{ $l['nota'] }}</small></span>
                        <span class="p">{{ $pct($l['valor']) }}</span>
                        <span class="v">{{ $l['valor'] > 0 ? '− '.F::dinero($l['valor']) : F::dinero(0) }}</span>
                    </div>
                @endforeach

                <div class="fz-linea total {{ $utilidad < 0 ? 'negativo' : '' }}">
                    <span>{{ $utilidad >= 0 ? 'Te sobra' : 'Te falta' }} {{ $d['sobra']['estimada'] ? '(estimado)' : '' }}</span>
                    <span class="p">{{ $d['sobra']['margen'] !== null ? F::pct($d['sobra']['margen']) : '' }}</span>
                    <span class="v">{{ $signo($utilidad) }}</span>
                </div>
            </div>
        </section>

        <div class="tg-2col tg-mt">
            {{-- A donde se va la plata --}}
            <section class="tg-card" data-seccion="destino">
                <div class="tg-sec-cab">
                    <h2 class="tg-sec-titulo">¿A dónde se va la plata?</h2>
                    <span class="tg-sec-sub">De cada $ 100 que entran</span>
                </div>

                @if ($ingresos <= 0)
                    <p class="tg-vacio">No hay ventas en este mes.</p>
                @else
                    <div class="fz-destino">
                        @foreach ($d['destino'] as $f)
                            <div class="fz-destino-fila {{ $f['tono'] === 'utilidad' || $loop->last ? 'utilidad' : '' }}">
                                <span>{{ $f['etiqueta'] }}</span>
                                <div class="tg-barra" style="--tg-barra: {{ $coloresDestino[$f['tono']] }}"><span style="width: {{ round(abs($f['valor']) / $maxDestino * 100, 1) }}%"></span></div>
                                <span class="v {{ $f['tono'] === 'perdida' ? 'tg-rojo' : ($f['tono'] === 'utilidad' ? 'tg-verde' : '') }}">$ {{ $f['pct'] !== null ? F::numero($f['pct'], 1) : '—' }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </section>

            {{-- Punto de equilibrio --}}
            <section class="tg-card" data-seccion="equilibrio" data-equilibrio="{{ $eq['estado'] }}">
                <div class="tg-sec-cab">
                    <h2 class="tg-sec-titulo">Punto de equilibrio</h2>
                    <span class="tg-sec-sub">Camisetas para no perder plata en el mes</span>
                </div>

                @if ($eq['estado'] === 'ok')
                    <p class="fz-equilibrio-num">{{ F::numero($eq['unidades']) }} <span class="tg-gris" style="font-size:14px;font-weight:600">camisetas</span></p>
                    <p class="tg-kpi-nota">Llevas {{ F::numero($d['ventas']['unidades']) }} ({{ F::pct($eq['avance_pct']) }}).
                        {{ $d['ventas']['unidades'] >= $eq['unidades'] ? 'Ya cubriste los gastos fijos del mes.' : 'Te faltan '.F::numero($eq['unidades'] - $d['ventas']['unidades']).' para cubrir los gastos fijos.' }}</p>
                    <div class="fz-progreso {{ $eq['avance_pct'] >= 100 ? 'lleno' : '' }}"><span style="width: {{ min(100, $eq['avance_pct']) }}%"></span></div>
                    <div class="fz-datos">
                        <div class="fz-dato">Gastos fijos del mes<b>{{ F::dinero($eq['fijos']) }}</b></div>
                        <div class="fz-dato">Ventas necesarias<b>{{ F::dinero($eq['ventas']) }}</b></div>
                        <div class="fz-dato">De cada venta queda para los fijos<b>{{ F::pct($eq['margen_pct']) }}</b></div>
                        <div class="fz-dato">Costos que suben con las ventas<b>{{ F::dinero($eq['variables']) }}</b></div>
                    </div>
                    <p class="tg-nota">Fórmula: gastos fijos ÷ % que queda de cada venta después del costo de la camiseta, comisiones, transporte y gastos variables.</p>
                @elseif ($eq['estado'] === 'sin_fijos')
                    <p class="tg-vacio">Registra tus gastos fijos (arriendo, servicios, básicos de asesoras…) para calcular cuántas camisetas necesitas vender.</p>
                    <p style="text-align:center"><a class="fz-btn primario" href="{{ route('admin.ventas_asesor.finanzas.configuracion') }}">Configurar gastos fijos</a></p>
                @elseif ($eq['estado'] === 'sin_margen')
                    <p class="fz-aviso error">Con estos precios y costos no hay punto de equilibrio: después del costo de cada camiseta y los gastos variables no queda nada para pagar los gastos fijos ({{ F::pct($eq['margen_pct']) }}).</p>
                @else
                    <p class="tg-vacio">Sin ventas en el mes: gastos fijos {{ F::dinero($eq['fijos']) }}.</p>
                @endif
            </section>
        </div>

        {{-- Asesoras --}}
        <section class="tg-card tg-mt" data-seccion="asesoras">
            <div class="tg-sec-cab">
                <h2 class="tg-sec-titulo">Asesoras: lo que deja cada una</h2>
                <span class="tg-sec-sub">Ganancia bruta que generó − comisión − básico, pagos fijos y bonos − carga prestacional</span>
            </div>

            @if ($d['asesoras']['filas'] === [] && $d['asesoras']['sin_asesora'] === null)
                <p class="tg-vacio">No hay asesoras ni ventas en este mes.</p>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla">
                        <thead>
                            <tr>
                                <th>Asesora</th><th>Cómo se le paga</th><th class="n">Camisetas</th><th class="n">Ganancia bruta</th><th class="n">Comisión</th>
                                <th class="n">Básico y fijos</th><th class="n">Carga</th><th class="n">Deja a la empresa</th><th class="n">Pagado</th><th class="n">Saldo por pagar</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($d['asesoras']['filas'] as $a)
                                <tr data-asesora="{{ $a['ficha_id'] }}">
                                    <td><a class="tg-link" href="{{ route('admin.ventas_asesor.asesores.index', ['asesor' => $a['ficha_id'], 'pago_mes' => $mes->clave]) }}#pago">{{ $a['nombre'] }}</a>@unless ($a['activo']) <span class="tg-pill">Inactiva</span>@endunless</td>
                                    <td>{!! $a['tipo'] ? e($a['tipo']) : '<span class="fz-estado parcial">Sin configurar</span>' !!}</td>
                                    <td class="n">{{ F::numero($a['unidades']) }}</td>
                                    <td class="n">{{ F::dinero($a['bruta']) }}</td>
                                    <td class="n">{{ F::dinero($a['comision']) }}</td>
                                    <td class="n">{{ F::dinero($a['fijo']) }}@if ($a['bonos'] != 0)<span class="fz-sub-tabla">+ {{ F::dinero($a['bonos']) }} en bonos</span>@endif</td>
                                    <td class="n">{{ F::dinero($a['carga']) }}</td>
                                    <td class="n tg-fuerte {{ $a['deja'] < 0 ? 'tg-rojo' : 'tg-verde' }}">{{ $signo($a['deja']) }}</td>
                                    <td class="n">{{ F::dinero($a['pagado']) }}</td>
                                    <td class="n tg-fuerte">{{ $signo($a['saldo']) }}</td>
                                </tr>
                            @endforeach
                            @if ($d['asesoras']['sin_asesora'])
                                <tr>
                                    <td class="tg-gris">Sin asesora (autoservicio y empresa)</td><td class="tg-gris">—</td>
                                    <td class="n">{{ F::numero($d['asesoras']['sin_asesora']['unidades']) }}</td>
                                    <td class="n">{{ F::dinero($d['asesoras']['sin_asesora']['bruta']) }}</td>
                                    <td class="n">—</td><td class="n">—</td><td class="n">—</td>
                                    <td class="n tg-fuerte tg-verde">{{ F::dinero($d['asesoras']['sin_asesora']['bruta']) }}</td>
                                    <td class="n">—</td><td class="n">—</td>
                                </tr>
                            @endif
                        </tbody>
                    </table>
                </div>
                <p class="tg-nota">El pago de cada asesora se configura en su ficha (Ventas Asesor › Asesores › «Pago a la asesora»). «Pagado» = pagos registrados para este mes + comisiones pagadas por liquidación.</p>
            @endif
        </section>

        <div class="tg-2col tg-mt">
            {{-- Perdidas y riesgos --}}
            <section class="tg-card" data-seccion="perdidas">
                <div class="tg-sec-cab">
                    <h2 class="tg-sec-titulo">Pérdidas y riesgos</h2>
                    <a class="tg-link" href="{{ route('admin.ventas_asesor.finanzas.gastos', ['mes' => $mes->clave]) }}">Registrar una pérdida →</a>
                </div>
                <div class="fz-lineas">
                    @foreach ($d['pierdo']['lineas'] as $l)
                        <div class="fz-linea pierde"><span>{{ $l['etiqueta'] }}<small>{{ $l['nota'] }}</small></span><span class="p"></span><span class="v">{{ F::dinero($l['valor']) }}</span></div>
                    @endforeach
                    @foreach ($d['pierdo']['registradas'] as $g)
                        <div class="fz-linea"><span class="tg-gris">· {{ $g->descripcion }}<small>{{ $g->categoria->nombre }}</small></span><span class="p"></span><span class="v tg-gris">{{ F::dinero($g->valor) }}</span></div>
                    @endforeach
                    <div class="fz-linea grupo"><span>En riesgo (no suma todavía)</span></div>
                    @foreach ($d['pierdo']['riesgo'] as $r)
                        <div class="fz-linea"><span>{{ $r['etiqueta'] }}<small>{{ $r['detalle'] }}</small></span><span class="p"></span><span class="v">{{ F::dinero($r['valor']) }}</span></div>
                    @endforeach
                </div>
            </section>

            {{-- Caja del mes --}}
            <section class="tg-card" data-seccion="caja">
                <div class="tg-sec-cab">
                    <h2 class="tg-sec-titulo">Caja del mes</h2>
                    <span class="tg-sec-sub">Por el día en que se movió la plata</span>
                </div>
                <div class="fz-lineas">
                    <div class="fz-linea grupo"><span>Entró</span></div>
                    @forelse ($d['caja']['entradas'] as $medio => $valor)
                        <div class="fz-linea entra"><span>Pagos de clientes · {{ $medios[$medio] ?? ucfirst(str_replace('_', ' ', (string) $medio)) }}</span><span class="p"></span><span class="v">{{ F::dinero($valor) }}</span></div>
                    @empty
                        <div class="fz-linea"><span class="tg-gris">Sin pagos de clientes confirmados en el mes</span><span class="p"></span><span class="v">{{ F::dinero(0) }}</span></div>
                    @endforelse
                    <div class="fz-linea grupo"><span>Salió</span></div>
                    @foreach ($d['caja']['salidas'] as $s)
                        <div class="fz-linea sale"><span>{{ $s['etiqueta'] }}</span><span class="p"></span><span class="v">− {{ F::dinero($s['valor']) }}</span></div>
                    @endforeach
                    <div class="fz-linea total {{ $d['sobra']['caja'] < 0 ? 'negativo' : '' }}"><span>Quedó en caja</span><span class="p"></span><span class="v">{{ $signo($d['sobra']['caja']) }}</span></div>
                </div>
                <p class="tg-nota">Las compras de tela, talleres y mercancía, las inversiones y los retiros del dueño salen de la caja pero no son gasto del mes: el costo de cada camiseta ya está en «Lo que sale».</p>
            </section>
        </div>

        <p class="tg-nota">
            Reglas: pedidos válidos (sin cancelados, cerrados ni fraude) creados en el mes, hora de Bogotá — las mismas del Tablero gerencial.
            Costo = costo de cada camiseta guardado al vender. Básico de asesoras = del mes completo, por los días en que rige su esquema.
            Gastos fijos sin registrar = su valor estimado (por eso la utilidad sale «estimada»).
        </p>
    </div>
</x-admin::layouts>
