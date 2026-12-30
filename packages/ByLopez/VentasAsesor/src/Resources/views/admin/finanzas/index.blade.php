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
    $medios = \ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas::MEDIOS + ['contraentrega' => 'Contra entrega'];
    $margen = $d['sobra']['margen'];
    $estimada = (bool) $d['sobra']['estimada'];
    $tono = $ingresos <= 0 ? 'neutro' : ($utilidad >= 0 ? 'sobra' : 'falta');

    // Un color estable por concepto: la barra, la leyenda y el detalle lo repiten mes a mes.
    $colores = [
        'costo' => '#475569', 'comision' => '#4f46e5', 'asesoras_fijo' => '#0ea5e9', 'asesoras_carga' => '#7dd3fc', 'asesoras_bonos' => '#a5b4fc',
        'transporte' => '#14b8a6', 'gasto_fijo' => '#8b5cf6', 'gasto_personal' => '#c4b5fd', 'gasto_variable' => '#f59e0b', 'gasto_financiero' => '#ec4899',
        'gasto_impuestos' => '#fb923c', 'gasto_perdida' => '#f87171', 'devoluciones' => '#dc2626', 'defectuosas' => '#ef4444', 'perdidas' => '#f87171',
    ];
    $claveDe = collect(array_merge($d['sale']['lineas'], $d['pierdo']['lineas']))->pluck('clave', 'etiqueta');
    $color = fn (string $clave) => $colores[$clave] ?? '#94a3b8';
    $segmentos = collect($d['destino'])->map(fn ($f) => $f + [
        'color' => $f['tono'] === 'utilidad' ? '#16a34a' : ($claveDe->has($f['etiqueta']) ? $color((string) $claveDe->get($f['etiqueta'])) : '#dc2626'),
        'ancho' => max(0.0, (float) $f['valor']),
    ]);
    $anchoTotal = max(1.0, (float) $segmentos->sum('ancho'));

    // Lo que hay que resolver va en un solo cuadro; lo informativo, en una línea aparte.
    $alertas = array_values(array_filter($d['avisos'], fn ($a) => $a['tono'] === 'alerta'));
    $infos = array_values(array_filter($d['avisos'], fn ($a) => $a['tono'] !== 'alerta'));

    $subHero = match (true) {
        $ingresos <= 0 => 'Cuando haya ventas en el mes verás aquí cuánto te queda de cada $ 100.',
        $estimada && $alertas !== [] => 'Es una cifra estimada: mira lo que hay por revisar para que quede exacta.',
        $estimada => 'Es una cifra estimada porque el mes sigue en curso.',
        default => 'Es una cifra real: el mes está cerrado y sus gastos están registrados.',
    };

    $iniciales = fn (string $n) => mb_strtoupper(collect(preg_split('/\s+/u', trim($n), -1, PREG_SPLIT_NO_EMPTY))->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
    $paleta = [['#dbeafe', '#1e40af'], ['#fce7f3', '#9d174d'], ['#dcfce7', '#166534'], ['#fef3c7', '#92400e'], ['#ede9fe', '#5b21b6'], ['#cffafe', '#155e75']];
    $filasAsesoras = collect($d['asesoras']['filas']);
@endphp

@push('styles')
    @include('ventasasesor::admin.tableros.estilos')
    @include('ventasasesor::admin.finanzas.estilos')
@endpush

<x-admin::layouts>
    <x-slot:title>Finanzas del mes</x-slot>

    <div class="tg fz" data-finanzas="mes" data-mes="{{ $mes->clave }}">
        @include('ventasasesor::admin.finanzas.encabezado', ['titulo' => 'Finanzas del mes', 'subtitulo' => 'Las cuatro preguntas del negocio'])

        {{-- La respuesta en una frase y a dónde va cada peso --}}
        <section class="fz-hero {{ $tono }}" data-seccion="resumen">
            <div class="fz-hero-top">
                <span class="fz-hero-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => $tono === 'sobra' ? 'brillo' : ($tono === 'falta' ? 'pierdo' : 'finanzas')])</span>
                <div>
                    <p class="fz-hero-etiqueta">{{ $mes->etiqueta() }} · {{ $estimada ? 'cifras estimadas' : 'cifras reales' }}</p>
                    <p class="fz-hero-titulo">
                        @if ($ingresos <= 0)
                            Este mes todavía no hay ventas
                        @elseif ($utilidad >= 0)
                            De cada <b>$ 100</b> que entran, te quedan <b>$ {{ F::numero((float) $margen, 1) }}</b>
                        @else
                            Estás perdiendo <b>$ {{ F::numero(abs((float) $margen), 1) }}</b> de cada $ 100 que entran
                        @endif
                    </p>
                    <p class="fz-hero-sub">{{ $subHero }}</p>
                </div>
            </div>

            @if ($ingresos > 0)
                <div data-seccion="destino">
                    <p class="fz-flujo-tit">¿A dónde se va cada peso?</p>
                    <div class="fz-flujo" role="img" aria-label="Reparto de cada $ 100 que entran">
                        @foreach ($segmentos as $s)
                            @if ($s['ancho'] > 0)<i style="--p: {{ round($s['ancho'] / $anchoTotal * 100, 2) }}; --c: {{ $s['color'] }}" title="{{ $s['etiqueta'] }}: $ {{ $s['pct'] !== null ? F::numero($s['pct'], 1) : '—' }}"></i>@endif
                        @endforeach
                    </div>
                    <input type="checkbox" id="fz-ley-chk" class="fz-ley-chk" aria-label="Ver todos los conceptos de la barra">
                    <ul class="fz-flujo-leyenda">
                        @foreach ($segmentos as $s)
                            <li style="--c: {{ $s['color'] }}"><span class="fz-punto"></span><span>{{ $s['etiqueta'] }}</span><b>$ {{ $s['pct'] !== null ? F::numero($s['pct'], 1) : '—' }}</b></li>
                        @endforeach
                    </ul>
                    @if ($segmentos->count() > 5)
                        <label for="fz-ley-chk" class="fz-ley-mas">Ver los {{ $segmentos->count() }} conceptos @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'abajo'])</label>
                    @endif
                </div>
            @endif
        </section>

        @foreach ($infos as $a)
            <p class="fz-nota-info">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'info'])<span>{{ $a['texto'] }}</span>@if ($a['enlace'])<a class="tg-link" href="{{ $a['enlace'] }}">Ver →</a>@endif</p>
        @endforeach

        {{-- Lo que hay por revisar (un solo cuadro) --}}
        @if ($alertas !== [])
            <div class="fz-pend" data-seccion="avisos">
                <input type="checkbox" id="fz-pend-chk" class="fz-pend-chk" aria-label="Mostrar u ocultar lo que hay por revisar">
                <label for="fz-pend-chk" class="fz-pend-cab">
                    <span class="fz-pend-num">{{ count($alertas) }}</span>
                    <span>{{ count($alertas) === 1 ? 'Hay 1 cosa por revisar' : 'Hay '.count($alertas).' cosas por revisar' }} para que las cifras sean exactas</span>
                    <span class="fz-pend-ayuda">Toca para verlas</span>
                    @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'abajo', 'clase' => 'fz-pend-chev'])
                </label>
                <div class="fz-pend-cuerpo">
                    @foreach ($alertas as $a)
                        <div class="fz-pend-fila">
                            @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'alerta'])
                            <span>{{ $a['texto'] }}</span>
                            @if ($a['enlace'])<a class="fz-pend-resolver" href="{{ $a['enlace'] }}">Resolver @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'flecha'])</a>@endif
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Las cuatro preguntas --}}
        <div class="fz-preguntas" data-seccion="preguntas">
            <div class="fz-pregunta e-entra" data-pregunta="entra">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'entra'])</span>¿Cuánto entra?<span class="fz-pregunta-num">1</span></div>
                <p class="fz-pregunta-valor">{{ F::dinero($d['entra']['resultado']) }}</p>
                <p class="fz-pregunta-nota">Vendido en el mes: {{ F::numero($d['ventas']['unidades']) }} camisetas en {{ F::numero($d['ventas']['pedidos']) }} pedidos{{ $d['ventas']['envios'] > 0 ? ' + envíos cobrados' : '' }}.</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>Plata recibida en el mes</span><b>{{ F::dinero($d['entra']['caja']) }}</b></div>
            </div>

            <div class="fz-pregunta e-sale" data-pregunta="sale">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'sale'])</span>¿Cuánto sale?<span class="fz-pregunta-num">2</span></div>
                <p class="fz-pregunta-valor">{{ F::dinero($d['sale']['resultado']) }}</p>
                <p class="fz-pregunta-nota">Costo de las camisetas, asesoras, transporte y gastos del mes ({{ $pct($d['sale']['resultado']) }} de lo que entra).</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>Plata pagada en el mes</span><b>{{ F::dinero($d['sale']['caja']) }}</b></div>
            </div>

            <div class="fz-pregunta {{ $utilidad >= 0 ? 'e-sobra' : 'e-falta' }}" data-pregunta="sobra">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'sobra'])</span>¿Cuánto me sobra?<span class="fz-pregunta-num">3</span></div>
                <p class="fz-pregunta-valor" data-utilidad="{{ $utilidad }}">{{ $signo($utilidad) }}</p>
                <p class="fz-pregunta-nota">
                    <span class="fz-estado {{ $estimada ? 'estimado' : 'registrado' }}" data-utilidad-estado="{{ $estimada ? 'estimada' : 'real' }}">{{ $estimada ? 'Utilidad estimada' : 'Utilidad real' }}</span>
                    @if ($margen !== null) · margen {{ F::pct($margen) }} @endif
                </p>
                <p class="fz-pregunta-nota">Lo que entra − lo que sale − lo que se pierde.</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>Quedó en caja (recibido − pagado)</span><b class="{{ $d['sobra']['caja'] < 0 ? 'tg-rojo' : '' }}">{{ $signo($d['sobra']['caja']) }}</b></div>
            </div>

            <div class="fz-pregunta e-pierdo" data-pregunta="pierdo">
                <div class="fz-pregunta-cab"><span class="fz-pregunta-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'pierdo'])</span>¿Cuánto pierdo?<span class="fz-pregunta-num">4</span></div>
                <p class="fz-pregunta-valor">{{ F::dinero($d['pierdo']['total']) }}</p>
                <p class="fz-pregunta-nota">Devoluciones asumidas, prendas perdidas, robos, daños y dinero no recuperado.</p>
                <span class="fz-espacio"></span>
                <div class="fz-pregunta-pie"><span>En riesgo (aún no es pérdida)</span><b>{{ F::dinero(array_sum(array_column($d['pierdo']['riesgo'], 'valor'))) }}</b></div>
            </div>
        </div>

        {{-- De lo que entra a lo que sobra: en computador todo abierto; en celular, un acordeón por grupo --}}
        <div class="fz-det" data-seccion="cascada">
            <div class="fz-det-col fz-det-izq">
                <section class="fz-grupo e-sale" data-grupo="sale" style="order: 2">
                    <input type="checkbox" id="fz-g-sale" class="fz-grupo-chk" aria-label="Mostrar u ocultar lo que sale">
                    <label for="fz-g-sale" class="fz-grupo-cab">
                        <span class="fz-grupo-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'sale'])</span>
                        <span class="fz-grupo-titulo">Lo que sale<small>{{ count($d['sale']['lineas']) }} conceptos: costo, asesoras y gastos</small></span>
                        <span class="fz-grupo-total"><b>− {{ F::dinero($d['sale']['resultado']) }}</b><em>{{ $pct($d['sale']['resultado']) }} de lo que entra</em></span>
                        @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'abajo', 'clase' => 'fz-grupo-chev'])
                    </label>
                    <div class="fz-grupo-cuerpo">
                        <div class="fz-filas">
                            @foreach ($d['sale']['lineas'] as $l)
                                @php $v = (float) $l['valor']; @endphp
                                <div class="fz-fila sale {{ $v <= 0 ? 'cero' : '' }}" data-linea="{{ $l['clave'] }}" style="--c: {{ $color($l['clave']) }}">
                                    <span class="fz-punto"></span>
                                    <span class="fz-fila-texto">{{ $l['etiqueta'] }} @if ($v > 0 || $l['estado'] !== 'registrado')<span class="fz-estado {{ $l['estado'] }}">{{ $estados[$l['estado']] ?? $l['estado'] }}</span>@endif<small>{{ $l['nota'] }}</small></span>
                                    <span class="fz-fila-valor"><b>{{ $v > 0 ? '− '.F::dinero($v) : F::dinero(0) }}</b><em>{{ $pct($v) }}</em></span>
                                    @if ($v > 0 && $ingresos > 0)<span class="fz-fila-barra"><i style="width: {{ min(100, round($v / $ingresos * 100, 1)) }}%"></i></span>@endif
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>
            </div>

            <div class="fz-det-col fz-det-der">
                <section class="fz-grupo e-entra" data-grupo="entra" style="order: 1">
                    <input type="checkbox" id="fz-g-entra" class="fz-grupo-chk" aria-label="Mostrar u ocultar lo que entra">
                    <label for="fz-g-entra" class="fz-grupo-cab">
                        <span class="fz-grupo-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'entra'])</span>
                        <span class="fz-grupo-titulo">Lo que entra<small>Ventas y envíos cobrados</small></span>
                        <span class="fz-grupo-total"><b>{{ F::dinero($ingresos) }}</b><em>{{ F::numero($d['ventas']['unidades']) }} camisetas</em></span>
                        @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'abajo', 'clase' => 'fz-grupo-chev'])
                    </label>
                    <div class="fz-grupo-cuerpo">
                        <div class="fz-filas">
                            <div class="fz-fila entra" style="--c: #2563eb">
                                <span class="fz-punto"></span>
                                <span class="fz-fila-texto">Ventas de camisetas<small>{{ F::numero($d['ventas']['unidades']) }} camisetas vendidas</small></span>
                                <span class="fz-fila-valor"><b>{{ F::dinero($d['ventas']['venta']) }}</b><em>{{ $pct($d['ventas']['venta']) }}</em></span>
                            </div>
                            @if ($d['ventas']['envios'] > 0)
                                <div class="fz-fila entra" style="--c: #93c5fd">
                                    <span class="fz-punto"></span>
                                    <span class="fz-fila-texto">Envíos cobrados a clientes</span>
                                    <span class="fz-fila-valor"><b>{{ F::dinero($d['ventas']['envios']) }}</b><em>{{ $pct($d['ventas']['envios']) }}</em></span>
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

                <section class="fz-grupo e-pierdo" data-grupo="pierde" style="order: 3">
                    <input type="checkbox" id="fz-g-pierde" class="fz-grupo-chk" aria-label="Mostrar u ocultar lo que se pierde">
                    <label for="fz-g-pierde" class="fz-grupo-cab">
                        <span class="fz-grupo-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'pierdo'])</span>
                        <span class="fz-grupo-titulo">Lo que se pierde<small>Devoluciones, prendas perdidas y pérdidas</small></span>
                        <span class="fz-grupo-total"><b>{{ $d['pierdo']['total'] > 0 ? '− ' : '' }}{{ F::dinero($d['pierdo']['total']) }}</b><em>{{ $pct((float) $d['pierdo']['total']) }} de lo que entra</em></span>
                        @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'abajo', 'clase' => 'fz-grupo-chev'])
                    </label>
                    <div class="fz-grupo-cuerpo">
                        <div class="fz-filas">
                            @foreach ($d['pierdo']['lineas'] as $l)
                                @php $v = (float) $l['valor']; @endphp
                                <div class="fz-fila pierde {{ $v <= 0 ? 'cero' : '' }}" data-linea="{{ $l['clave'] }}" style="--c: {{ $color($l['clave']) }}">
                                    <span class="fz-punto"></span>
                                    <span class="fz-fila-texto">{{ $l['etiqueta'] }}<small>{{ $l['nota'] }}</small></span>
                                    <span class="fz-fila-valor"><b>{{ $v > 0 ? '− '.F::dinero($v) : F::dinero(0) }}</b><em>{{ $pct($v) }}</em></span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

                <div class="fz-total {{ $utilidad < 0 ? 'negativo' : '' }}" style="order: 4">
                    <span class="fz-total-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => $utilidad >= 0 ? 'sobra' : 'pierdo'])</span>
                    <span class="fz-total-texto">{{ $utilidad >= 0 ? 'Te sobra' : 'Te falta' }} {{ $estimada ? '(estimado)' : '' }}<small>Entra − sale − se pierde{{ $margen !== null ? ' · margen '.F::pct($margen) : '' }}</small></span>
                    <span class="fz-total-valor">{{ $signo($utilidad) }}</span>
                </div>
            </div>
        </div>

        <div class="tg-2col tg-mt">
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
                    <div class="fz-vacio-ilu">
                        <span class="fz-vacio-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'meta'])</span>
                        <p>Registra tus gastos fijos (arriendo, servicios, básicos de asesoras…) para calcular cuántas camisetas necesitas vender.</p>
                        <a class="fz-btn primario" href="{{ route('admin.ventas_asesor.finanzas.configuracion') }}">Configurar gastos fijos</a>
                    </div>
                @elseif ($eq['estado'] === 'sin_margen')
                    <p class="fz-aviso error">Con estos precios y costos no hay punto de equilibrio: después del costo de cada camiseta y los gastos variables no queda nada para pagar los gastos fijos ({{ F::pct($eq['margen_pct']) }}).</p>
                @else
                    <p class="tg-vacio">Sin ventas en el mes: gastos fijos {{ F::dinero($eq['fijos']) }}.</p>
                @endif
            </section>

            {{-- Caja del mes --}}
            <section class="tg-card" data-seccion="caja">
                <div class="tg-sec-cab">
                    <h2 class="tg-sec-titulo">Caja del mes</h2>
                    <span class="tg-sec-sub">Por el día en que se movió la plata</span>
                </div>
                <div class="fz-filas">
                    <p class="fz-subgrupo" style="margin-top:0">Entró</p>
                    @forelse ($d['caja']['entradas'] as $medio => $valor)
                        <div class="fz-fila sin-punto entra"><span class="fz-fila-texto">Pagos de clientes · {{ $medios[$medio] ?? ucfirst(str_replace('_', ' ', (string) $medio)) }}</span><span class="fz-fila-valor"><b>{{ F::dinero($valor) }}</b></span></div>
                    @empty
                        <div class="fz-fila sin-punto cero"><span class="fz-fila-texto">Sin pagos de clientes confirmados en el mes</span><span class="fz-fila-valor"><b>{{ F::dinero(0) }}</b></span></div>
                    @endforelse
                    <p class="fz-subgrupo">Salió</p>
                    @foreach ($d['caja']['salidas'] as $s)
                        <div class="fz-fila sin-punto"><span class="fz-fila-texto">{{ $s['etiqueta'] }}</span><span class="fz-fila-valor"><b>− {{ F::dinero($s['valor']) }}</b></span></div>
                    @endforeach
                </div>
                <div class="fz-total {{ $d['sobra']['caja'] < 0 ? 'negativo' : '' }}" style="margin-top:14px">
                    <span class="fz-total-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'dinero'])</span>
                    <span class="fz-total-texto">Quedó en caja<small>Lo que entró − lo que salió</small></span>
                    <span class="fz-total-valor">{{ $signo($d['sobra']['caja']) }}</span>
                </div>
                <p class="tg-nota">Las compras de tela, talleres y mercancía, las inversiones y los retiros del dueño salen de la caja pero no son gasto del mes: el costo de cada camiseta ya está en «Lo que sale».</p>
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
                @if ($filasAsesoras->isNotEmpty())
                    <p class="fz-resumen-ases">
                        <span>Pagado a asesoras: <b>{{ F::dinero((float) $filasAsesoras->sum('pagado')) }}</b></span>
                        <span>Por pagar: <b>{{ $signo((float) $filasAsesoras->sum('saldo')) }}</b></span>
                        <span>Dejan a la empresa: <b>{{ $signo((float) $filasAsesoras->sum('deja')) }}</b></span>
                    </p>
                @endif

                <div class="fz-asesoras">
                    @foreach ($d['asesoras']['filas'] as $a)
                        @php
                            [$avFondo, $avTexto] = $paleta[abs(crc32((string) $a['nombre'])) % count($paleta)];
                            $debe = (float) $a['pagado'] + max(0.0, (float) $a['saldo']);
                            $avance = $debe > 0 ? min(100, max(0, (float) $a['pagado'] / $debe * 100)) : 0;
                        @endphp
                        <article class="fz-ases" data-asesora="{{ $a['ficha_id'] }}">
                            <div class="fz-ases-cab">
                                <span class="fz-avatar" style="--av: {{ $avFondo }}; --avt: {{ $avTexto }}">{{ $iniciales((string) $a['nombre']) }}</span>
                                <div style="min-width:0">
                                    <a class="fz-ases-nombre" href="{{ route('admin.ventas_asesor.asesores.index', ['asesor' => $a['ficha_id'], 'pago_mes' => $mes->clave]) }}#pago">{{ $a['nombre'] }}</a>@unless ($a['activo']) <span class="tg-pill">Inactiva</span>@endunless
                                    <span class="fz-ases-tipo">{!! $a['tipo'] ? e($a['tipo']) : '<span class="fz-estado parcial">Sin configurar</span>' !!}</span>
                                </div>
                            </div>

                            <div class="fz-ases-deja {{ $a['deja'] < 0 ? 'negativo' : '' }}">
                                <span>Deja a la empresa</span>
                                <b>{{ $signo((float) $a['deja']) }}</b>
                                <small>De {{ F::dinero($a['bruta']) }} de ganancia bruta · {{ F::numero($a['unidades']) }} camisetas</small>
                            </div>

                            <dl class="fz-ases-datos">
                                <div><dt>Comisión</dt><dd>{{ F::dinero($a['comision']) }}</dd></div>
                                <div><dt>Básico y fijos</dt><dd>{{ F::dinero($a['fijo']) }}@if ($a['bonos'] != 0)<small>+ {{ F::dinero($a['bonos']) }} en bonos</small>@endif</dd></div>
                                <div><dt>Carga prestacional</dt><dd>{{ F::dinero($a['carga']) }}</dd></div>
                                <div><dt>Ganancia bruta</dt><dd>{{ F::dinero($a['bruta']) }}</dd></div>
                            </dl>

                            <div class="fz-ases-pago">
                                <div class="fz-ases-pago-txt"><span>Pagado <b>{{ F::dinero($a['pagado']) }}</b>{{ $debe > 0 ? ' de '.F::dinero($debe) : '' }}</span></div>
                                <div class="fz-progreso pago"><span style="width: {{ round($avance, 1) }}%"></span></div>
                                <div class="fz-ases-pie">
                                    @if ($a['saldo'] > 0)
                                        <span class="fz-estado estimado">Por pagar {{ F::dinero($a['saldo']) }}</span>
                                    @elseif ($a['saldo'] < 0)
                                        <span class="fz-estado parcial">Se le pagó de más {{ F::dinero(abs($a['saldo'])) }}</span>
                                    @else
                                        <span class="fz-estado pagado">Al día</span>
                                    @endif
                                    <a class="tg-link" href="{{ route('admin.ventas_asesor.asesores.index', ['asesor' => $a['ficha_id'], 'pago_mes' => $mes->clave]) }}#pago">Ver su pago →</a>
                                </div>
                            </div>
                        </article>
                    @endforeach

                    @if ($d['asesoras']['sin_asesora'])
                        <article class="fz-ases sin-ases">
                            <div class="fz-ases-cab">
                                <span class="fz-avatar" style="--av: #e2e8f0; --avt: #475569">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'personas'])</span>
                                <div>
                                    <span class="fz-ases-nombre">Sin asesora</span>
                                    <span class="fz-ases-tipo">Autoservicio y empresa</span>
                                </div>
                            </div>
                            <div class="fz-ases-deja">
                                <span>Deja a la empresa</span>
                                <b>{{ F::dinero($d['asesoras']['sin_asesora']['bruta']) }}</b>
                                <small>{{ F::numero($d['asesoras']['sin_asesora']['unidades']) }} camisetas · no pagan comisión</small>
                            </div>
                        </article>
                    @endif
                </div>
                <p class="tg-nota">El pago de cada asesora se configura en su ficha (Ventas Asesor › Asesores › «Pago a la asesora»). «Pagado» = pagos registrados para este mes + comisiones pagadas por liquidación.</p>
            @endif
        </section>

        {{-- Pérdidas y riesgos --}}
        <section class="tg-card tg-mt" data-seccion="perdidas">
            <div class="tg-sec-cab">
                <h2 class="tg-sec-titulo">Pérdidas y riesgos</h2>
                <a class="tg-link" href="{{ route('admin.ventas_asesor.finanzas.gastos', ['mes' => $mes->clave]) }}">Registrar una pérdida →</a>
            </div>
            <div class="fz-doble">
                <div class="perdido">
                    <h3>Pérdidas registradas este mes</h3>
                    <div class="fz-filas">
                        @forelse ($d['pierdo']['registradas'] as $g)
                            <div class="fz-fila sin-punto pierde"><span class="fz-fila-texto">{{ $g->descripcion }}<small>{{ $g->categoria->nombre }}</small></span><span class="fz-fila-valor"><b>{{ F::dinero($g->valor) }}</b></span></div>
                        @empty
                            <div class="fz-fila sin-punto cero"><span class="fz-fila-texto">Ninguna pérdida registrada por ahora<small>Robos, daños o dinero no recuperado se registran en «Gastos del mes».</small></span><span class="fz-fila-valor"><b>{{ F::dinero(0) }}</b></span></div>
                        @endforelse
                    </div>
                </div>
                <div class="riesgo">
                    <h3>En riesgo (no suma todavía)</h3>
                    <div class="fz-filas">
                        @foreach ($d['pierdo']['riesgo'] as $r)
                            <div class="fz-fila sin-punto"><span class="fz-fila-texto">{{ $r['etiqueta'] }}<small>{{ $r['detalle'] }}</small></span><span class="fz-fila-valor"><b>{{ F::dinero($r['valor']) }}</b></span></div>
                        @endforeach
                    </div>
                </div>
            </div>
        </section>

        <details class="tg-nota fz-detalles" style="margin-top:14px">
            <summary>¿Cómo se calculan estas cifras?</summary>
            <p style="margin-top:8px">
                Reglas: pedidos válidos (sin cancelados, cerrados ni fraude) creados en el mes, hora de Bogotá — las mismas del Tablero gerencial.
                Costo = costo de cada camiseta guardado al vender. Básico de asesoras = del mes completo, por los días en que rige su esquema.
                Gastos fijos sin registrar = su valor estimado (por eso la utilidad sale «estimada»).
            </p>
        </details>
    </div>
</x-admin::layouts>
