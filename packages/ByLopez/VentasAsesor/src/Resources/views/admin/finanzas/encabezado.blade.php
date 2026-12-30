{{-- Doc. 38 — encabezado comun de Finanzas: titulo, pestañas y selector de mes. --}}
@php
    $rutas = [
        'finanzas' => ['admin.ventas_asesor.finanzas.index', 'Finanzas del mes'],
        'gastos' => ['admin.ventas_asesor.finanzas.gastos', 'Gastos del mes'],
        'configuracion' => ['admin.ventas_asesor.finanzas.configuracion', 'Configuración'],
    ];
    $rutaActual = $rutas[$pestana][0];
    $conMes = $pestana !== 'configuracion';
@endphp

<div class="tg-cab">
    <div>
        <h1 class="tg-titulo">{{ $titulo }}</h1>
        <p class="tg-sub">{{ $subtitulo }}@if ($conMes) · <span class="tg-fuerte" data-mes-texto>{{ $mes->etiqueta() }}</span>@endif</p>
    </div>

    <nav class="tg-tabs" aria-label="Finanzas">
        @foreach ($rutas as $clave => [$ruta, $texto])
            <a class="tg-tab {{ $pestana === $clave ? 'is-on' : '' }}" href="{{ route($ruta, $clave === 'configuracion' ? [] : ['mes' => $mes->clave]) }}">{{ $texto }}</a>
        @endforeach
    </nav>
</div>

@if ($conMes)
    <div class="fz-barra-cab">
        <form method="GET" action="{{ route($rutaActual) }}" class="fz-mes" aria-label="Mes">
            <a href="{{ route($rutaActual, ['mes' => $mes->anterior()->clave]) }}" title="Mes anterior" aria-label="Mes anterior">‹</a>
            <select name="mes" onchange="this.form.submit()" aria-label="Elegir mes">
                @foreach (\ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas::opciones() as $clave => $texto)
                    <option value="{{ $clave }}" @selected($clave === $mes->clave)>{{ $texto }}</option>
                @endforeach
                @unless (array_key_exists($mes->clave, \ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas::opciones()))
                    <option value="{{ $mes->clave }}" selected>{{ $mes->etiqueta() }}</option>
                @endunless
            </select>
            <a href="{{ route($rutaActual, ['mes' => $mes->siguiente()->clave]) }}" title="Mes siguiente" aria-label="Mes siguiente">›</a>
            <noscript><button type="submit" class="fz-btn">Ver</button></noscript>
        </form>

        @isset($acciones)
            <div class="fz-sec-acciones">{{ $acciones }}</div>
        @endisset
    </div>
@endif
