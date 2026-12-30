{{-- Doc. 38 — Gastos del mes: gastos fijos (sin registrar / por pagar / pagados), otros gastos, pérdidas y compras, y por categoría. --}}
@php
    use ByLopez\VentasAsesor\Models\FinGasto;
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $r = $datos['resumen'];
    $puedeRegistrar = ! $mes->antesDelControl() && MesFinanzas::distancia(MesFinanzas::actual()->clave, $mes->clave) <= 2;
    $estados = ['sin_registrar' => 'Sin registrar', 'pendiente' => 'Por pagar', 'pagado' => 'Pagado', 'no_aplica' => 'No aplica', 'anulado' => 'Anulado'];
    $perdidaInicial = $categorias->firstWhere('tipo', CatalogoFinanzas::PERDIDA)?->id;
    $otrosVivos = $datos['otros']->where('estado', '!=', FinGasto::ANULADO);
    $anulados = $datos['otros']->where('estado', FinGasto::ANULADO)->concat(collect($datos['fijos'])->flatMap(fn ($f) => $f['anulados']))->sortByDesc('anulado_en')->values();
    $fecha = fn ($f) => $f ? $f->format('d/m/Y') : '—';
    $tipoClase = fn (string $t) => $t === CatalogoFinanzas::PERDIDA ? 'perdida' : (in_array($t, CatalogoFinanzas::SOLO_CAJA, true) ? 'caja' : '');
@endphp

@push('styles')
    @include('ventasasesor::admin.tableros.estilos')
    @include('ventasasesor::admin.finanzas.estilos')
@endpush

@include('corteconfeccion::admin.partials.moneda')

