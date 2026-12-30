{{-- Doc. 38 — ventana «Marcar pagado» de un gasto pendiente. Parámetros: $gasto (FinGasto). --}}
@php
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $id = 'pagar-'.$gasto->id;
    $abrir = old('_modal') === $id;
    $v = fn (string $campo, $defecto = null) => $abrir ? old($campo, $defecto) : $defecto;
    $hoy = now(MesFinanzas::ZONA)->toDateString();
@endphp

<x-admin::modal :is-active="$abrir">
    <x-slot:toggle>
        <button type="button" class="fz-btn primario" data-abrir="{{ $id }}">Marcar pagado</button>
    </x-slot>

    <x-slot:header>
        <p class="fz-titulo-modal text-lg font-bold text-gray-800 dark:text-white">Pagar «{{ $gasto->descripcion }}»</p>
    </x-slot>

    <x-slot:content>
        <form method="POST" action="{{ route('admin.ventas_asesor.finanzas.gastos.pagar', ['gasto' => $gasto->id]) }}" enctype="multipart/form-data" id="form-{{ $id }}" class="fz-form">
            @csrf
            <input type="hidden" name="_modal" value="{{ $id }}">

            @if ($abrir && session('error'))
                <p class="fz-aviso error" role="alert">{{ session('error') }}</p>
            @endif

            <div class="fz-caja-info">Valor: <b>{{ F::dinero($gasto->valor) }}</b>. Si el valor real fue otro, anula este gasto y regístralo de nuevo.</div>

            {{-- Un gasto guarda un solo soporte: si ya tiene (p. ej. la factura), aquí no se pide otro. --}}
            @unless ($gasto->soporte_ruta)
                @include('ventasasesor::admin.finanzas.partials.lector-comprobante', [
                    'id' => $id, 'ambito' => \ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService::FIN_GASTO,
                    'etiqueta' => 'Comprobante del pago (opcional)', 'valorFijo' => $gasto->valor,
                ])
            @endunless

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-fecha">Fecha de pago *</label>
                    <input type="date" id="{{ $id }}-fecha" name="fecha_pago" required max="{{ $hoy }}" value="{{ $v('fecha_pago', $hoy) }}">
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-medio">¿Cómo se pagó? *</label>
                    <select id="{{ $id }}-medio" name="medio" required>
                        <option value="">Elige…</option>
                        @foreach (CatalogoFinanzas::MEDIOS as $clave => $texto)
                            <option value="{{ $clave }}" @selected($v('medio') === $clave)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="fz-campo">
                <label for="{{ $id }}-referencia">Referencia (opcional)</label>
                <input type="text" id="{{ $id }}-referencia" name="referencia" maxlength="120" value="{{ $v('referencia') }}">
            </div>
        </form>
    </x-slot>

    <x-slot:footer>
        <button type="submit" form="form-{{ $id }}" class="primary-button">Confirmar pago</button>
    </x-slot>
</x-admin::modal>
