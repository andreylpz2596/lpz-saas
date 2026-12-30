{{--
    Doc. 38 — ventana que pide un MOTIVO antes de una acción que no se deshace (anular un gasto o un pago, marcar «no aplica»).
    Parámetros: $id, $accion (URL POST), $boton, $titulo, $texto, $etiqueta?, $confirmar?, $ocultos? (array nombre => valor),
    $conClave? (bool: agrega una clave anti doble clic), $botonClase?
--}}
@php
    $abrir = old('_modal') === $id;
    $ocultos ??= [];
@endphp

<x-admin::modal :is-active="$abrir">
    <x-slot:toggle>
        <button type="button" class="fz-btn {{ $botonClase ?? 'peligro' }}" data-abrir="{{ $id }}">{{ $boton }}</button>
    </x-slot>

    <x-slot:header>
        <p class="fz-titulo-modal text-lg font-bold text-gray-800 dark:text-white">{{ $titulo }}</p>
    </x-slot>

    <x-slot:content>
        <form method="POST" action="{{ $accion }}" id="form-{{ $id }}" class="fz-form">
            @csrf
            <input type="hidden" name="_modal" value="{{ $id }}">
            @foreach ($ocultos as $nombre => $valor)
                <input type="hidden" name="{{ $nombre }}" value="{{ $valor }}">
            @endforeach
            @if ($conClave ?? false)
                <input type="hidden" name="clave" value="{{ $abrir ? old('clave') : (string) \Illuminate\Support\Str::uuid() }}">
            @endif

            @if ($abrir && session('error'))
                <p class="fz-aviso error" role="alert">{{ session('error') }}</p>
            @endif

            <p class="fz-caja-info">{{ $texto }}</p>

            <div class="fz-campo">
                <label for="{{ $id }}-motivo">{{ $etiqueta ?? 'Motivo' }} *</label>
                <textarea id="{{ $id }}-motivo" name="motivo" required minlength="5" maxlength="500" rows="3">{{ $abrir ? old('motivo') : '' }}</textarea>
            </div>
        </form>
    </x-slot>

    <x-slot:footer>
        <button type="submit" form="form-{{ $id }}" class="primary-button">{{ $confirmar ?? 'Confirmar' }}</button>
    </x-slot>
</x-admin::modal>
