{{-- Doc. 38 — Configuración de Finanzas: el paso a paso, el pago de cada asesora (resumen), los gastos fijos y las categorías. --}}
@php
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $inicio = MesFinanzas::de(MesFinanzas::inicioControl());
    $porTipo = $categorias->groupBy('tipo');
    $fijosActivos = $fijos->where('activo', true);
    $mensualFijos = $fijosActivos->sum(fn ($f) => (float) $f->valor_estimado / max(1, (int) $f->cada_meses));
    $sinEsquema = collect($asesoras)->filter(fn ($a) => $a['ficha']->activo && $a['vigente'] === null && $a['programada'] === null)->count();
    $etiquetaMes = fn (?string $clave) => $clave ? MesFinanzas::de($clave)->etiqueta() : '—';
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',').' %';
    $tipoClase = fn (string $t) => $t === CatalogoFinanzas::PERDIDA ? 'perdida' : (in_array($t, CatalogoFinanzas::SOLO_CAJA, true) ? 'caja' : '');
    $iniciales = fn (string $n) => mb_strtoupper(collect(preg_split('/\s+/u', trim($n), -1, PREG_SPLIT_NO_EMPTY))->take(2)->map(fn ($p) => mb_substr($p, 0, 1))->implode(''));
@endphp

@push('styles')
    @include('ventasasesor::admin.tableros.estilos')
    @include('ventasasesor::admin.finanzas.estilos')
@endpush

@include('corteconfeccion::admin.partials.moneda')

