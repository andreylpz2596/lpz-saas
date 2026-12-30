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
            <div class="fz-avisos"><p class="fz-aviso"><span class="fz-aviso-icono" aria-hidden="true">ℹ</span>
                <span>El control de gastos empieza en <b>{{ MesFinanzas::de(MesFinanzas::inicioControl())->etiqueta() }}</b>. Elige ese mes o uno posterior para registrar gastos.</span>
                <a href="{{ route('admin.ventas_asesor.finanzas.gastos', ['mes' => MesFinanzas::inicioControl()]) }}">Ir a {{ MesFinanzas::de(MesFinanzas::inicioControl())->etiqueta() }} →</a></p></div>
        @elseif (! $puedeRegistrar)
            <div class="fz-avisos"><p class="fz-aviso"><span class="fz-aviso-icono" aria-hidden="true">ℹ</span><span>Los gastos se registran hasta dos meses adelante. Este mes solo se puede consultar.</span></p></div>
        @endif

        {{-- Resumen del mes --}}
        <div class="tg-grid-4 tg-mt" data-seccion="resumen">
            <div class="tg-card tg-kpi tg-mini" style="--tg-acento:#f59e0b">
                <span class="tg-kpi-label">Gastos del mes</span>
                <p class="tg-kpi-valor" data-kpi="gastos">{{ F::dinero($r['resultado']) }}</p>
                <p class="tg-kpi-nota">Restan de la utilidad{{ $r['sin_registrar']['valor'] > 0 ? ' (incluye estimados)' : '' }}</p>
            </div>
            <div class="tg-card tg-kpi tg-mini" style="--tg-acento:#16a34a">
                <span class="tg-kpi-label">Pagado</span>
                <p class="tg-kpi-valor tg-verde" data-kpi="pagado">{{ F::dinero($r['pagado']) }}</p>
                <p class="tg-kpi-nota">Ya salió de la caja</p>
            </div>
            <div class="tg-card tg-kpi tg-mini" style="--tg-acento:#0ea5e9">
                <span class="tg-kpi-label">Por pagar</span>
                <p class="tg-kpi-valor" data-kpi="pendiente">{{ F::dinero($r['pendiente']) }}</p>
                <p class="tg-kpi-nota">Registrado, falta pagarlo</p>
            </div>
            <div class="tg-card tg-kpi tg-mini" style="--tg-acento:{{ $r['sin_registrar']['cantidad'] > 0 ? '#dc2626' : '#16a34a' }}">
                <span class="tg-kpi-label">Fijos sin registrar</span>
                <p class="tg-kpi-valor {{ $r['sin_registrar']['cantidad'] > 0 ? 'tg-rojo' : 'tg-verde' }}" data-kpi="sin-registrar">{{ $r['sin_registrar']['cantidad'] }}</p>
                <p class="tg-kpi-nota">{{ $r['sin_registrar']['cantidad'] > 0 ? 'Se cuentan por '.F::dinero($r['sin_registrar']['valor']).' (estimado)' : 'Todo registrado' }}</p>
            </div>
        </div>

        @if ($r['solo_caja'] > 0)
            <p class="tg-aviso">Además, {{ F::dinero($r['solo_caja']) }} en compras de inventario, inversiones o retiros: salen de la caja pero no restan de la utilidad.{{ $r['solo_caja_pendiente'] > 0 ? ' De eso, '.F::dinero($r['solo_caja_pendiente']).' está por pagar.' : '' }}</p>
        @endif

        {{-- Gastos fijos --}}
        <section class="tg-card tg-mt" data-seccion="fijos">
            <div class="tg-sec-cab">
                <h2 class="tg-sec-titulo">Gastos fijos de {{ mb_strtolower($mes->etiqueta()) }}</h2>
                <a class="tg-link" href="{{ route('admin.ventas_asesor.finanzas.configuracion') }}#fijos">Configurar gastos fijos →</a>
            </div>

            @if ($datos['fijos'] === [])
                <div class="fz-vacio-accion">
                    <p>Aún no tienes gastos fijos. Configura una sola vez el arriendo, los servicios, el internet o el contador, y aparecerán aquí cada mes para registrarlos.</p>
                    <a class="fz-btn primario grande" href="{{ route('admin.ventas_asesor.finanzas.configuracion') }}#fijos">Configurar gastos fijos</a>
                </div>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla">
                        <thead><tr><th>Día</th><th>Gasto</th><th class="n">Valor</th><th>Estado</th><th class="n">Acciones</th></tr></thead>
                        <tbody>
                            @foreach ($datos['fijos'] as $f)
                                @php($p = $f['plantilla'])
                                @php($g = $f['gasto'])
                                <tr data-fijo="{{ $p->id }}" data-estado="{{ $f['estado'] }}">
                                    <td class="tg-gris">{{ $p->dia_pago }}</td>
                                    <td><span class="tg-fuerte">{{ $p->nombre }}</span><span class="fz-sub-tabla">{{ $p->categoria->nombre }}{{ $p->proveedor ? ' · '.$p->proveedor : '' }}{{ $p->cada_meses > 1 ? ' · '.mb_strtolower($p->etiquetaFrecuencia()) : '' }}</span></td>
                                    <td class="n">{{ F::dinero($f['valor']) }}@if ($f['estado'] === 'sin_registrar')<span class="fz-sub-tabla">estimado</span>@endif</td>
                                    <td>
                                        <span class="fz-estado {{ $f['estado'] }}">{{ $estados[$f['estado']] ?? $f['estado'] }}</span>
                                        @if ($g?->estado === FinGasto::PAGADO)<span class="fz-sub-tabla">{{ $fecha($g->fecha_pago) }} · {{ $g->etiquetaMedio() }}</span>@endif
                                        @if ($g?->estado === FinGasto::NO_APLICA && $g->nota)<span class="fz-sub-tabla">{{ $g->nota }}</span>@endif
                                    </td>
                                    <td class="n">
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
                <p class="tg-vacio">No hay otros gastos registrados en {{ mb_strtolower($mes->etiqueta()) }}.</p>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla">
                        <thead><tr><th>Gasto</th><th>Tipo</th><th class="n">Valor</th><th>Estado</th><th class="n">Acciones</th></tr></thead>
                        <tbody>
                            @foreach ($otrosVivos as $g)
                                <tr data-gasto="{{ $g->id }}" data-estado="{{ $g->estado }}">
                                    <td><span class="tg-fuerte">{{ $g->descripcion }}</span><span class="fz-sub-tabla">{{ $g->categoria->nombre }}{{ $g->proveedor ? ' · '.$g->proveedor : '' }}</span></td>
                                    <td><span class="fz-tipo {{ $tipoClase($g->categoria->tipo) }}">{{ $g->categoria->etiquetaTipo() }}</span></td>
                                    <td class="n">{{ F::dinero($g->valor) }}</td>
                                    <td>
                                        @if ($g->estado === FinGasto::PENDIENTE && $g->categoria->tipo === CatalogoFinanzas::PERDIDA)
                                            {{-- Una perdida no se «paga»: queda registrada (resta de la utilidad) sin contar como deuda. --}}
                                            <span class="fz-estado registrado">Registrada</span>
                                        @else
                                            <span class="fz-estado {{ $g->estado }}">{{ $estados[$g->estado] ?? $g->estado }}</span>
                                        @endif
                                        @if ($g->estado === FinGasto::PAGADO)<span class="fz-sub-tabla">{{ $fecha($g->fecha_pago) }} · {{ $g->etiquetaMedio() }}</span>@endif
                                    </td>
                                    <td class="n">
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
            <div class="tg-sec-cab">
                <h2 class="tg-sec-titulo">Por categoría</h2>
                <span class="tg-sec-sub">Registrado + estimado frente al presupuesto mensual</span>
            </div>

            @if ($r['por_categoria'] === [])
                <p class="tg-vacio">Sin gastos en este mes. Puedes ponerle un presupuesto mensual a cada categoría en Configuración.</p>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla">
                        <thead><tr><th>Categoría</th><th>Tipo</th><th class="n">Registrado</th><th class="n">Estimado</th><th class="n">Presupuesto</th><th style="min-width:140px">Uso del presupuesto</th></tr></thead>
                        <tbody>
                            @foreach ($r['por_categoria'] as $c)
                                @php($total = $c['registrado'] + $c['estimado'])
                                @php($presupuesto = (float) ($c['categoria']->presupuesto_mensual ?? 0))
                                @php($uso = $presupuesto > 0 ? $total / $presupuesto * 100 : null)
                                <tr>
                                    <td class="tg-fuerte">{{ $c['categoria']->nombre }}</td>
                                    <td><span class="fz-tipo {{ $tipoClase($c['categoria']->tipo) }}">{{ $c['categoria']->etiquetaTipo() }}</span></td>
                                    <td class="n">{{ F::dinero($c['registrado']) }}</td>
                                    <td class="n tg-gris">{{ $c['estimado'] > 0 ? F::dinero($c['estimado']) : '—' }}</td>
                                    <td class="n">{{ $presupuesto > 0 ? F::dinero($presupuesto) : '—' }}</td>
                                    <td>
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
        </section>

        @if ($anulados->isNotEmpty())
            <section class="tg-card tg-mt" data-seccion="anulados">
                <details class="fz-detalles">
                    <summary>Ver anulados de este mes ({{ $anulados->count() }})</summary>
                    <div class="tg-tabla-caja tg-mt">
                        <table class="tg-tabla">
                            <thead><tr><th>Gasto</th><th class="n">Valor</th><th>Anulado</th><th>Motivo</th></tr></thead>
                            <tbody>
                                @foreach ($anulados as $g)
                                    <tr class="fz-fila-anulada">
                                        <td>{{ $g->descripcion }}<span class="fz-sub-tabla">{{ $g->categoria->nombre }}</span></td>
                                        <td class="n">{{ F::dinero($g->valor) }}</td>
                                        <td>{{ $g->anulado_en?->setTimezone(MesFinanzas::ZONA)->format('d/m/Y h:i A') }}<span class="fz-sub-tabla">{{ $g->anulado_por_name_snapshot }}</span></td>
                                        <td>{{ $g->motivo_anulacion }}</td>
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
