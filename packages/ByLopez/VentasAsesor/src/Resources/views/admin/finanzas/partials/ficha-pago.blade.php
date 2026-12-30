{{--
    Doc. 38 — «Pago a la asesora» dentro de su ficha (solo el administrador autorizado): cómo se le paga, la cuenta del mes
    (lo que se le debe, lo pagado y el saldo) y los pagos registrados. Parámetros: $asesor (ficha), $pago.
--}}
@php
    use ByLopez\VentasAsesor\Models\AsesorAbono;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $e = $pago['vigente'];
    $prox = $pago['programada'];
    $c = $pago['cuenta'];
    $mesPago = $pago['mes'];
    $acuerdo = $pago['comision'];
    $hoy = \Carbon\CarbonImmutable::now(MesFinanzas::ZONA)->toDateString();
    $pct = fn ($v) => rtrim(rtrim(number_format((float) $v, 4, ',', '.'), '0'), ',').' %';
    $diaAnterior = fn (string $fecha) => \Carbon\CarbonImmutable::parse($fecha, MesFinanzas::ZONA)->subDay()->format('d/m');
    $estadoVersion = function ($v) use ($hoy) {
        if (! $v->activo) {
            return ['reemplazada', 'Reemplazada'];
        }

        if ($v->vigente_desde->toDateString() > $hoy) {
            return ['estimado', 'Programada'];
        }

        if ($v->vigente_hasta !== null && $v->vigente_hasta->toDateString() <= $hoy) {
            return ['anulado', 'Terminada'];
        }

        return ['vigente', 'Vigente'];
    };
    $abonosVigentes = $c['abonos']->where('estado', AsesorAbono::VIGENTE)->count();
    $rutaMes = fn (MesFinanzas $m) => route('admin.ventas_asesor.asesores.index', ['asesor' => $asesor->id, 'pago_mes' => $m->clave]).'#pago';
@endphp

@once
    @push('styles')
        @include('ventasasesor::admin.tableros.estilos')
        @include('ventasasesor::admin.finanzas.estilos')
    @endpush
@endonce

@include('corteconfeccion::admin.partials.moneda')

