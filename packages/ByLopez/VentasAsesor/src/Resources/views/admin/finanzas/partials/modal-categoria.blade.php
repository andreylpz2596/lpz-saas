{{-- Doc. 38 — ventana «Nueva / Editar categoría». Parámetros: $categoria (?FinCategoria), $enUso (ids con movimientos). --}}
@php
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;

    $categoria ??= null;
    $id = $categoria ? 'categoria-'.$categoria->id : 'categoria-nueva';
    $abrir = old('_modal') === $id;
    $v = fn (string $campo, $defecto = null) => $abrir ? old($campo, $defecto) : $defecto;
    $activo = $abrir ? (bool) old('activo') : ($categoria?->activo ?? true);
    // Con gastos o gastos fijos, el tipo queda fijo (cambiarlo cambiaria las cifras de meses pasados).
    $tipoFijo = $categoria !== null && isset($enUso[$categoria->id]);
@endphp

<x-admin::modal :is-active="$abrir" panel-class="fz-panel">
    <x-slot:toggle>
        <button type="button" class="fz-btn {{ $categoria ? '' : 'primario grande' }}" data-abrir="{{ $id }}">{{ $categoria ? 'Editar' : '+ Nueva categoría' }}</button>
    </x-slot>

    <x-slot:header>
        <p class="fz-titulo-modal text-lg font-bold text-gray-800 dark:text-white">{{ $categoria ? 'Editar «'.$categoria->nombre.'»' : 'Nueva categoría' }}</p>
    </x-slot>

    <x-slot:content>
        <form method="POST" action="{{ route('admin.ventas_asesor.finanzas.categorias.store') }}" id="form-{{ $id }}" class="fz-form">
            @csrf
            <input type="hidden" name="_modal" value="{{ $id }}">
            @if ($categoria)<input type="hidden" name="id" value="{{ $categoria->id }}">@endif

            @if ($abrir && session('error'))
                <p class="fz-aviso error" role="alert">{{ session('error') }}</p>
            @endif

            <div class="fz-campo">
                <label for="{{ $id }}-nombre">Nombre *</label>
                <input type="text" id="{{ $id }}-nombre" name="nombre" required minlength="3" maxlength="120" value="{{ $v('nombre', $categoria?->nombre) }}" placeholder="Ej.: Arriendo de bodega">
            </div>

            <div class="fz-campo">
                <label for="{{ $id }}-tipo">Tipo *</label>
                @if ($tipoFijo)
                    <input type="hidden" name="tipo" value="{{ $categoria->tipo }}">
                    <p class="tg-fuerte">{{ $categoria->etiquetaTipo() }}</p>
                    <p class="fz-ayuda">Ya tiene gastos registrados: su tipo no se cambia porque cambiaría las cifras de meses pasados. Si necesitas otro tipo, crea otra categoría y desactiva esta.</p>
                @else
                    <select id="{{ $id }}-tipo" name="tipo" required>
                        <option value="">Elige…</option>
                        @foreach (CatalogoFinanzas::TIPOS as $clave => $texto)
                            <option value="{{ $clave }}" @selected($v('tipo', $categoria?->tipo) === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                    <details class="fz-detalles" style="margin-top:6px">
                        <summary>¿Qué tipo elijo?</summary>
                        <dl class="fz-lista">
                            @foreach (CatalogoFinanzas::AYUDA_TIPOS as $clave => $ayuda)
                                <div><dt>{{ CatalogoFinanzas::etiquetaTipo($clave) }}</dt><dd style="font-weight:400;max-width:60%">{{ $ayuda }}</dd></div>
                            @endforeach
                        </dl>
                    </details>
                @endif
            </div>

            <div class="fz-campo">
                <label for="{{ $id }}-descripcion">Descripción (opcional)</label>
                <input type="text" id="{{ $id }}-descripcion" name="descripcion" maxlength="255" value="{{ $v('descripcion', $categoria?->descripcion) }}">
            </div>

            <div class="fz-campo">
                <label for="{{ $id }}-presupuesto">Presupuesto mensual (opcional)</label>
                <input data-moneda id="{{ $id }}-presupuesto" name="presupuesto_mensual" value="{{ $v('presupuesto_mensual', $categoria?->presupuesto_mensual) }}" placeholder="Sin presupuesto">
                <p class="fz-ayuda">Te avisa en «Finanzas del mes» cuando un mes se pasa de este valor. Déjalo vacío si no quieres ese control.</p>
            </div>

            <label class="fz-check"><input type="checkbox" name="activo" value="1" @checked($activo)> Activa (una categoría inactiva no aparece para registrar gastos nuevos)</label>
        </form>
    </x-slot>

    <x-slot:footer>
        <button type="submit" form="form-{{ $id }}" class="primary-button">Guardar categoría</button>
    </x-slot>
</x-admin::modal>
