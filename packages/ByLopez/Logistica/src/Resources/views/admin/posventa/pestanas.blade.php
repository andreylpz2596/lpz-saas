{{-- Posventa: dos pestanas en la misma seccion del menu. `activa` = clientes | intercambios. --}}
<nav class="pv-pestanas mt-4" aria-label="@lang('logistica::posventa.titulo')">
    <a href="{{ route('admin.logistica.posventa.index') }}" class="{{ $activa === 'clientes' ? 'on' : '' }}" data-pv-pestana="clientes" @if ($activa === 'clientes') aria-current="page" @endif>@lang('logistica::posventa.pestanas.clientes')</a>
    <a href="{{ route('admin.logistica.posventa.intercambios.index') }}" class="{{ $activa === 'intercambios' ? 'on' : '' }}" data-pv-pestana="intercambios" @if ($activa === 'intercambios') aria-current="page" @endif>@lang('logistica::posventa.pestanas.intercambios')</a>
</nav>