<x-admin::layouts>
    <x-slot:title>Configuración de finanzas</x-slot>

    <div class="tg fz" data-finanzas="configuracion">
        @include('ventasasesor::admin.finanzas.encabezado', ['titulo' => 'Configuración de finanzas', 'subtitulo' => 'Pago de asesoras, gastos fijos y categorías'])

        {{-- Paso a paso --}}
        <section class="fz-pasos" data-seccion="pasos">
            <a class="fz-paso e-config" href="#asesoras">
                <div class="fz-paso-cab"><span class="fz-paso-num">1</span><span class="fz-paso-etiqueta">Una sola vez</span></div>
                <h3 class="fz-paso-titulo">¿Cómo se le paga a cada asesora?</h3>
                <p class="fz-paso-texto">Básico, comisión o ambos. Se configura en la ficha de cada asesora y rige desde la fecha que elijas.</p>
                @if ($sinEsquema > 0)
                    <span class="fz-paso-estado falta">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'alerta']){{ $sinEsquema }} asesora(s) sin configurar</span>
                @else
                    <span class="fz-paso-estado ok">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'check'])Todas configuradas</span>
                @endif
            </a>
            <a class="fz-paso e-sale" href="#fijos">
                <div class="fz-paso-cab"><span class="fz-paso-num">2</span><span class="fz-paso-etiqueta">Una sola vez</span></div>
                <h3 class="fz-paso-titulo">Gastos fijos</h3>
                <p class="fz-paso-texto">Arriendo, servicios, internet, contador… una sola vez; cada mes aparecen para registrarlos.</p>
                <span class="fz-paso-estado {{ $fijosActivos->count() > 0 ? 'ok' : 'falta' }}">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => $fijosActivos->count() > 0 ? 'check' : 'alerta']){{ $fijosActivos->count() }} activos · ≈ {{ F::dinero($mensualFijos) }} al mes</span>
            </a>
            <a class="fz-paso e-sobra" href="{{ route('admin.ventas_asesor.finanzas.gastos', ['mes' => max($inicio->clave, MesFinanzas::actual()->clave)]) }}">
                <div class="fz-paso-cab"><span class="fz-paso-num">3</span><span class="fz-paso-etiqueta">Cada mes</span></div>
                <h3 class="fz-paso-titulo">Registra y paga</h3>
                <p class="fz-paso-texto">Gastos, pérdidas y pagos a asesoras. «Finanzas del mes» responde: ¿cuánto entra, sale, sobra y pierdo?</p>
                <span class="fz-paso-estado info">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'calendario'])El control empieza en {{ mb_strtolower($inicio->etiqueta()) }}</span>
            </a>
        </section>

        {{-- Pago de las asesoras --}}
        <section class="tg-card tg-mt" id="asesoras" data-seccion="asesoras">
            <div class="tg-sec-cab">
                <div>
                    <h2 class="tg-sec-titulo">Pago de las asesoras</h2>
                    <span class="tg-sec-sub">Lo que se le paga a cada una antes de saber cuánto le queda a la empresa</span>
                </div>
            </div>

            @if ($asesoras === [])
                <div class="fz-vacio-ilu">
                    <span class="fz-vacio-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'personas'])</span>
                    <p class="tg-vacio">No hay asesoras activas.</p>
                </div>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla fz-tabla-r">
                        <thead><tr><th>Asesora</th><th>Cómo se le paga hoy</th><th class="n">Básico mensual</th><th class="n">Otros fijos</th><th class="n">Comisión</th><th>Próximo cambio</th><th class="n"></th></tr></thead>
                        <tbody>
                            @foreach ($asesoras as $a)
                                @php($e = $a['vigente'])
                                @php($prox = $a['programada'])
                                <tr data-asesora="{{ $a['ficha']->id }}">
                                    <td class="fz-sin-rotulo">
                                        <div class="fz-celda-nombre">
                                            <span class="fz-avatar fz-avatar-s" style="--av: {{ $e ? '#e0e7ff' : '#fef3c7' }}; --avt: {{ $e ? '#3730a3' : '#92400e' }}">{{ $iniciales((string) $a['ficha']->nombre) }}</span>
                                            <div><span class="tg-fuerte">{{ $a['ficha']->nombre }}</span>@unless ($a['ficha']->activo) <span class="tg-pill">Inactiva</span>@endunless</div>
                                        </div>
                                    </td>
                                    <td data-label="Cómo se le paga hoy">
                                        @if ($e)
                                            {{ $e->etiquetaTipo() }}<span class="fz-sub-tabla">desde el {{ $e->vigente_desde->format('d/m/Y') }}</span>
                                        @else
                                            <span class="fz-estado {{ $prox ? 'estimado' : 'parcial' }}">{{ $prox ? 'Aún no rige' : 'Sin configurar' }}</span>
                                        @endif
                                    </td>
                                    <td class="n" data-label="Básico mensual">{{ $e && $e->tieneBasico() ? F::dinero($e->basico_mensual) : '—' }}</td>
                                    <td class="n" data-label="Otros fijos">{{ $e && ($e->auxilio_transporte > 0 || $e->totalOtros() > 0) ? F::dinero((float) $e->auxilio_transporte + $e->totalOtros()) : '—' }}</td>
                                    <td class="n" data-label="Comisión">
                                        @if ($a['comision'] && (float) $a['comision']->porcentaje > 0)
                                            {{ $pct($a['comision']->porcentaje) }}@if ((int) $a['comision']->umbral_mensual_unidades > 0)<span class="fz-sub-tabla">desde la camiseta {{ (int) $a['comision']->umbral_mensual_unidades + 1 }}</span>@endif
                                        @else
                                            <span class="tg-gris">—</span>
                                        @endif
                                    </td>
                                    <td data-label="Próximo cambio">@if ($prox){{ $prox->etiquetaTipo() }}<span class="fz-sub-tabla">desde el {{ $prox->vigente_desde->format('d/m/Y') }}</span>@else<span class="tg-gris">—</span>@endif</td>
                                    <td class="n fz-celda-acc fz-sin-rotulo"><a class="fz-btn {{ $e || $prox ? '' : 'primario' }}" href="{{ route('admin.ventas_asesor.asesores.index', ['asesor' => $a['ficha']->id]) }}#pago">{{ $e || $prox ? 'Ver / cambiar' : 'Configurar pago' }}</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="tg-nota">La comisión (% y camisetas del mes sin comisión) se guarda en el mismo acuerdo de «Comisiones › Configuración», así que hay una sola fuente. «Solo básico» la deja en 0 %.</p>
            @endif
        </section>

        {{-- Gastos fijos --}}
        <section class="tg-card tg-mt" id="fijos" data-seccion="fijos">
            <div class="tg-sec-cab">
                <div>
                    <h2 class="tg-sec-titulo">Gastos fijos</h2>
                    <span class="tg-sec-sub">Aparecen cada mes en «Gastos del mes»; mientras no los registres se cuentan con su valor estimado</span>
                </div>
                @include('ventasasesor::admin.finanzas.partials.modal-fijo', ['fijo' => null])
            </div>

            @if ($fijos->isEmpty())
                <div class="fz-vacio-ilu">
                    <span class="fz-vacio-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'calendario'])</span>
                    <p>Aún no hay gastos fijos. Lo usual en una empresa: arriendo, administración, energía, agua, internet y celular, software, contador, seguros y la nómina que no es de asesoras.</p>
                </div>
            @else
                <div class="tg-tabla-caja">
                    <table class="tg-tabla fz-tabla-r">
                        <thead><tr><th>Gasto</th><th>Categoría</th><th class="n">Valor estimado</th><th class="n">Día</th><th>Frecuencia</th><th>Vigencia</th><th>Estado</th><th class="n"></th></tr></thead>
                        <tbody>
                            @foreach ($fijos as $f)
                                <tr data-fijo="{{ $f->id }}" @class(['fz-inactivo' => ! $f->activo])>
                                    <td class="tg-fuerte fz-sin-rotulo">{{ $f->nombre }}@if ($f->proveedor)<span class="fz-sub-tabla">{{ $f->proveedor }}</span>@endif</td>
                                    <td data-label="Categoría">{{ $f->categoria->nombre }}<span class="fz-sub-tabla">{{ $f->categoria->etiquetaTipo() }}</span></td>
                                    <td class="n" data-label="Valor estimado">{{ F::dinero($f->valor_estimado) }}</td>
                                    <td class="n" data-label="Día de pago">{{ $f->dia_pago }}</td>
                                    <td data-label="Frecuencia">{{ $f->etiquetaFrecuencia() }}</td>
                                    <td data-label="Vigencia">{{ $etiquetaMes($f->desde) }} → {{ $f->hasta ? $etiquetaMes($f->hasta) : 'sin fin' }}</td>
                                    <td data-label="Estado"><span class="fz-estado {{ $f->activo ? 'vigente' : 'anulado' }}">{{ $f->activo ? 'Activo' : 'Inactivo' }}</span></td>
                                    <td class="n fz-celda-acc fz-sin-rotulo">@include('ventasasesor::admin.finanzas.partials.modal-fijo', ['fijo' => $f])</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </section>

        {{-- Categorias --}}
        <section class="tg-card tg-mt" id="categorias" data-seccion="categorias">
            <input type="checkbox" id="acc-config-categorias" class="fz-acc-chk" aria-label="Mostrar u ocultar las categorías de gastos">
            <div class="tg-sec-cab fz-acc-top">
                <label for="acc-config-categorias" class="fz-acc-cab">
                    <span>
                        <span class="tg-sec-titulo">Categorías de gastos</span>
                        <span class="tg-sec-sub">El tipo decide cómo cuenta cada peso; el nombre y el presupuesto son tuyos</span>
                        <span class="fz-acc-resumen">Toca para ver las {{ $categorias->count() }} categorías</span>
                    </span>
                    <span class="fz-acc-chev">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'abajo'])</span>
                </label>
                @include('ventasasesor::admin.finanzas.partials.modal-categoria', ['categoria' => null])
            </div>
            <div class="fz-acc-cuerpo">

            @foreach (CatalogoFinanzas::TIPOS as $tipo => $etiqueta)
                @continue(! $porTipo->has($tipo))
                <div class="fz-grupo-tipo" data-tipo="{{ $tipo }}">
                    <p class="fz-subtitulo" style="margin:14px 0 2px"><span class="fz-tipo {{ $tipoClase($tipo) }}">{{ $etiqueta }}</span></p>
                    <p class="fz-ayuda" style="margin-bottom:6px">{{ CatalogoFinanzas::AYUDA_TIPOS[$tipo] }}</p>
                    <div class="tg-tabla-caja">
                        <table class="tg-tabla fz-tabla-r">
                            <tbody>
                                @foreach ($porTipo[$tipo] as $c)
                                    <tr data-categoria="{{ $c->id }}" @class(['fz-inactivo' => ! $c->activo])>
                                        <td class="tg-fuerte fz-sin-rotulo" style="width:34%">{{ $c->nombre }}@if ($c->descripcion)<span class="fz-sub-tabla">{{ $c->descripcion }}</span>@endif</td>
                                        <td class="n fz-sin-rotulo" style="width:22%">{{ $c->presupuesto_mensual !== null ? 'Presupuesto '.F::dinero($c->presupuesto_mensual) : '' }}</td>
                                        <td class="fz-sin-rotulo" style="width:16%"><span class="fz-estado {{ $c->activo ? 'vigente' : 'anulado' }}">{{ $c->activo ? 'Activa' : 'Inactiva' }}</span></td>
                                        <td class="n fz-celda-acc fz-sin-rotulo">@include('ventasasesor::admin.finanzas.partials.modal-categoria', ['categoria' => $c])</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endforeach
            </div>
        </section>

        <p class="tg-nota">
            Cómo se cuenta: los gastos de tipo fijo, personal, variable, financiero, impuestos y pérdida restan de la utilidad del mes al que corresponden.
            Las compras de inventario, inversiones y retiros del dueño solo salen de la caja: el costo de cada camiseta ya está en lo vendido, y restarlos otra vez lo contaría dos veces.
        </p>
    </div>
</x-admin::layouts>
