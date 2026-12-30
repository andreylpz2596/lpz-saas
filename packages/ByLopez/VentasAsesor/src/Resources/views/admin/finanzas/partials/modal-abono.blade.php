{{-- Doc. 38 — ventana «Registrar pago a la asesora» (sueldo, anticipo diario, comisión, bono…). Parámetros: $asesor (ficha), $pago. --}}
@php
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;

    $id = 'abono-'.$asesor->id;
    $abrir = old('_modal') === $id;
    $v = fn (string $campo, $defecto = null) => $abrir ? old($campo, $defecto) : $defecto;
    $hoy = now(MesFinanzas::ZONA)->toDateString();

    // Meses a los que puede corresponder: del inicio del control a dos meses adelante.
    $meses = [];
    $limite = MesFinanzas::actual()->inicio->addMonths(2)->format('Y-m');
    for ($m = MesFinanzas::de(MesFinanzas::inicioControl()); $m->clave <= $limite; $m = $m->siguiente()) {
        $meses[$m->clave] = $m->etiqueta();
    }
    $meses = array_reverse($meses, true);
    $periodoDefecto = array_key_exists($pago['mes']->clave, $meses) ? $pago['mes']->clave : max(MesFinanzas::inicioControl(), MesFinanzas::actual()->clave);
@endphp

<x-admin::modal :is-active="$abrir">
    <x-slot:toggle>
        <button type="button" class="fz-btn primario grande" data-abrir="{{ $id }}">+ Registrar pago</button>
    </x-slot>

    <x-slot:header>
        <p class="text-lg font-bold text-gray-800 dark:text-white">Pago a {{ $asesor->nombre }}</p>
    </x-slot>

    <x-slot:content>
        <form method="POST" action="{{ route('admin.ventas_asesor.asesores.pago.abonos.store', ['asesor' => $asesor->id]) }}" enctype="multipart/form-data" id="form-{{ $id }}" class="fz-form">
            @csrf
            <input type="hidden" name="_modal" value="{{ $id }}">
            <input type="hidden" name="clave" value="{{ $v('clave', (string) \Illuminate\Support\Str::uuid()) }}">

            @if ($abrir && session('error'))
                <p class="fz-aviso error" role="alert">{{ session('error') }}</p>
            @endif

            {{-- Primero el comprobante: al leerlo se llenan solos el valor, la fecha, cómo se pagó y la referencia. --}}
            @include('ventasasesor::admin.finanzas.partials.lector-comprobante', [
                'id' => $id, 'ambito' => \ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService::FIN_PAGO_ASESORA,
                'etiqueta' => 'Comprobante (opcional)',
            ])

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-valor">Valor pagado *</label>
                    <input data-moneda id="{{ $id }}-valor" name="valor" required value="{{ $v('valor') }}" placeholder="$ 0">
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-concepto">Concepto *</label>
                    <select id="{{ $id }}-concepto" name="concepto" required>
                        @foreach (CatalogoFinanzas::CONCEPTOS_ABONO as $clave => $texto)
                            <option value="{{ $clave }}" @selected($v('concepto', 'anticipo') === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                    <p class="fz-ayuda">Todos abonan a lo que se le debe, menos el <b>bono</b>: es plata extra y suma a lo que cuesta la asesora.</p>
                </div>
            </div>

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-fecha">Fecha del pago *</label>
                    <input type="date" id="{{ $id }}-fecha" name="fecha_pago" required max="{{ $hoy }}" value="{{ $v('fecha_pago', $hoy) }}">
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-periodo">Mes al que corresponde *</label>
                    <select id="{{ $id }}-periodo" name="periodo" required>
                        @foreach ($meses as $clave => $texto)
                            <option value="{{ $clave }}" @selected($v('periodo', $periodoDefecto) === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                    <p class="fz-ayuda">Ej.: el sueldo de enero pagado el 2 de febrero corresponde a enero.</p>
                </div>
            </div>

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-medio">¿Cómo se pagó? *</label>
                    <select id="{{ $id }}-medio" name="medio" required>
                        <option value="">Elige…</option>
                        @foreach (CatalogoFinanzas::MEDIOS as $clave => $texto)
                            <option value="{{ $clave }}" @selected($v('medio') === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-referencia">Referencia (opcional)</label>
                    <input type="text" id="{{ $id }}-referencia" name="referencia" maxlength="120" value="{{ $v('referencia') }}">
                </div>
            </div>

            <div class="fz-campo">
                <label for="{{ $id }}-nota">Nota (opcional)</label>
                <textarea id="{{ $id }}-nota" name="nota" maxlength="500" rows="2">{{ $v('nota') }}</textarea>
            </div>

            <p class="fz-ayuda">Las comisiones que ya pagas por «Comisiones › Liquidaciones» se suman solas: no las registres aquí otra vez.</p>
        </form>
    </x-slot>

    <x-slot:footer>
        <button type="submit" form="form-{{ $id }}" class="primary-button">Guardar pago</button>
    </x-slot>
</x-admin::modal>
