@php
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $opciones = ['mes' => 'Este mes', 'mes_anterior' => 'Mes anterior', '7d' => 'Últimos 7 días', '30d' => 'Últimos 30 días', '90d' => 'Últimos 90 días', 'anio' => 'Este año', 'todo' => 'Todo'];
@endphp

<div class="tg-cab">
    <div>
        <h1 class="tg-titulo">{{ $titulo }}</h1>
        <p class="tg-sub">{{ $subtitulo }} · <span class="tg-fuerte" data-periodo-texto>{{ F::etiquetaPeriodo($periodo) }}</span></p>
    </div>

    <nav class="tg-tabs" aria-label="Tableros">
        <a class="tg-tab {{ $ruta === 'admin.ventas_asesor.tableros.gerencial' ? 'is-on' : '' }}"
           href="{{ route('admin.ventas_asesor.tableros.gerencial', request()->only(['periodo', 'desde', 'hasta'])) }}">Tablero gerencial</a>
        <a class="tg-tab {{ $ruta === 'admin.ventas_asesor.tableros.productos_clientes' ? 'is-on' : '' }}"
           href="{{ route('admin.ventas_asesor.tableros.productos_clientes', request()->only(['periodo', 'desde', 'hasta'])) }}">Productos y clientes</a>
    </nav>
</div>

<div class="tg-periodos" role="group" aria-label="Periodo">
    <div class="tg-chips">
        @foreach ($opciones as $clave => $texto)
            <a class="tg-chip {{ $periodo->clave === $clave ? 'is-on' : '' }}" href="{{ route($ruta, ['periodo' => $clave]) }}">{{ $texto }}</a>
        @endforeach
    </div>

    <form method="GET" action="{{ route($ruta) }}" class="tg-rango">
        <input type="hidden" name="periodo" value="rango">
        <input type="date" name="desde" aria-label="Desde" value="{{ $periodo->inicio->toDateString() }}">
        <input type="date" name="hasta" aria-label="Hasta" value="{{ $periodo->ultimoDia()->toDateString() }}">
        <button type="submit" class="{{ $periodo->clave === 'rango' ? 'is-on' : '' }}">Ver</button>
    </form>
</div>
