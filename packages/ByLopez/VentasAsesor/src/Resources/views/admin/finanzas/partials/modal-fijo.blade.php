{{-- Doc. 38 — ventana «Nuevo / Editar gasto fijo» (plantilla que aparece cada mes). Parámetros: $fijo (?FinGastoFijo), $categorias. --}}
@php
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;

    $fijo ??= null;
    $id = $fijo ? 'fijo-editar-'.$fijo->id : 'fijo-nuevo';
    $abrir = old('_modal') === $id;
    $v = fn (string $campo, $defecto = null) => $abrir ? old($campo, $defecto) : $defecto;
    $activo = $abrir ? (bool) old('activo') : ($fijo?->activo ?? true);

    // Meses de «desde» y «hasta»: del inicio del control (o del mes ya guardado, si es anterior) a dos años adelante.
    $primero = min(MesFinanzas::inicioControl(), $fijo?->desde ?? MesFinanzas::inicioControl());
    $ultimo = max(MesFinanzas::actual()->inicio->addMonths(24)->format('Y-m'), $fijo?->hasta ?? '');
    $meses = [];
    for ($m = MesFinanzas::de($primero); $m->clave <= $ultimo; $m = $m->siguiente()) {
        $meses[$m->clave] = $m->etiqueta();
    }
    $desdeDefecto = max(MesFinanzas::inicioControl(), MesFinanzas::actual()->clave);
    $opcionesCategoria = $categorias->filter(fn ($c) => $c->activo || $c->id === $fijo?->categoria_id)->groupBy('tipo');
@endphp

<x-admin::modal :is-active="$abrir" panel-class="fz-panel">
    <x-slot:toggle>
        <button type="button" class="fz-btn {{ $fijo ? '' : 'primario grande' }}" data-abrir="{{ $id }}">{{ $fijo ? 'Editar' : '+ Nuevo gasto fijo' }}</button>
    </x-slot>

    <x-slot:header>
        <p class="fz-titulo-modal text-lg font-bold text-gray-800 dark:text-white">{{ $fijo ? 'Editar «'.$fijo->nombre.'»' : 'Nuevo gasto fijo' }}</p>
    </x-slot>

    <x-slot:content>
        <form method="POST" action="{{ route('admin.ventas_asesor.finanzas.gastos_fijos.store') }}" id="form-{{ $id }}" class="fz-form">
            @csrf
            <input type="hidden" name="_modal" value="{{ $id }}">
            @if ($fijo)<input type="hidden" name="id" value="{{ $fijo->id }}">@endif

            @if ($abrir && session('error'))
                <p class="fz-aviso error" role="alert">{{ session('error') }}</p>
            @endif

            @unless ($fijo)
                <p class="fz-caja-info">Un gasto fijo se configura una sola vez. Cada mes aparece en «Gastos del mes» para registrar el valor real y marcarlo pagado. Mientras no lo registres, se cuenta con su valor estimado.</p>
            @endunless

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-nombre">Nombre *</label>
                    <input type="text" id="{{ $id }}-nombre" name="nombre" required minlength="3" maxlength="120" value="{{ $v('nombre', $fijo?->nombre) }}" placeholder="Ej.: Arriendo del local">
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-categoria">Categoría *</label>
                    <select id="{{ $id }}-categoria" name="categoria_id" required>
                        <option value="">Elige…</option>
                        @foreach ($opcionesCategoria as $tipo => $lista)
                            <optgroup label="{{ CatalogoFinanzas::etiquetaTipo($tipo) }}">
                                @foreach ($lista as $c)
                                    <option value="{{ $c->id }}" @selected((string) $v('categoria_id', $fijo?->categoria_id) === (string) $c->id)>{{ $c->nombre }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-valor">Valor estimado *</label>
                    <input data-moneda id="{{ $id }}-valor" name="valor_estimado" required value="{{ $v('valor_estimado', $fijo?->valor_estimado) }}" placeholder="$ 0">
                    <p class="fz-ayuda">Lo que normalmente llega. Cada mes registras el valor real.</p>
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-proveedor">Proveedor (opcional)</label>
                    <input type="text" id="{{ $id }}-proveedor" name="proveedor" maxlength="120" value="{{ $v('proveedor', $fijo?->proveedor) }}" placeholder="Ej.: Inmobiliaria, Enel, Claro">
                </div>
            </div>

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-dia">Día de pago *</label>
                    <input type="number" id="{{ $id }}-dia" name="dia_pago" required min="1" max="31" step="1" value="{{ $v('dia_pago', $fijo?->dia_pago ?? 5) }}">
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-cada">¿Cada cuánto se paga? *</label>
                    <select id="{{ $id }}-cada" name="cada_meses" required>
                        @foreach (CatalogoFinanzas::CADA_MESES as $n => $texto)
                            <option value="{{ $n }}" @selected((string) $v('cada_meses', $fijo?->cada_meses ?? 1) === (string) $n)>{{ $texto }}</option>
                        @endforeach
                    </select>
                    <p class="fz-ayuda">Si no es cada mes, aparece solo en los meses que toca, contando desde el mes de inicio.</p>
                </div>
            </div>

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-desde">Desde *</label>
                    <select id="{{ $id }}-desde" name="desde" required>
                        @foreach ($meses as $clave => $texto)
                            <option value="{{ $clave }}" @selected($v('desde', $fijo?->desde ?? $desdeDefecto) === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-hasta">Hasta</label>
                    <select id="{{ $id }}-hasta" name="hasta">
                        <option value="">Sin fecha de fin</option>
                        @foreach ($meses as $clave => $texto)
                            <option value="{{ $clave }}" @selected($v('hasta', $fijo?->hasta) === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                    <p class="fz-ayuda">Por ejemplo, cuando termina un contrato.</p>
                </div>
            </div>

            <div class="fz-campo">
                <label for="{{ $id }}-nota">Nota (opcional)</label>
                <textarea id="{{ $id }}-nota" name="nota" maxlength="500" rows="2">{{ $v('nota', $fijo?->nota) }}</textarea>
            </div>

            <label class="fz-check"><input type="checkbox" name="activo" value="1" @checked($activo)> Activo (si lo desactivas, deja de aparecer en los meses siguientes; lo registrado se conserva)</label>
        </form>
    </x-slot>

    <x-slot:footer>
        <button type="submit" form="form-{{ $id }}" class="primary-button">Guardar gasto fijo</button>
    </x-slot>
</x-admin::modal>
