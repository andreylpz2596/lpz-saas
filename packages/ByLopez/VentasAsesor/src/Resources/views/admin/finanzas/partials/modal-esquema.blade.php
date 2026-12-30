{{--
    Doc. 38 — ventana «Configurar pago» de una asesora: solo comisión, básico + comisión, solo básico o sin pago, con sus valores.
    Los campos que dependen del tipo se muestran con CSS (`data-si`), sin JavaScript. Parámetros: $asesor (ficha), $pago.
--}}
@php
    use ByLopez\VentasAsesor\Models\AsesorEsquemaPago;
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;

    $id = 'esquema-'.$asesor->id;
    $abrir = old('_modal') === $id;
    $base = $pago['vigente'] ?? $pago['programada'];
    $v = fn (string $campo, $defecto = null) => $abrir ? old($campo, $defecto) : $defecto;
    $otros = $abrir ? (array) old('otros', []) : ($base?->otros() ?? []);
    $acuerdo = $pago['comision'];
    $porcentaje = $acuerdo ? rtrim(rtrim(number_format((float) $acuerdo->porcentaje, 4, '.', ''), '0'), '.') : '';
    $hoy = \Carbon\CarbonImmutable::now(MesFinanzas::ZONA);
    $ayudas = [
        AsesorEsquemaPago::SOLO_COMISION => 'No tiene básico: gana un % de la ganancia de cada camiseta.',
        AsesorEsquemaPago::BASICO_COMISION => 'Sueldo fijo cada mes y, además, comisión.',
        AsesorEsquemaPago::SOLO_BASICO => 'Sueldo fijo, sin comisión.',
        AsesorEsquemaPago::SIN_PAGO => 'Ya no trabaja o está en pausa: no se le causa nada desde la fecha.',
    ];
@endphp

