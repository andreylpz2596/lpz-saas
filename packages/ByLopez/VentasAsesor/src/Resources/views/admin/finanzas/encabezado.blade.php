{{-- Doc. 38 — encabezado comun de Finanzas: titulo, pestañas y selector de mes. --}}
@php
    $rutas = [
        'finanzas' => ['admin.ventas_asesor.finanzas.index', 'Finanzas del mes', 'finanzas'],
        'gastos' => ['admin.ventas_asesor.finanzas.gastos', 'Gastos del mes', 'gastos'],
        'configuracion' => ['admin.ventas_asesor.finanzas.configuracion', 'Configuración', 'config'],
    ];
    $rutaActual = $rutas[$pestana][0];
    $conMes = $pestana !== 'configuracion';
@endphp

<div class="fz-cab">
    <div class="fz-cab-titulo">
        <span class="fz-cab-icono">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => $rutas[$pestana][2]])</span>
        <div>
            <h1 class="fz-h1">{{ $titulo }}</h1>
            <p class="fz-sub">{{ $subtitulo }}@if ($conMes) · <span class="fz-sub-mes" data-mes-texto>{{ $mes->etiqueta() }}</span>@endif</p>
        </div>
    </div>

    <nav class="fz-tabs" aria-label="Finanzas">
        @foreach ($rutas as $clave => [$ruta, $texto, $icono])
            <a class="fz-tab {{ $pestana === $clave ? 'is-on' : '' }}" href="{{ route($ruta, $clave === 'configuracion' ? [] : ['mes' => $mes->clave]) }}" @if ($pestana === $clave) aria-current="page" @endif>
                @include('ventasasesor::admin.finanzas.partials.icono', ['n' => $icono])
                <span>{{ $texto }}</span>
            </a>
        @endforeach
    </nav>
</div>

@if ($conMes)
    <div class="fz-barra-cab">
        <form method="GET" action="{{ route($rutaActual) }}" class="fz-mes" aria-label="Mes">
            <a href="{{ route($rutaActual, ['mes' => $mes->anterior()->clave]) }}" title="Mes anterior" aria-label="Mes anterior">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'flecha-izq'])</a>
            <span class="fz-mes-sel">
                @include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'calendario'])
                <select name="mes" onchange="this.form.submit()" aria-label="Elegir mes">
                    @foreach (\ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas::opciones() as $clave => $texto)
                        <option value="{{ $clave }}" @selected($clave === $mes->clave)>{{ $texto }}</option>
                    @endforeach
                    @unless (array_key_exists($mes->clave, \ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas::opciones()))
                        <option value="{{ $mes->clave }}" selected>{{ $mes->etiqueta() }}</option>
                    @endunless
                </select>
            </span>
            <a href="{{ route($rutaActual, ['mes' => $mes->siguiente()->clave]) }}" title="Mes siguiente" aria-label="Mes siguiente">@include('ventasasesor::admin.finanzas.partials.icono', ['n' => 'flecha-der'])</a>
            <noscript><button type="submit" class="fz-btn">Ver</button></noscript>
        </form>

        @unless ($mes->esActual())
            <a class="fz-mes-actual" href="{{ route($rutaActual) }}">Ir al mes actual</a>
        @endunless

        @isset($acciones)
            <div class="fz-sec-acciones">{{ $acciones }}</div>
        @endisset
    </div>
@endif