<x-admin::layouts>
    <x-slot:title>Gastos del mes</x-slot>

    <div class="tg fz" data-finanzas="gastos" data-mes="{{ $mes->clave }}">
        @include('ventasasesor::admin.finanzas.encabezado', ['titulo' => 'Gastos del mes', 'subtitulo' => 'Arriendo, servicios, nómina, pérdidas y compras'])

        @if ($mes->antesDelControl())
            <p class="fz-nota-info">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'info'])<span>El control de gastos empieza en <b>{{ MesFinanzas::de(MesFinanzas::inicioControl())->etiqueta() }}</b>. Elige ese mes o uno posterior para registrar gastos.
                <a class="tg-link" href="{{ route('admin.ventas_asesor.finanzas.gastos', ['mes' => MesFinanzas::inicioControl()]) }}">Ir a {{ MesFinanzas::de(MesFinanzas::inicioControl())->etiqueta() }} →</a></span></p>
        @elseif (! $puedeRegistrar)
            <p class="fz-nota-info">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'info'])<span>Los gastos se registran hasta dos meses adelante. Este mes solo se puede consultar.</span></p>
        @endif

        {{-- Resumen del mes --}}
        <div class="fz-minis" data-seccion="resumen">
            <div class="fz-mini e-sale">
                <span class="fz-mini-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'gastos'])</span>
                <div class="fz-mini-texto">
                    <span class="fz-mini-label">Gastos del mes</span>
                    <span class="fz-mini-valor" data-kpi="gastos">{{ F::dinero($r['resultado']) }}</span>
                    <span class="fz-mini-nota">Restan de la utilidad{{ $r['sin_registrar']['valor'] > 0 ? ' (incluye estimados)' : '' }}</span>
                </div>
            </div>
            <div class="fz-mini e-sobra">
                <span class="fz-mini-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'check'])</span>
                <div class="fz-mini-texto">
                    <span class="fz-mini-label">Pagado</span>
                    <span class="fz-mini-valor" data-kpi="pagado">{{ F::dinero($r['pagado']) }}</span>
                    <span class="fz-mini-nota">Ya salió de la caja</span>
                </div>
            </div>
            <div class="fz-mini e-entra">
                <span class="fz-mini-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'reloj'])</span>
                <div class="fz-mini-texto">
                    <span class="fz-mini-label">Por pagar</span>
                    <span class="fz-mini-valor" data-kpi="pendiente">{{ F::dinero($r['pendiente']) }}</span>
                    <span class="fz-mini-nota">Registrado, falta pagarlo</span>
                </div>
            </div>
            <div class="fz-mini {{ $r['sin_registrar']['cantidad'] > 0 ? 'e-pierdo' : 'e-sobra' }}">
                <span class="fz-mini-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => $r['sin_registrar']['cantidad'] > 0 ? 'alerta' : 'check'])</span>
                <div class="fz-mini-texto">
                    <span class="fz-mini-label">Fijos sin registrar</span>
                    <span class="fz-mini-valor" data-kpi="sin-registrar">{{ $r['sin_registrar']['cantidad'] }}</span>
                    <span class="fz-mini-nota">{{ $r['sin_registrar']['cantidad'] > 0 ? 'Se cuentan por '.F::dinero($r['sin_registrar']['valor']).' (estimado)' : 'Todo registrado' }}</span>
                </div>
            </div>
        </div>

        @if ($r['solo_caja'] > 0)
            <p class="fz-nota-info">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'info'])<span>Además, {{ F::dinero($r['solo_caja']) }} en compras de inventario, inversiones o retiros: salen de la caja pero no restan de la utilidad.{{ $r['solo_caja_pendiente'] > 0 ? ' De eso, '.F::dinero($r['solo_caja_pendiente']).' está por pagar.' : '' }}</span></p>
        @endif

        {{-- Gastos fijos --}}
        <section class="tg-card tg-mt" data-seccion="fijos">
            <div class="tg-sec-cab">
                <h2 class="tg-sec-titulo">Gastos fijos de {{ mb_strtolower($mes->etiqueta()) }}</h2>
                <a class="tg-link" href="{{ route('admin.ventas_asesor.finanzas.configuracion') }}#fijos">Configurar gastos fijos →</a>
            </div>

            @if ($datos['fijos'] === [])
                <div class="fz-vacio-accion">
                    <p>No hay gastos fijos para {{ mb_strtolower($mes->etiqueta()) }}. Configura una sola vez el arriendo, los servicios, el internet o el contador, y aparecerán aquí cada mes para registrarlos.</p>
                    <a class="fz-btn primario grande" href="{{ route('admin.ventas_asesor.finanzas.configuracion') }}#fijos">Configurar gastos fijos</a>
                </div>
            @else
                @php
                    $conteo = collect($datos['fijos'])->countBy('estado');
                    $aplican = count($datos['fijos']) - (int) ($conteo['no_aplica'] ?? 0);
                    $iconoEstado = ['sin_registrar' => 'alerta', 'pendiente' => 'reloj', 'pagado' => 'check', 'no_aplica' => 'menos'];
                @endphp
                {{-- Cuántos van pagados: una barra con un tramo por estado --}}
                <div class="fz-medidor" data-medidor="fijos">
                    <div class="fz-medidor-txt">
                        <span>Llevas <b>{{ (int) ($conteo['pagado'] ?? 0) }} de {{ $aplican }}</b> gastos fijos pagados este mes</span>
                        @if (($conteo['sin_registrar'] ?? 0) > 0)<span class="tg-fuerte" style="color:var(--fz-ambar)">Faltan {{ (int) $conteo['sin_registrar'] }} por registrar</span>@endif
                    </div>
                    <div class="fz-medidor-barra" role="img" aria-label="Estado de los gastos fijos del mes">
                        @foreach ([['pagado', '#16a34a'], ['pendiente', '#0ea5e9'], ['sin_registrar', '#f59e0b'], ['no_aplica', '#cbd5e1']] as [$clave, $colorTramo])
                            @if (($conteo[$clave] ?? 0) > 0)<i style="--p: {{ $conteo[$clave] }}; --c: {{ $colorTramo }}" title="{{ $estados[$clave] }}: {{ $conteo[$clave] }}"></i>@endif
                        @endforeach
                    </div>
                    <div class="fz-medidor-ley">
                        @foreach ([['pagado', '#16a34a'], ['pendiente', '#0ea5e9'], ['sin_registrar', '#f59e0b'], ['no_aplica', '#cbd5e1']] as [$clave, $colorTramo])
                            @if (($conteo[$clave] ?? 0) > 0)<span style="--c: {{ $colorTramo }}"><i class="fz-punto"></i>{{ $estados[$clave] }} · {{ $conteo[$clave] }}</span>@endif
                        @endforeach
                    </div>
                </div>

                <div class="tg-tabla-caja">
                    <table class="tg-tabla fz-tabla-r">
                        <thead><tr><th>Gasto</th><th class="n">Valor</th><th>Estado</th><th class="n">Acciones</th></tr></thead>
                        <tbody>
                            @foreach ($datos['fijos'] as $f)
                                @php($p = $f['plantilla'])
                                @php($g = $f['gasto'])
                                <tr data-fijo="{{ $p->id }}" data-estado="{{ $f['estado'] }}">
                                    <td class="fz-sin-rotulo">
                                        <div class="fz-celda-nombre">
                                            <span class="fz-estado-ic fz-e-{{ $f['estado'] }}">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => $iconoEstado[$f['estado']] ?? 'menos'])</span>
                                            <div><span class="tg-fuerte">{{ $p->nombre }}</span><span class="fz-sub-tabla">Día {{ $p->dia_pago }} · {{ $p->categoria->nombre }}{{ $p->proveedor ? ' · '.$p->proveedor : '' }}{{ $p->cada_meses > 1 ? ' · '.mb_strtolower($p->etiquetaFrecuencia()) : '' }}</span></div>
                                        </div>
                                    </td>
                                    <td class="n" data-label="Valor">{{ F::dinero($f['valor']) }}@if ($f['estado'] === 'sin_registrar')<span class="fz-sub-tabla">estimado</span>@endif</td>
                                    <td data-label="Estado">
                                        <span class="fz-estado {{ $f['estado'] }}">{{ $estados[$f['estado']] ?? $f['estado'] }}</span>
                                        @if ($g?->estado === FinGasto::PAGADO)<span class="fz-sub-tabla">{{ $fecha($g->fecha_pago) }} · {{ $g->etiquetaMedio() }}</span>@endif
                                        @if ($g?->estado === FinGasto::NO_APLICA && $g->nota)<span class="fz-sub-tabla">{{ $g->nota }}</span>@endif
                                    </td>
                                    <td class="n fz-celda-acc fz-sin-rotulo">
                                        <div class="fz-acciones">
                                            @if ($g?->soporte_ruta)<a class="fz-btn" href="{{ route('admin.ventas_asesor.finanzas.gastos.soporte', ['gasto' => $g->id]) }}" target="_blank" rel="noopener">Soporte</a>@endif

                                            @if ($puedeRegistrar)
                                                @if ($f['estado'] === 'sin_registrar')
                                                    @include('ventasasesor::admin.finanzas.partials.modal-gasto', ['id' => 'fijo-'.$p->id, 'fijo' => $p, 'boton' => 'Registrar', 'botonClase' => 'primario'])
                                                    @include('ventasasesor::admin.finanzas.partials.modal-motivo', [
                                                        'id' => 'noaplica-'.$p->id,
                                                        'accion' => route('admin.ventas_asesor.finanzas.gastos_fijos.no_aplica', ['fijo' => $p->id]),
                                                        'boton' => 'No aplica', 'botonClase' => '',
                                                        'titulo' => '«'.$p->nombre.'» no aplica en '.mb_strtolower($mes->etiqueta()),
                                                        'texto' => 'Úsalo cuando este mes no hay que pagarlo (por ejemplo, una factura bimestral que llegó el mes pasado). Deja de contarse como estimado.',
                                                        'etiqueta' => '¿Por qué no aplica?', 'confirmar' => 'Marcar «no aplica»',
                                                        'ocultos' => ['periodo' => $mes->clave], 'conClave' => true,
                                                    ])
                                                @elseif ($f['estado'] === FinGasto::PENDIENTE)
                                                    @include('ventasasesor::admin.finanzas.partials.modal-pagar', ['gasto' => $g])
                                                @endif
                                            @endif

                                            @if ($g && $f['estado'] !== 'sin_registrar')
                                                @include('ventasasesor::admin.finanzas.partials.modal-motivo', [
                                                    'id' => 'anular-'.$g->id,
                                                    'accion' => route('admin.ventas_asesor.finanzas.gastos.anular', ['gasto' => $g->id]),
                                                    'boton' => $f['estado'] === FinGasto::NO_APLICA ? 'Deshacer' : 'Anular',
                                                    'titulo' => ($f['estado'] === FinGasto::NO_APLICA ? 'Deshacer «no aplica» de «' : 'Anular «').$g->descripcion.'»',
                                                    'texto' => $f['estado'] === FinGasto::NO_APLICA
                                                        ? 'El gasto fijo vuelve a quedar «sin registrar» en este mes.'
                                                        : 'El registro no se borra: queda anulado en el historial y el gasto fijo vuelve a «sin registrar» para registrarlo con el valor correcto.'.($g->soporte_ruta ? ' Su comprobante queda libre para usarlo de nuevo.' : ''),
                                                    'confirmar' => $f['estado'] === FinGasto::NO_APLICA ? 'Deshacer' : 'Anular gasto',
                                                ])
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Otros gastos --}}
        <section class="tg-card tg-mt" data-seccion="otros">
            <div class="tg-sec-cab">
                <div>
                    <h2 class="tg-sec-titulo">Otros gastos, pérdidas y compras</h2>
                    <span class="tg-sec-sub">Publicidad, empaques, robos, daños, compras de tela…</span>
                </div>
                @if ($puedeRegistrar)
                    <div class="fz-sec-acciones">
                        @include('ventasasesor::admin.finanzas.partials.modal-gasto', ['id' => 'gasto-nuevo', 'boton' => '+ Registrar gasto', 'botonClase' => 'primario grande'])
                        @if ($perdidaInicial)
                            @include('ventasasesor::admin.finanzas.partials.modal-gasto', ['id' => 'perdida-nueva', 'boton' => '+ Registrar pérdida', 'botonClase' => 'peligro grande',
                                'categoriaInicial' => $perdidaInicial, 'titulo' => 'Registrar pérdida', 'pagadoPorDefecto' => false,
                                'etiquetaSoporte' => 'Foto o soporte de la pérdida (opcional)'])
                        @endif
                    </div>
                @endif
            </div>

            @if ($otrosVivos->isEmpty())
                <div class="fz-vacio-ilu">
                    <span class="fz-vacio-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'caja'])</span>
                    <p class="tg-vacio">No hay otros gastos registrados en {{ mb_strtolower($mes->etiqueta()) }}. Aquí van la publicidad, los empaques, las compras de tela y las pérdidas (robos, daños).</p>
                </div>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla fz-tabla-r">
                        <thead><tr><th>Gasto</th><th>Tipo</th><th class="n">Valor</th><th>Estado</th><th class="n">Acciones</th></tr></thead>
                        <tbody>
                            @foreach ($otrosVivos as $g)
                                <tr data-gasto="{{ $g->id }}" data-estado="{{ $g->estado }}" @if ($g->categoria->tipo === CatalogoFinanzas::PERDIDA) data-perdida="1" @endif>
                                    <td class="fz-sin-rotulo"><span class="tg-fuerte">{{ $g->descripcion }}</span><span class="fz-sub-tabla">{{ $g->categoria->nombre }}{{ $g->proveedor ? ' · '.$g->proveedor : '' }}</span></td>
                                    <td data-label="Tipo"><span class="fz-tipo {{ $tipoClase($g->categoria->tipo) }}">{{ $g->categoria->etiquetaTipo() }}</span></td>
                                    <td class="n" data-label="Valor">{{ F::dinero($g->valor) }}</td>
                                    <td data-label="Estado">
                                        @if ($g->estado === FinGasto::PENDIENTE && $g->categoria->tipo === CatalogoFinanzas::PERDIDA)
                                            {{-- Una perdida no se «paga»: queda registrada (resta de la utilidad) sin contar como deuda. --}}
                                            <span class="fz-estado registrado">Registrada</span>
                                        @else
                                            <span class="fz-estado {{ $g->estado }}">{{ $estados[$g->estado] ?? $g->estado }}</span>
                                        @endif
                                        @if ($g->estado === FinGasto::PAGADO)<span class="fz-sub-tabla">{{ $fecha($g->fecha_pago) }} · {{ $g->etiquetaMedio() }}</span>@endif
                                    </td>
                                    <td class="n fz-celda-acc fz-sin-rotulo">
                                        <div class="fz-acciones">
                                            @if ($g->soporte_ruta)<a class="fz-btn" href="{{ route('admin.ventas_asesor.finanzas.gastos.soporte', ['gasto' => $g->id]) }}" target="_blank" rel="noopener">Soporte</a>@endif
                                            @if ($puedeRegistrar && $g->estado === FinGasto::PENDIENTE && $g->categoria->tipo !== CatalogoFinanzas::PERDIDA)
                                                @include('ventasasesor::admin.finanzas.partials.modal-pagar', ['gasto' => $g])
                                            @endif
                                            @include('ventasasesor::admin.finanzas.partials.modal-motivo', [
                                                'id' => 'anular-'.$g->id,
                                                'accion' => route('admin.ventas_asesor.finanzas.gastos.anular', ['gasto' => $g->id]),
                                                'boton' => 'Anular',
                                                'titulo' => 'Anular «'.$g->descripcion.'»',
                                                'texto' => 'El registro no se borra: queda anulado en el historial y deja de contar en las cifras del mes.'.($g->soporte_ruta ? ' Su comprobante queda libre para usarlo de nuevo.' : ''),
                                                'confirmar' => 'Anular gasto',
                                            ])
                                        </div>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Por categoria --}}
        <section class="tg-card tg-mt" data-seccion="categorias">
            <input type="checkbox" id="acc-gastos-categorias" class="fz-acc-chk" aria-label="Mostrar u ocultar «Por categoría»">
            <div class="tg-sec-cab fz-acc-top">
                <label for="acc-gastos-categorias" class="fz-acc-cab">
                    <span>
                        <span class="tg-sec-titulo">Por categoría</span>
                        <span class="tg-sec-sub">Registrado + estimado frente al presupuesto mensual</span>
                        <span class="fz-acc-resumen">Toca para ver las {{ count($r['por_categoria']) }} categorías</span>
                    </span>
                    <span class="fz-acc-chev">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'abajo'])</span>
                </label>
            </div>
            <div class="fz-acc-cuerpo">

            @if ($r['por_categoria'] === [])
                <div class="fz-vacio-ilu">
                    <span class="fz-vacio-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'meta'])</span>
                    <p class="tg-vacio">Sin gastos en este mes. Puedes ponerle un presupuesto mensual a cada categoría en Configuración.</p>
                </div>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla fz-tabla-r">
                        <thead><tr><th>Categoría</th><th>Tipo</th><th class="n">Registrado</th><th class="n">Estimado</th><th class="n">Presupuesto</th><th class="fz-uso">Uso del presupuesto</th></tr></thead>
                        <tbody>
                            @foreach ($r['por_categoria'] as $c)
                                @php($total = $c['registrado'] + $c['estimado'])
                                @php($presupuesto = (float) ($c['categoria']->presupuesto_mensual ?? 0))
                                @php($uso = $presupuesto > 0 ? $total / $presupuesto * 100 : null)
                                <tr>
                                    <td class="tg-fuerte fz-sin-rotulo">{{ $c['categoria']->nombre }}</td>
                                    <td data-label="Tipo"><span class="fz-tipo {{ $tipoClase($c['categoria']->tipo) }}">{{ $c['categoria']->etiquetaTipo() }}</span></td>
                                    <td class="n" data-label="Registrado">{{ F::dinero($c['registrado']) }}</td>
                                    <td class="n tg-gris" data-label="Estimado">{{ $c['estimado'] > 0 ? F::dinero($c['estimado']) : '—' }}</td>
                                    <td class="n" data-label="Presupuesto">{{ $presupuesto > 0 ? F::dinero($presupuesto) : '—' }}</td>
                                    <td class="fz-uso fz-ancho" data-label="Uso del presupuesto">
                                        @if ($uso !== null)
                                            <div class="tg-barra" style="--tg-barra: {{ $uso > 100 ? '#dc2626' : ($uso > 85 ? '#f59e0b' : '#16a34a') }}"><span style="width: {{ min(100, round($uso, 1)) }}%"></span></div>
                                            <span class="fz-sub-tabla {{ $uso > 100 ? 'tg-rojo' : '' }}">{{ F::pct($uso) }}{{ $uso > 100 ? ' · te pasaste '.F::dinero($total - $presupuesto) : '' }}</span>
                                        @else
                                            <span class="tg-gris">Sin presupuesto</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            </div>
        </section>

        @if ($anulados->isNotEmpty())
            <section class="tg-card tg-mt" data-seccion="anulados">
                <details class="fz-detalles">
                    <summary>Ver anulados de este mes ({{ $anulados->count() }})</summary>
                    <div class="tg-tabla-caja tg-mt">
                        <table class="tg-tabla fz-tabla-r">
                            <thead><tr><th>Gasto</th><th class="n">Valor</th><th>Anulado</th><th>Motivo</th></tr></thead>
                            <tbody>
                                @foreach ($anulados as $g)
                                    <tr class="fz-fila-anulada">
                                        <td class="fz-sin-rotulo">{{ $g->descripcion }}<span class="fz-sub-tabla">{{ $g->categoria->nombre }}</span></td>
                                        <td class="n" data-label="Valor">{{ F::dinero($g->valor) }}</td>
                                        <td data-label="Anulado">{{ $g->anulado_en?->setTimezone(MesFinanzas::ZONA)->format('d/m/Y h:i A') }}<span class="fz-sub-tabla">{{ $g->anulado_por_name_snapshot }}</span></td>
                                        <td data-label="Motivo">{{ $g->motivo_anulacion }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            </section>
        @endif

        <p class="tg-nota">
            Cada gasto cuenta en el mes al que corresponde (utilidad) y en la fecha en que se pagó (caja). Un gasto no se edita ni se borra:
            si quedó mal, se anula con un motivo y se registra de nuevo. Los gastos fijos sin registrar se cuentan con su valor estimado
            para que la utilidad del mes no se vea mejor de lo que es.
        </p>
    </div>
</x-admin::layouts>