<x-admin::modal :is-active="$abrir" panel-class="fz-panel">
    <x-slot:toggle>
        <button type="button" class="fz-btn primario grande" data-abrir="{{ $id }}">{{ $base ? 'Cambiar cómo se le paga' : 'Configurar pago' }}</button>
    </x-slot>

    <x-slot:header>
        <p class="text-lg font-bold text-gray-800 dark:text-white">¿Cómo se le paga a {{ $asesor->nombre }}?</p>
    </x-slot>

    <x-slot:content>
        <form method="POST" action="{{ route('admin.ventas_asesor.asesores.pago.esquema', ['asesor' => $asesor->id]) }}" id="form-{{ $id }}" class="fz-form">
            @csrf
            <input type="hidden" name="_modal" value="{{ $id }}">

            @if ($abrir && session('error'))
                <p class="fz-aviso error" role="alert">{{ session('error') }}</p>
            @endif

            <p class="fz-subtitulo">1 · Tipo de pago</p>
            <div class="fz-opciones" role="radiogroup">
                @foreach (AsesorEsquemaPago::TIPOS as $clave => $texto)
                    <label class="fz-opcion">
                        <input type="radio" name="tipo" value="{{ $clave }}" required @checked($v('tipo', $base?->tipo) === $clave)>
                        <b>{{ $texto }}</b>
                        <span>{{ $ayudas[$clave] }}</span>
                    </label>
                @endforeach
            </div>

            <div data-si="basico_comision solo_basico">
                <p class="fz-subtitulo" style="margin-bottom:8px">2 · Básico</p>
                <div class="fz-2">
                    <div class="fz-campo">
                        <label for="{{ $id }}-basico">Básico mensual *</label>
                        <input data-moneda id="{{ $id }}-basico" name="basico_mensual" value="{{ $v('basico_mensual', $base?->tieneBasico() ? $base->basico_mensual : '') }}" placeholder="$ 0">
                        <p class="fz-ayuda">Sueldo del mes completo. Si entra o sale a mitad de mes, se cuenta por días.</p>
                    </div>
                    <div class="fz-campo">
                        <label for="{{ $id }}-carga">Carga prestacional (%)</label>
                        <input type="text" inputmode="decimal" id="{{ $id }}-carga" name="carga_prestacional_pct" maxlength="7" value="{{ $v('carga_prestacional_pct', $base?->tieneBasico() ? rtrim(rtrim((string) $base->carga_prestacional_pct, '0'), '.') : '') }}" placeholder="0">
                        <p class="fz-ayuda">Lo que la empresa paga sobre el básico además del sueldo (seguridad social y prestaciones). Pídele el % a tu contador. Es costo de la empresa; no se le paga a ella.</p>
                    </div>
                </div>
            </div>

            <div data-si="solo_comision basico_comision solo_basico">
                <p class="fz-subtitulo" style="margin-bottom:8px">Otros pagos fijos (opcional)</p>
                <div class="fz-campo">
                    <label for="{{ $id }}-auxilio">Auxilio de transporte mensual</label>
                    <input data-moneda id="{{ $id }}-auxilio" name="auxilio_transporte" value="{{ $v('auxilio_transporte', $base && (float) $base->auxilio_transporte > 0 ? $base->auxilio_transporte : '') }}" placeholder="$ 0">
                </div>
                @for ($i = 0; $i < 3; $i++)
                    <div class="fz-2" style="margin-top:8px">
                        <div class="fz-campo">
                            <label for="{{ $id }}-otro-{{ $i }}">Otro pago fijo</label>
                            <input type="text" id="{{ $id }}-otro-{{ $i }}" name="otros[{{ $i }}][nombre]" maxlength="60" value="{{ $otros[$i]['nombre'] ?? '' }}" placeholder="Ej.: Plan de celular">
                        </div>
                        <div class="fz-campo">
                            <label for="{{ $id }}-otro-valor-{{ $i }}">Valor mensual</label>
                            <input data-moneda id="{{ $id }}-otro-valor-{{ $i }}" name="otros[{{ $i }}][valor]" value="{{ $otros[$i]['valor'] ?? '' }}" placeholder="$ 0">
                        </div>
                    </div>
                @endfor
            </div>

            <div data-si="solo_comision basico_comision">
                <p class="fz-subtitulo" style="margin-bottom:8px">Comisión</p>
                <div class="fz-2">
                    <div class="fz-campo">
                        <label for="{{ $id }}-pct">Comisión (% de la ganancia de cada camiseta) *</label>
                        <input type="text" inputmode="decimal" id="{{ $id }}-pct" name="comision_porcentaje" maxlength="8" value="{{ $v('comision_porcentaje', $porcentaje !== '0' ? $porcentaje : '') }}" placeholder="Ej.: 10">
                    </div>
                    <div class="fz-campo">
                        <label for="{{ $id }}-umbral">Camisetas del mes sin comisión</label>
                        <input type="number" id="{{ $id }}-umbral" name="comision_umbral" min="0" max="100000" step="1" value="{{ $v('comision_umbral', $acuerdo?->umbral_mensual_unidades ?? 0) }}">
                        <p class="fz-ayuda">Las primeras camisetas del mes que no pagan comisión (0 = todas pagan).</p>
                    </div>
                </div>
                <p class="fz-ayuda">Se guarda en su acuerdo de «Comisiones › Configuración» (una sola fuente). Nunca cambia ventas ya hechas.</p>
            </div>

            <div data-si="solo_comision basico_comision solo_basico sin_pago">
                <hr>
                <p class="fz-subtitulo" style="margin:10px 0 8px">3 · Desde cuándo</p>
                <div class="fz-2">
                    <div class="fz-campo">
                        <label for="{{ $id }}-desde">Rige desde *</label>
                        {{-- `required` es seguro aqui: este bloque se ve con cualquier tipo, y el tipo es obligatorio antes. --}}
                        <input type="date" id="{{ $id }}-desde" name="vigente_desde" required min="{{ $hoy->startOfMonth()->toDateString() }}" max="{{ $hoy->addYear()->toDateString() }}" value="{{ $v('vigente_desde', $pago['fecha_sugerida']) }}">
                        <p class="fz-ayuda">Desde el 1 del mes en curso. Lo programado desde esa fecha en adelante se reemplaza (queda en el historial).</p>
                    </div>
                    <div class="fz-campo">
                        <label for="{{ $id }}-frecuencia">¿Cada cuánto se le paga?</label>
                        <select id="{{ $id }}-frecuencia" name="frecuencia_pago">
                            @foreach (CatalogoFinanzas::FRECUENCIAS as $clave => $texto)
                                <option value="{{ $clave }}" @selected($v('frecuencia_pago', $base?->frecuencia_pago ?? 'mensual') === $clave)>{{ $texto }}</option>
                            @endforeach
                        </select>
                        <p class="fz-ayuda">Solo informativo: los pagos se registran uno a uno.</p>
                    </div>
                </div>
                <div class="fz-campo" style="margin-top:8px">
                    <label for="{{ $id }}-motivo">Motivo del cambio *</label>
                    <input type="text" id="{{ $id }}-motivo" name="motivo" required minlength="5" maxlength="500" value="{{ $v('motivo') }}" placeholder="Ej.: Contrato desde enero de 2027">
                </div>
            </div>
        </form>
    </x-slot>

    <x-slot:footer>
        <button type="submit" form="form-{{ $id }}" class="primary-button">Guardar pago</button>
    </x-slot>
</x-admin::modal>