<section class="tg fz fz-ficha" id="pago" data-seccion="pago" data-asesor="{{ $asesor->id }}">
    <div class="tg-sec-cab" style="margin-bottom:10px">
        <div>
            <h2 class="tg-sec-titulo" style="font-size:16px">Pago a la asesora</h2>
            <span class="tg-sec-sub">Cuánto se le paga y cuánto se le debe. Solo lo ve el administrador.</span>
        </div>
        <a class="tg-link" href="{{ route('admin.ventas_asesor.finanzas.index', ['mes' => $mesPago->clave]) }}">Ver Finanzas del mes →</a>
    </div>

    <div class="tg-2col">
        {{-- Como se le paga --}}
        <div class="tg-card" data-bloque="esquema">
            <div class="tg-sec-cab">
                <h3 class="tg-sec-titulo">¿Cómo se le paga?</h3>
                @include('ventasasesor::admin.finanzas.partials.modal-esquema')
            </div>

            @if ($e)
                <p class="fz-cifra-grande" data-esquema-tipo="{{ $e->tipo }}">{{ $e->etiquetaTipo() }}</p>
                <dl class="fz-lista" style="margin-top:8px">
                    @if ($e->tieneBasico())
                        <div><dt>Básico mensual</dt><dd>{{ F::dinero($e->basico_mensual) }}</dd></div>
                        <div><dt>Carga prestacional</dt><dd>{{ (float) $e->carga_prestacional_pct > 0 ? $pct($e->carga_prestacional_pct).' del básico' : 'No configurada' }}</dd></div>
                    @endif
                    @if ((float) $e->auxilio_transporte > 0)
                        <div><dt>Auxilio de transporte</dt><dd>{{ F::dinero($e->auxilio_transporte) }}</dd></div>
                    @endif
                    @foreach ($e->otros() as $o)
                        <div><dt>{{ $o['nombre'] }}</dt><dd>{{ F::dinero($o['valor']) }}</dd></div>
                    @endforeach
                    <div><dt>Comisión</dt><dd>
                        @if ($e->tieneComision() && $acuerdo && (float) $acuerdo->porcentaje > 0)
                            {{ $pct($acuerdo->porcentaje) }} de la ganancia{{ (int) $acuerdo->umbral_mensual_unidades > 0 ? ' · desde la camiseta '.((int) $acuerdo->umbral_mensual_unidades + 1).' del mes' : '' }}
                            @if ($acuerdo->vigente_desde?->isFuture())<span class="fz-sub-tabla">desde el {{ $acuerdo->vigente_desde->format('d/m/Y') }}</span>@endif
                        @elseif ($e->tieneComision())
                            <span class="fz-estado parcial">Falta el %</span>
                        @else
                            Sin comisión
                        @endif
                    </dd></div>
                    <div><dt>Se le paga</dt><dd>{{ \ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas::FRECUENCIAS[$e->frecuencia_pago] ?? $e->frecuencia_pago }}</dd></div>
                    <div><dt>Rige desde</dt><dd>{{ $e->vigente_desde->format('d/m/Y') }}</dd></div>
                    @if ($e->tieneBasico() || $e->fijoMensual() > 0)
                        <div class="total"><dt>Pago fijo del mes completo</dt><dd>{{ F::dinero($e->fijoMensual()) }}</dd></div>
                    @endif
                </dl>
            @else
                <div class="fz-vacio-accion" style="padding:12px 0">
                    <p>{{ $prox ? 'Su pago empieza a regir más adelante.' : 'Aún no está configurado. Mientras no lo esté, su básico no cuenta en «Finanzas del mes».' }}</p>
                </div>
            @endif

            @if ($prox)
                <p class="fz-aviso" style="margin-top:10px"><span class="fz-aviso-icono" aria-hidden="true">🗓</span>
                    <span>Desde el <b>{{ $prox->vigente_desde->format('d/m/Y') }}</b>: {{ $prox->etiquetaTipo() }}{{ $prox->tieneBasico() ? ' · básico '.F::dinero($prox->basico_mensual) : '' }}.</span></p>
            @endif

            @if ($pago['historial']->isNotEmpty())
                <details class="fz-detalles" style="margin-top:12px">
                    <summary>Historial de cambios ({{ $pago['historial']->count() }})</summary>
                    <div class="tg-tabla-caja" style="margin-top:8px">
                        <table class="tg-tabla">
                            <thead><tr><th>Versión</th><th>Tipo</th><th class="n">Básico</th><th>Vigencia</th><th>Estado</th></tr></thead>
                            <tbody>
                                @foreach ($pago['historial'] as $h)
                                    @php
                                        [$claseEstado, $textoEstado] = $estadoVersion($h);
                                    @endphp
                                    <tr>
                                        <td>v{{ $h->version }}<span class="fz-sub-tabla">{{ $h->creado_por_name_snapshot }} · {{ $h->created_at?->setTimezone(MesFinanzas::ZONA)->format('d/m/Y') }}</span></td>
                                        <td>{{ $h->etiquetaTipo() }}<span class="fz-sub-tabla">{{ $h->motivo }}</span></td>
                                        <td class="n">{{ $h->tieneBasico() ? F::dinero($h->basico_mensual) : '—' }}</td>
                                        <td>{{ $h->vigente_desde->format('d/m/Y') }} → {{ $h->vigente_hasta ? $h->vigente_hasta->format('d/m/Y') : 'sin fin' }}</td>
                                        <td><span class="fz-estado {{ $claseEstado }}">{{ $textoEstado }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </details>
            @endif
        </div>

        {{-- Cuenta del mes --}}
        <div class="tg-card" data-bloque="cuenta" data-mes="{{ $mesPago->clave }}">
            <div class="tg-sec-cab">
                <h3 class="tg-sec-titulo">Cuenta de {{ mb_strtolower($mesPago->etiqueta()) }}</h3>
                <form method="GET" action="{{ route('admin.ventas_asesor.asesores.index') }}#pago" class="fz-mes" aria-label="Mes de la cuenta">
                    <input type="hidden" name="asesor" value="{{ $asesor->id }}">
                    <a href="{{ $rutaMes($mesPago->anterior()) }}" title="Mes anterior" aria-label="Mes anterior">‹</a>
                    <select name="pago_mes" onchange="this.form.submit()" aria-label="Elegir mes">
                        @foreach ($pago['meses'] as $clave => $texto)
                            <option value="{{ $clave }}" @selected($clave === $mesPago->clave)>{{ $texto }}</option>
                        @endforeach
                        @unless (array_key_exists($mesPago->clave, $pago['meses']))
                            <option value="{{ $mesPago->clave }}" selected>{{ $mesPago->etiqueta() }}</option>
                        @endunless
                    </select>
                    <a href="{{ $rutaMes($mesPago->siguiente()) }}" title="Mes siguiente" aria-label="Mes siguiente">›</a>
                </form>
            </div>

            @if ($mesPago->antesDelControl())
                <p class="fz-aviso" style="margin-bottom:8px"><span class="fz-aviso-icono" aria-hidden="true">ℹ</span><span>El control de pagos empieza en {{ mb_strtolower(MesFinanzas::de($pago['inicio_control'])->etiqueta()) }}.</span></p>
            @endif

            <dl class="fz-lista">
                @if ($c['fijo']['basico'] > 0)<div><dt>Básico</dt><dd>{{ F::dinero($c['fijo']['basico']) }}</dd></div>@endif
                @if ($c['fijo']['auxilio'] > 0)<div><dt>Auxilio de transporte</dt><dd>{{ F::dinero($c['fijo']['auxilio']) }}</dd></div>@endif
                @if ($c['fijo']['otros'] > 0)<div><dt>Otros pagos fijos</dt><dd>{{ F::dinero($c['fijo']['otros']) }}</dd></div>@endif
                <div><dt>Comisión del mes <span class="fz-estado estimado">estimada</span><span class="fz-sub-tabla">{{ F::numero($c['ventas']['unidades']) }} camisetas vendidas</span></dt><dd>{{ F::dinero($c['comision']) }}</dd></div>
                @if ($c['bonos'] != 0)<div><dt>Bonos<span class="fz-sub-tabla">Plata extra: suma a lo que se le debe</span></dt><dd>{{ F::dinero($c['bonos']) }}</dd></div>@endif
                <div class="total"><dt>Se le debe</dt><dd data-cuenta="devengado">{{ F::dinero($c['devengado']) }}</dd></div>
                <div><dt>Pagado<span class="fz-sub-tabla">{{ $abonosVigentes }} pago(s){{ $c['pagado']['liquidaciones'] != 0 ? ' + '.F::dinero($c['pagado']['liquidaciones']).' por liquidaciones' : '' }}</span></dt><dd data-cuenta="pagado">− {{ F::dinero($c['pagado']['total']) }}</dd></div>
            </dl>

            <div class="fz-saldo {{ $c['saldo'] == 0 ? 'cero' : ($c['saldo'] < 0 ? 'negativo' : '') }}" data-cuenta="saldo" data-valor="{{ $c['saldo'] }}">
                <p>{{ $c['saldo'] < 0 ? 'Se le pagó de más' : 'Saldo por pagar' }}</p>
                <b>{{ F::dinero(abs($c['saldo'])) }}</b>
            </div>

            @foreach ($c['fijo']['tramos'] as $t)
                @if ($t['dias'] !== $mesPago->dias())
                    <p class="fz-ayuda" style="margin-top:6px">{{ $t['esquema']->etiquetaTipo() }}: del {{ \Carbon\CarbonImmutable::parse($t['desde'])->format('d/m') }} al {{ $diaAnterior($t['hasta']) }} → {{ $t['dias'] }} de {{ $mesPago->dias() }} días.</p>
                @endif
            @endforeach

            <div class="fz-datos">
                <div class="fz-dato">Le cuesta a la empresa<b>{{ F::dinero($c['costo_empresa']) }}</b>{{ $c['fijo']['carga'] > 0 ? 'Incluye '.F::dinero($c['fijo']['carga']).' de carga' : '' }}</div>
                <div class="fz-dato">Deja a la empresa<b class="{{ $c['deja'] < 0 ? 'tg-rojo' : 'tg-verde' }}">{{ F::dinero($c['deja']) }}</b>De {{ F::dinero($c['ganancia_bruta']) }} de ganancia de sus ventas</div>
            </div>
        </div>
    </div>

    {{-- Pagos del mes --}}
    <div class="tg-card tg-mt" data-bloque="abonos">
        <div class="tg-sec-cab">
            <div>
                <h3 class="tg-sec-titulo">Pagos de {{ mb_strtolower($mesPago->etiqueta()) }}</h3>
                <span class="tg-sec-sub">Sueldo, anticipos diarios, bonos… cada pago con su fecha y comprobante</span>
            </div>
            @include('ventasasesor::admin.finanzas.partials.modal-abono')
        </div>

        @if ($c['abonos']->isEmpty())
            <p class="tg-vacio">No hay pagos registrados para este mes.</p>
        @else
            <div class="tg-tabla-caja">
                <table class="tg-tabla">
                    <thead><tr><th>Fecha</th><th>Concepto</th><th class="n">Valor</th><th>Cómo</th><th>Estado</th><th class="n"></th></tr></thead>
                    <tbody>
                        @foreach ($c['abonos'] as $a)
                            <tr data-abono="{{ $a->id }}" @class(['fz-fila-anulada' => ! $a->vigente()])>
                                <td>{{ \Carbon\CarbonImmutable::parse($a->fecha_pago)->format('d/m/Y') }}</td>
                                <td>{{ $a->etiquetaConcepto() }}@if ($a->nota)<span class="fz-sub-tabla">{{ $a->nota }}</span>@endif</td>
                                <td class="n tg-fuerte">{{ F::dinero($a->valor) }}</td>
                                <td>{{ $a->etiquetaMedio() }}@if ($a->referencia)<span class="fz-sub-tabla">{{ $a->referencia }}</span>@endif</td>
                                <td>
                                    <span class="fz-estado {{ $a->estado }}">{{ $a->vigente() ? 'Vigente' : 'Anulado' }}</span>
                                    @unless ($a->vigente())<span class="fz-sub-tabla">{{ $a->motivo_anulacion }}</span>@endunless
                                </td>
                                <td class="n">
                                    <div class="fz-acciones">
                                        @if ($a->soporte_ruta)<a class="fz-btn" href="{{ route('admin.ventas_asesor.asesores.pago.abonos.soporte', ['asesor' => $asesor->id, 'abono' => $a->id]) }}" target="_blank" rel="noopener">Comprobante</a>@endif
                                        @if ($a->vigente())
                                            @include('ventasasesor::admin.finanzas.partials.modal-motivo', [
                                                'id' => 'anular-abono-'.$a->id,
                                                'accion' => route('admin.ventas_asesor.asesores.pago.abonos.anular', ['asesor' => $asesor->id, 'abono' => $a->id]),
                                                'boton' => 'Anular',
                                                'titulo' => 'Anular pago de '.F::dinero($a->valor),
                                                'texto' => 'El pago no se borra: queda anulado en el historial y deja de restar del saldo. Si el valor estaba mal, anúlalo y regístralo de nuevo.'.($a->soporte_ruta ? ' Su comprobante queda libre para usarlo de nuevo.' : ''),
                                                'confirmar' => 'Anular pago',
                                                'ocultos' => ['periodo' => $a->periodo],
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
    </div>
</section>
