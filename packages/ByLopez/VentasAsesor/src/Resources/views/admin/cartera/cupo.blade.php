{{--
    Doc. 35 · CUPO DE CARTERA del cliente. Todas las cifras salen de CupoCarteraClienteService (derivadas de Cartera; nada se guarda salvo
    la politica); aqui no se calcula nada. Los permisos se vuelven a validar en el servidor: los botones solo reflejan lo que el actor puede.
    Variables: $cupo (DataObjects\CupoCartera con detalle), $cupoPuedeEditar, $cupoPuedeHistorial, $cupoPuedeExceso, $cupoBloqueoActivo,
    $cupoVerDetalle, $cliente (array con id y nombre), $dinero (closure).

    Presentacion (sin reglas): tarjeta clara con el color solo como señal (borde lateral, insignia, barra y UNA alerta), botones de Bagisto
    (primary / secondary / transparent) y lista compacta de pedidos: la mayor exposicion primero y solo los primeros visibles.
--}}
@php
    use ByLopez\VentasAsesor\DataObjects\CupoCartera;
    use Illuminate\Support\Carbon;

    $acentoCupo = ['sin_cupo' => 'gris', 'activo' => 'verde', 'cerca' => 'amarillo', 'agotado' => 'rojo', 'excedido' => 'rojo', 'bloqueado' => 'rojo'][$cupo->estado] ?? 'gris';
    $pillCupo = ['sin_cupo' => 'gris', 'activo' => 'verde', 'cerca' => 'amarillo', 'agotado' => 'rojo', 'excedido' => 'excedido', 'bloqueado' => 'bloqueado'][$cupo->estado] ?? 'gris';
    $porcentajeBarra = $cupo->utilizacionPct === null ? 0 : max(0, min(100, $cupo->utilizacionPct));
    // La barra solo se pone roja cuando la utilizacion pasa del 100 %; ambar desde «cerca» (umbral de alerta) o agotado.
    $tonoBarra = ($cupo->utilizacionPct ?? 0) > 100 ? 'rojo' : (in_array($cupo->estado, [CupoCartera::CERCA, CupoCartera::AGOTADO], true) ? 'amarillo' : 'verde');
    $pct = fn ($p) => rtrim(rtrim(number_format((float) $p, 1, ',', '.'), '0'), ',').' %';
    $excedeCupo = $cupo->carteraActiva && $cupo->tienePolitica && $cupo->exposicion > $cupo->autorizado;

    $textosCupo = trans('ventasasesor::cupo');
    $rutasCupo = [
        'editar' => route('admin.ventas_asesor.cartera.cupo.editar', ['cliente' => $cliente['id']]),
        'historial' => route('admin.ventas_asesor.cartera.cupo.historial', ['cliente' => $cliente['id']]),
        'exceso' => route('admin.ventas_asesor.cartera.cupo.exceso', ['cliente' => $cliente['id']]),
        'excesoAnular' => url(config('app.admin_url').'/ventas-asesor/cartera/cupo/exceso'),
        'pedido' => url(config('app.admin_url').'/ventas-asesor/pedidos'),
    ];
    $datosCupo = [
        'cliente_id' => (int) $cliente['id'], 'nombre' => $cliente['nombre'] ?: ('#'.$cliente['id']),
        'autorizado' => $cupo->autorizado, 'tiene_politica' => $cupo->tienePolitica, 'estado_politica' => $cupo->estadoPolitica ?? 'activo',
        'exposicion' => $cupo->exposicion, 'bloqueado' => $cupo->bloqueado(), 'dias_exceso' => (int) config('ventasasesor.cupo.dias_vigencia_excepcion', 2),
    ];

    $iconosCupo = [
        'punto' => '<circle cx="12" cy="12" r="5"/>',
        'candado' => '<rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/>',
        'alerta' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="8" x2="12" y2="12"/><line x1="12" y1="16" x2="12.01" y2="16"/>',
        'info' => '<circle cx="12" cy="12" r="10"/><line x1="12" y1="16" x2="12" y2="12"/><line x1="12" y1="8" x2="12.01" y2="8"/>',
    ];

    // Una sola alerta por estado. Con el bloqueo general apagado, la ayuda dice que hoy NO impide vender (no se contradice con la regla).
    $ayudaInformativa = $cupoBloqueoActivo ? null : trans('ventasasesor::cupo.bloque.ayuda_informativa');
    $alertaCupo = match (true) {
        ! $cupo->carteraActiva => ['tono' => 'gris', 'clave' => null, 'rol' => 'status', 'titulo' => trans('ventasasesor::cupo.bloque.cartera_inactiva'), 'ayuda' => null],
        $cupo->estado === CupoCartera::BLOQUEADO => ['tono' => 'rojo', 'clave' => 'bloqueado', 'rol' => 'alert', 'titulo' => trans('ventasasesor::cupo.bloque.bloqueado_titulo'), 'ayuda' => $ayudaInformativa ?? trans('ventasasesor::cupo.bloque.bloqueado_ayuda')],
        $cupo->estado === CupoCartera::EXCEDIDO => ['tono' => 'rojo', 'clave' => 'excedido', 'rol' => 'alert', 'titulo' => trans('ventasasesor::cupo.bloque.excedido_en', ['monto' => $dinero($cupo->exceso)]), 'ayuda' => $ayudaInformativa ?? trans('ventasasesor::cupo.bloque.excedido_ayuda')],
        $cupo->estado === CupoCartera::AGOTADO => ['tono' => 'rojo', 'clave' => 'agotado', 'rol' => 'alert', 'titulo' => trans('ventasasesor::cupo.bloque.agotado_titulo'), 'ayuda' => $ayudaInformativa ?? trans('ventasasesor::cupo.bloque.agotado_ayuda')],
        $cupo->estado === CupoCartera::CERCA => ['tono' => 'ambar', 'clave' => 'cerca', 'rol' => 'status', 'titulo' => trans('ventasasesor::cupo.bloque.cerca_aviso', ['pct' => $pct($cupo->utilizacionPct)]), 'ayuda' => null],
        $cupo->estado === CupoCartera::SIN_CUPO => ['tono' => 'ambar', 'clave' => 'sin_cupo', 'rol' => 'status', 'titulo' => trans('ventasasesor::cupo.bloque.sin_cupo_titulo'), 'ayuda' => $ayudaInformativa ?? trans('ventasasesor::cupo.bloque.sin_cupo_ayuda')],
        default => null,
    };

    // Lista: la mayor exposicion primero (lo que mas consume cupo) y solo los primeros a la vista; el resto con «Ver los N restantes».
    $pedidosCupo = collect($cupo->pedidos ?? [])->sortByDesc('exposicion')->values();
    $visiblesCupo = 5;
    $restantesCupo = max(0, $pedidosCupo->count() - $visiblesCupo);
    $fechaCorta = fn ($f) => str_replace('.', '', Carbon::parse($f)->locale(app()->getLocale())->translatedFormat('j M Y'));
    $antiguedad = fn (int $d) => $d <= 0 ? trans('ventasasesor::cupo.bloque.hoy') : trans_choice('ventasasesor::cupo.bloque.hace', $d, ['n' => $d]);
@endphp

@pushOnce('styles')
<style>
    .va-cupo { margin-top: 16px; display: grid; gap: 12px; }

    /* Tarjeta del cupo: fondo claro siempre; el estado se lee en el borde lateral, la insignia, la barra y la alerta. */
    .va-cupo-caja { padding: 16px; border-left-width: 4px; }
    .va-cupo-caja--verde { border-left-color: #16a34a; }
    .va-cupo-caja--amarillo { border-left-color: #f59e0b; }
    .va-cupo-caja--rojo { border-left-color: #e11d48; }
    .va-cupo-caja--gris { border-left-color: #94a3b8; }
    .va-cupo-enc { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 8px 16px; }
    .va-cupo-titulo { margin: 0; font-size: 12px; font-weight: 700; letter-spacing: .06em; color: #475569; }
    .dark .va-cupo-titulo { color: #cbd5e1; }
    .va-cupo-insignias { display: flex; flex-wrap: wrap; gap: 6px; }
    .va-pill--excedido { background: #be123c; border-color: #be123c; color: #fff; }
    .va-pill--bloqueado { background: #f1f5f9; border-color: #e11d48; color: #9f1239; }
    .dark .va-pill--excedido { background: #9f1239; border-color: #9f1239; color: #fff; }
    .dark .va-pill--bloqueado { background: #1f2937; border-color: #e11d48; color: #fda4af; }

    .va-cupo-cifras { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px 16px; margin: 14px 0 0; }
    .va-cupo-cifras dt { font-size: 12px; font-weight: 600; color: #64748b; }
    .va-cupo-cifras dd { margin: 2px 0 0; font-size: 20px; font-weight: 700; line-height: 1.25; color: #0f172a; overflow-wrap: anywhere; font-variant-numeric: tabular-nums; }
    .va-cupo-cifras dd.va-cupo-rojo { color: #be123c; }
    .dark .va-cupo-cifras dt { color: #9ca3af; }
    .dark .va-cupo-cifras dd { color: #fff; }
    .dark .va-cupo-cifras dd.va-cupo-rojo { color: #fda4af; }
    @media (min-width: 768px) { .va-cupo-cifras { grid-template-columns: repeat(4, minmax(0, 1fr)); max-width: 960px; } .va-cupo-cifras dd { font-size: 22px; } }

    .va-cupo-barra { height: 8px; margin-top: 12px; overflow: hidden; border-radius: 999px; background: #e2e8f0; }
    .dark .va-cupo-barra { background: #1f2937; }
    .va-cupo-barra > span { display: block; height: 100%; border-radius: 999px; background: #16a34a; }
    .va-cupo-barra--amarillo > span { background: #f59e0b; }
    .va-cupo-barra--rojo > span { background: #e11d48; }

    /* Una sola alerta, compacta, dentro de la tarjeta. */
    .va-cupo-alerta { display: flex; align-items: flex-start; gap: 10px; margin: 14px 0 0; padding: 10px 12px; border: 1px solid; border-radius: 8px; font-size: 14px; line-height: 1.35; }
    .va-cupo-alerta svg { flex: none; width: 18px; height: 18px; margin-top: 1px; fill: none; stroke: currentColor; stroke-width: 2.2; stroke-linecap: round; stroke-linejoin: round; }
    .va-cupo-alerta strong { display: block; font-weight: 700; }
    .va-cupo-alerta small { display: block; margin-top: 2px; font-size: 13px; font-weight: 400; }
    .va-cupo-alerta--rojo { background: #fff1f2; border-color: #fecdd3; color: #9f1239; }
    .va-cupo-alerta--ambar { background: #fffbeb; border-color: #fde68a; color: #92400e; }
    .va-cupo-alerta--gris { background: #f8fafc; border-color: #e2e8f0; color: #334155; }
    .dark .va-cupo-alerta--rojo { background: #4c0519; border-color: #9f1239; color: #fecdd3; }
    .dark .va-cupo-alerta--ambar { background: #451a03; border-color: #92400e; color: #fde68a; }
    .dark .va-cupo-alerta--gris { background: #0b1220; border-color: #374151; color: #d1d5db; }

    .va-cupo-exceso { margin: 12px 0 0; padding: 8px 12px; border-radius: 8px; background: #eef2ff; color: #3730a3; font-size: 13px; font-weight: 600; }
    .dark .va-cupo-exceso { background: #1e1b4b; color: #c7d2fe; }

    .va-cupo-pie-caja { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px 16px; margin-top: 14px; padding-top: 12px; border-top: 1px solid #f1f5f9; }
    .dark .va-cupo-pie-caja { border-color: #1f2937; }
    .va-cupo-meta { flex: 1 1 18rem; min-width: 0; margin: 0; font-size: 12px; line-height: 1.5; color: #64748b; }
    .dark .va-cupo-meta { color: #9ca3af; }
    .va-cupo-acc { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    /* Botones de Bagisto en tamaño compacto dentro del bloque (acciones del cupo y de cada pedido). */
    .va-cupo :is(.primary-button, .secondary-button, .transparent-button) { padding: 6px 12px; font-size: 14px; line-height: 1.3; }
    .va-cupo :is(.primary-button, .secondary-button) .text-xl { font-size: 18px; line-height: 1; }
    .va-cupo-acc > button { min-height: 36px; }
    @media (max-width: 479px) { .va-cupo-acc { width: 100%; } .va-cupo-acc > .primary-button, .va-cupo-acc > .secondary-button { flex: 1 1 auto; } }

    /* Lista de pedidos que consumen cupo: filas compactas; la exposicion es la cifra que manda. */
    .va-cupo-lista { overflow: hidden; container-type: inline-size; }
    .va-cupo-cab { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 16px; padding: 12px 16px; border-bottom: 1px solid #e2e8f0; }
    .dark .va-cupo-cab { border-color: #1f2937; }
    .va-cupo-cab h3 { display: flex; align-items: center; gap: 8px; margin: 0; font-size: 16px; font-weight: 600; color: #1f2937; }
    .dark .va-cupo-cab h3 { color: #fff; }
    .va-cupo-cuenta { display: inline-flex; min-width: 24px; justify-content: center; padding: 1px 8px; border-radius: 999px; background: #f1f5f9; color: #475569; font-size: 12px; font-weight: 700; }
    .dark .va-cupo-cuenta { background: #1f2937; color: #d1d5db; }
    .va-cupo-total { font-size: 13px; color: #64748b; }
    .va-cupo-total strong { margin-left: 4px; font-size: 15px; color: #0f172a; font-variant-numeric: tabular-nums; }
    .dark .va-cupo-total strong { color: #fff; }

    .va-cupo-fila { display: grid; grid-template-columns: minmax(0, 1fr) auto; grid-template-areas: "id expo" "cifras cifras" "acc acc"; gap: 8px 16px; align-items: center; padding: 12px 16px; border-top: 1px solid #f1f5f9; }
    .va-cupo-fila:first-of-type { border-top: 0; }
    .dark .va-cupo-fila { border-color: #1f2937; }
    .va-cupo-f-id { grid-area: id; min-width: 0; }
    .va-cupo-f-id a { font-size: 15px; font-weight: 700; color: #1d4ed8; overflow-wrap: anywhere; }
    .va-cupo-f-id a:hover { text-decoration: underline; }
    .dark .va-cupo-f-id a { color: #93c5fd; }
    .va-cupo-f-id .va-pill { margin-top: 4px; }
    .va-cupo-f-expo { grid-area: expo; text-align: right; }
    .va-cupo-f-expo span { display: block; font-size: 11px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: #64748b; }
    .va-cupo-f-expo strong { display: block; font-size: 17px; font-weight: 800; color: #9f1239; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .dark .va-cupo-f-expo strong { color: #fda4af; }
    .va-cupo-f-cifras { grid-area: cifras; display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 4px 12px; margin: 0; padding: 8px 10px; border-radius: 8px; background: #f8fafc; font-size: 12px; }
    .dark .va-cupo-f-cifras { background: #0b1220; }
    .va-cupo-f-cifras dt { color: #64748b; line-height: 1.3; }
    .va-cupo-f-cifras dd { margin: 1px 0 0; font-size: 13px; font-weight: 600; color: #1f2937; font-variant-numeric: tabular-nums; }
    .dark .va-cupo-f-cifras dd { color: #e5e7eb; }
    .va-cupo-f-acc { grid-area: acc; display: flex; gap: 8px; }
    .va-cupo-f-acc .primary-button { flex: 1 1 auto; min-height: 40px; }
    .va-cupo-f-acc .secondary-button { min-height: 40px; }
    .va-cupo-ver-texto { display: inline; }

    /* Ancho medio: acciones al lado de la exposicion. */
    @container (min-width: 600px) {
        .va-cupo-fila { grid-template-columns: minmax(0, 1fr) auto auto; grid-template-areas: "id expo acc" "cifras cifras cifras"; }
        .va-cupo-f-acc .primary-button { flex: none; }
    }
    /* Escritorio: todo en una fila, cifras agrupadas a la izquierda y acciones al final (sin estirar las columnas). */
    @container (min-width: 920px) {
        .va-cupo-fila { grid-template-columns: minmax(11rem, 15rem) minmax(8rem, 10rem) minmax(0, 1fr) auto; grid-template-areas: "id expo cifras acc"; padding: 10px 16px; }
        .va-cupo-f-expo { text-align: left; }
        .va-cupo-f-cifras { grid-template-columns: repeat(3, minmax(6.5rem, 9.5rem)); background: transparent; padding: 0; }
        .va-cupo-f-acc .primary-button, .va-cupo-f-acc .secondary-button { min-height: 36px; }
        .va-cupo-ver-texto { display: none; }
    }

    /* «Ver los N restantes» sin JavaScript (Bagisto recompila el DOM al montar Vue: el estado vive en el checkbox). */
    .va-cupo-mas-check { position: absolute; width: 1px; height: 1px; opacity: 0; }
    .va-cupo-mas-check:not(:checked) ~ .va-cupo-filas .va-cupo-fila--extra { display: none; }
    .va-cupo-mas { display: flex; justify-content: center; padding: 10px 16px; border-top: 1px solid #f1f5f9; }
    .dark .va-cupo-mas { border-color: #1f2937; }
    .va-cupo-mas label { cursor: pointer; }
    .va-cupo-mas-menos { display: none; }
    .va-cupo-mas-check:checked ~ .va-cupo-mas .va-cupo-mas-mas { display: none; }
    .va-cupo-mas-check:checked ~ .va-cupo-mas .va-cupo-mas-menos { display: inline; }
    .va-cupo-mas-check:focus-visible ~ .va-cupo-mas label { outline: 2px solid #2563eb; outline-offset: 2px; }

    /* Ventanas del cupo (dialogo nativo): dentro del viewport y con scroll interno. */
    .va-cupo-dlg { width: calc(100vw - 32px); max-width: 36rem; max-height: calc(100dvh - 32px); overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 8px; padding: 0; box-shadow: 0 10px 30px rgba(15, 23, 42, .18); }
    .va-cupo-dlg::backdrop { background: rgba(15, 23, 42, .45); }
    .dark .va-cupo-dlg { background: #111827; border-color: #374151; color: #e5e7eb; }
    .va-cupo-form { padding: 0; }
    .va-cupo-tit { margin: 0; padding: 14px 16px; border-bottom: 1px solid #e2e8f0; font-size: 18px; font-weight: 700; color: #1f2937; }
    .dark .va-cupo-tit { color: #fff; border-color: #374151; }
    .va-cupo-ayuda { margin: 12px 16px 0; font-size: 13px; color: #64748b; }
    .va-cupo-ayuda:empty { display: none; }
    .va-cupo-campos { display: grid; gap: 12px; margin: 12px 16px 0; }
    .va-cupo-lbl { display: block; font-size: 13px; font-weight: 600; color: #475569; }
    .dark .va-cupo-lbl { color: #cbd5e1; }
    .va-cupo-in { display: block; width: 100%; box-sizing: border-box; margin-top: 4px; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 6px; font-size: 16px; background: #fff; color: #0f172a; }
    .va-cupo-in[readonly] { background: #f1f5f9; color: #475569; }
    .dark .va-cupo-in { background: #1f2937; color: #fff; border-color: #374151; }
    .dark .va-cupo-in[readonly] { background: #0b1220; color: #9ca3af; }
    .va-cupo-aviso { margin: 0; padding: 8px 10px; border-radius: 6px; background: #fef3c7; color: #92400e; font-size: 13px; font-weight: 600; }
    .va-cupo-aviso--rojo { background: #ffe4e6; color: #9f1239; }
    .va-cupo-err { margin: 12px 16px 0; min-height: 1em; font-size: 14px; font-weight: 500; color: #9f1239; }
    .va-cupo-pie { position: sticky; bottom: 0; display: flex; justify-content: flex-end; gap: 8px; margin-top: 12px; padding: 12px 16px; border-top: 1px solid #e2e8f0; background: inherit; }
    .dark .va-cupo-pie { border-color: #374151; }
    .va-cupo-pie > button { min-height: 40px; }
    .va-cupo-hist { display: grid; gap: 8px; margin: 8px 0 0; padding: 0; list-style: none; }
    .va-cupo-hist li { border: 1px solid #e2e8f0; border-radius: 8px; padding: 10px 12px; font-size: 13px; line-height: 1.45; }
    .dark .va-cupo-hist li { border-color: #374151; }
    .va-cupo-hist-cab { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 8px; font-weight: 700; color: #1f2937; }
    .dark .va-cupo-hist-cab { color: #fff; }
    .va-cupo-hist-fecha { font-weight: 500; color: #64748b; }
    .va-cupo-hist-cambio { margin-top: 4px; font-size: 14px; font-variant-numeric: tabular-nums; }
    .va-cupo-hist-motivo { margin-top: 4px; font-style: italic; color: #334155; }
    .dark .va-cupo-hist-motivo { color: #d1d5db; }
    .va-cupo-sub { margin: 4px 0 0; font-size: 13px; font-weight: 700; color: #334155; }
    .dark .va-cupo-sub { color: #e5e7eb; }
    @media (max-width: 479px) { .va-cupo-pie { flex-direction: column-reverse; } .va-cupo-pie > button { width: 100%; } }
</style>
@endpushOnce

<section class="va-cupo" data-cupo-bloque data-cupo-estado="{{ $cupo->estado }}" aria-labelledby="cupo-titulo">
    <div class="va-panel va-cupo-caja va-cupo-caja--{{ $acentoCupo }}">
        <header class="va-cupo-enc">
            <div class="min-w-0">
                <h2 class="va-cupo-titulo" id="cupo-titulo">@lang('ventasasesor::cupo.bloque.titulo')</h2>
                <p class="va-sub">@lang('ventasasesor::cupo.bloque.subtitulo')</p>
            </div>
            <div class="va-cupo-insignias">
                @if (! $cupoBloqueoActivo)
                    <span class="va-pill va-pill--gris va-pill--sm" data-cupo-no-bloquea title="@lang('ventasasesor::cupo.bloque.no_bloquea')">
                        <svg viewBox="0 0 24 24" aria-hidden="true">{!! $iconosCupo['info'] !!}</svg>
                        <span>@lang('ventasasesor::cupo.bloque.solo_informativo')</span>
                    </span>
                @endif
                <span class="va-pill va-pill--{{ $pillCupo }}" data-cupo-pill="{{ $cupo->estado }}">
                    @if ($cupo->estado === CupoCartera::BLOQUEADO)
                        <svg viewBox="0 0 24 24" aria-hidden="true">{!! $iconosCupo['candado'] !!}</svg>
                    @else
                        <svg viewBox="0 0 24 24" aria-hidden="true" style="fill: currentColor">{!! $iconosCupo['punto'] !!}</svg>
                    @endif
                    <span>@lang('ventasasesor::cupo.estados.'.$cupo->estado)</span>
                </span>
            </div>
        </header>

        <dl class="va-cupo-cifras">
            <div><dt>@lang('ventasasesor::cupo.bloque.autorizado')</dt><dd data-cupo-autorizado>{{ $dinero($cupo->autorizado) }}</dd></div>
            <div><dt>@lang('ventasasesor::cupo.bloque.exposicion')</dt><dd data-cupo-exposicion>{{ $cupo->carteraActiva ? $dinero($cupo->exposicion) : '—' }}</dd></div>
            <div><dt>@lang('ventasasesor::cupo.bloque.disponible')</dt><dd data-cupo-disponible>{{ $dinero($cupo->disponible) }}</dd></div>
            <div><dt>@lang('ventasasesor::cupo.bloque.utilizacion')</dt><dd data-cupo-utilizacion @class(['va-cupo-rojo' => $excedeCupo])>{{ $cupo->utilizacionPct === null ? '—' : $pct($cupo->utilizacionPct) }}</dd></div>
        </dl>

        <div class="va-cupo-barra va-cupo-barra--{{ $tonoBarra }}" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ (int) round($porcentajeBarra) }}" aria-label="@lang('ventasasesor::cupo.bloque.utilizacion')">
            <span style="width: {{ $porcentajeBarra }}%"></span>
        </div>

        @if ($alertaCupo)
            <div class="va-cupo-alerta va-cupo-alerta--{{ $alertaCupo['tono'] }}" role="{{ $alertaCupo['rol'] }}" @if ($alertaCupo['clave']) data-cupo-alerta="{{ $alertaCupo['clave'] }}" @else data-cupo-cartera-inactiva @endif>
                <svg viewBox="0 0 24 24" aria-hidden="true">{!! $alertaCupo['clave'] === 'bloqueado' ? $iconosCupo['candado'] : $iconosCupo['alerta'] !!}</svg>
                <div>
                    <strong>{{ $alertaCupo['titulo'] }}</strong>
                    @if ($alertaCupo['ayuda'])
                        <small>{{ $alertaCupo['ayuda'] }}</small>
                    @endif
                </div>
            </div>
        @endif

        @if ($cupo->excesoVigente !== null)
            <p class="va-cupo-exceso" data-cupo-exceso-vigente>
                @lang('ventasasesor::cupo.bloque.exceso_vigente', ['monto' => $dinero($cupo->excesoVigente['exceso_autorizado']), 'fecha' => Carbon::parse($cupo->excesoVigente['vence_en'])->format('d/m/Y H:i')])
            </p>
        @endif

        <div class="va-cupo-pie-caja">
            <p class="va-cupo-meta" data-cupo-meta>
                @if ($cupo->tienePolitica)
                    @lang('ventasasesor::cupo.bloque.ultima_modificacion'): {{ Carbon::parse($cupo->actualizadoEn)->format('d/m/Y H:i') }}
                    @if ($cupo->actualizadoPorNombre) &middot; @lang('ventasasesor::cupo.bloque.por', ['nombre' => $cupo->actualizadoPorNombre]) @endif
                    @if ($cupo->motivo) &middot; «{{ $cupo->motivo }}» @endif
                @else
                    @lang('ventasasesor::cupo.bloque.nunca')
                @endif
                @if ($cupo->diasPedidoMasAntiguo !== null)
                    <br>@lang('ventasasesor::cupo.bloque.mas_antiguo', ['n' => $cupo->diasPedidoMasAntiguo])
                @endif
            </p>

            @if ($cupoPuedeEditar || $cupoPuedeExceso || $cupoPuedeHistorial)
                <div class="va-cupo-acc">
                    @if ($cupoPuedeHistorial)
                        <button type="button" class="transparent-button" data-cupo-accion="historial">@lang('ventasasesor::cupo.bloque.historial')</button>
                    @endif
                    @if ($cupoPuedeExceso)
                        <button type="button" class="secondary-button" data-cupo-accion="exceso">@lang('ventasasesor::cupo.bloque.autorizar_exceso')</button>
                    @endif
                    @if ($cupoPuedeEditar)
                        <button type="button" class="primary-button" data-cupo-accion="editar">
                            <span class="icon-edit text-xl" aria-hidden="true"></span>
                            @lang('ventasasesor::cupo.bloque.editar')
                        </button>
                    @endif
                </div>
            @endif
        </div>
    </div>

    @if ($cupoVerDetalle && $cupo->carteraActiva)
        <div class="va-panel va-cupo-lista" data-cupo-detalle>
            <div class="va-cupo-cab">
                <h3>
                    @lang('ventasasesor::cupo.bloque.pedidos_titulo')
                    @if ($pedidosCupo->isNotEmpty())
                        <span class="va-cupo-cuenta" data-cupo-cuenta>{{ $pedidosCupo->count() }}</span>
                    @endif
                </h3>
                @if ($pedidosCupo->isNotEmpty())
                    <p class="va-cupo-total" data-cupo-total>@lang('ventasasesor::cupo.bloque.total')<strong>{{ $dinero($cupo->exposicion) }}</strong></p>
                @endif
            </div>

            @if ($pedidosCupo->isEmpty())
                <p class="va-cupo-fila va-sub" data-cupo-sin-pedidos>@lang('ventasasesor::cupo.bloque.sin_pedidos')</p>
            @else
                @if ($restantesCupo > 0)
                    <input type="checkbox" id="cupo-mas" class="va-cupo-mas-check" data-cupo-mas>
                @endif

                <div class="va-cupo-filas">
                    @foreach ($pedidosCupo as $i => $p)
                        @php $saldoCartera = isset($pedidoCartera, $cobrable) ? ($pedidoCartera[$p['order_id']] ?? null) : null; @endphp
                        <div @class(['va-cupo-fila', 'va-cupo-fila--extra' => $i >= $visiblesCupo]) data-cupo-pedido="{{ $p['order_id'] }}">
                            <div class="va-cupo-f-id">
                                <a href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $p['order_id']]) }}">#{{ $p['increment_id'] }}</a>
                                <p class="va-sub">{{ $fechaCorta($p['creado']) }} &middot; {{ $antiguedad((int) $p['dias']) }}</p>
                                @if ($p['requiere_revision'])
                                    <span class="va-pill va-pill--indigo va-pill--sm">@lang('ventasasesor::cupo.bloque.requiere_revision')</span>
                                @endif
                            </div>

                            <div class="va-cupo-f-expo">
                                <span>@lang('ventasasesor::cupo.bloque.exposicion_pedido')</span>
                                <strong>{{ $dinero($p['exposicion']) }}</strong>
                            </div>

                            <dl class="va-cupo-f-cifras">
                                <div><dt>@lang('ventasasesor::cupo.bloque.total_operativo')</dt><dd>{{ $dinero($p['total_operativo']) }}</dd></div>
                                <div><dt>@lang('ventasasesor::cupo.bloque.verificado')</dt><dd>{{ $dinero($p['verificado']) }}</dd></div>
                                <div><dt>@lang('ventasasesor::cupo.bloque.sin_revisar')</dt><dd>{{ $dinero($p['sin_revisar']) }}</dd></div>
                            </dl>

                            <div class="va-cupo-f-acc">
                                {{-- Cobrar aqui mismo: el monto sugerido es el SALDO de Cartera (no la exposicion, que no descuenta lo sin revisar).
                                     Solo en Cartera del cliente, que define $pedidoCartera / $cobrable / $datosPago. --}}
                                @if ($saldoCartera && $cobrable($saldoCartera))
                                    <button
                                        type="button"
                                        class="primary-button"
                                        data-cupo-cobrar="{{ $p['order_id'] }}"
                                        title="@lang('ventasasesor::cupo.bloque.saldo_a_cobrar', ['monto' => $dinero($saldoCartera->saldo)])"
                                        aria-label="@lang('ventasasesor::app.cartera.cliente.registrar-pago') #{{ $p['increment_id'] }} · {{ $dinero($saldoCartera->saldo) }}"
                                        @click="$emitter.emit('registrar-pago-pedido', {{ $datosPago($saldoCartera) }})"
                                    >
                                        @lang('ventasasesor::app.cartera.cliente.registrar-pago')
                                    </button>
                                @endif

                                <a
                                    href="{{ route('admin.ventas_asesor.pedidos.index', ['pedido' => $p['order_id']]) }}"
                                    class="secondary-button"
                                    title="@lang('ventasasesor::app.pedidos.ver-detalle')"
                                    aria-label="@lang('ventasasesor::app.pedidos.ver-detalle') #{{ $p['increment_id'] }}"
                                >
                                    <span class="icon-view text-xl" aria-hidden="true"></span>
                                    <span class="va-cupo-ver-texto">@lang('ventasasesor::cupo.bloque.ver_pedido')</span>
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>

                @if ($restantesCupo > 0)
                    <div class="va-cupo-mas">
                        <label for="cupo-mas" class="transparent-button">
                            <span class="va-cupo-mas-mas">{{ trans_choice('ventasasesor::cupo.bloque.ver_mas', $restantesCupo, ['n' => $restantesCupo]) }}</span>
                            <span class="va-cupo-mas-menos">@lang('ventasasesor::cupo.bloque.ver_menos')</span>
                        </label>
                    </div>
                @endif
            @endif
        </div>
    @endif

    @if ($cupoPuedeEditar || $cupoPuedeExceso || $cupoPuedeHistorial)
        <dialog data-cupo-dialogo class="va-cupo-dlg">
            <form method="dialog" class="va-cupo-form" data-cupo-form>
                <h2 class="va-cupo-tit" data-cupo-titulo></h2>
                <p class="va-cupo-ayuda" data-cupo-ayuda></p>
                <div class="va-cupo-campos" data-cupo-campos></div>
                <p class="va-cupo-err" data-cupo-error role="alert"></p>
                <div class="va-cupo-pie">
                    <button type="button" class="transparent-button" data-cupo-cerrar>@lang('ventasasesor::cupo.modal.cancelar')</button>
                    <button type="submit" class="primary-button" data-cupo-enviar>@lang('ventasasesor::cupo.modal.guardar')</button>
                </div>
            </form>
        </dialog>

        @pushOnce('scripts')
            <script>
                (() => {
                    const T = @json($textosCupo);
                    const R = @json($rutasCupo);
                    const D = @json($datosCupo);
                    const PUEDE_EXCESO = @json($cupoPuedeExceso);
                    const XSRF = () => decodeURIComponent((document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN=')) ?? '').split('=').slice(1).join('='));
                    // Bagisto recompila este DOM al montar Vue y reemplaza los nodos: todo es delegado y el dialogo se busca al usarlo.
                    const dlgEl = () => document.querySelector('[data-cupo-dialogo]');
                    if (! dlgEl()) return;
                    const $ = (s) => dlgEl().querySelector(s);
                    const dinero = (v) => '$ ' + Number(v).toLocaleString('es-CO', { maximumFractionDigits: 0 });
                    const esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
                    const digitos = (s) => String(s ?? '').replace(/\D/g, '');
                    // «2026-11-30 20:08:05» → «30/11/2026 20:08» (solo presentacion; si no tiene esa forma se deja igual).
                    const fecha = (s) => { const m = String(s ?? '').match(/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/); return m ? `${m[3]}/${m[2]}/${m[1]} ${m[4]}:${m[5]}` : String(s ?? ''); };
                    const campo = (id, etiqueta, html) => `<label class="va-cupo-lbl" for="${id}">${etiqueta}${html}</label>`;
                    let ctx = null;

                    const abrir = (titulo, ayuda, campos, enviar, textoEnviar) => {
                        $('[data-cupo-titulo]').textContent = titulo;
                        $('[data-cupo-ayuda]').textContent = ayuda || '';
                        $('[data-cupo-campos]').innerHTML = campos;
                        $('[data-cupo-error]').textContent = '';
                        $('[data-cupo-enviar]').style.display = enviar ? '' : 'none';
                        $('[data-cupo-enviar]').textContent = textoEnviar || T.modal.guardar;
                        $('[data-cupo-enviar]').disabled = false;
                        $('[data-cupo-cerrar]').textContent = enviar ? T.modal.cancelar : T.modal.cerrar;
                        ctx = { enviar };
                        dlgEl().showModal();
                    };

                    const llamar = async (url, metodo, datos) => {
                        const r = await fetch(url, {
                            method: metodo,
                            headers: { 'Accept': 'application/json', 'X-XSRF-TOKEN': XSRF(), ...(datos ? { 'Content-Type': 'application/json' } : {}) },
                            body: datos ? JSON.stringify(datos) : undefined,
                        });
                        const j = await r.json().catch(() => ({}));
                        if (! r.ok) throw new Error(j.mensaje || (j.errors ? Object.values(j.errors).flat().join(' ') : '') || j.message || T.modal.error_generico);
                        return j;
                    };

                    document.addEventListener('click', (e) => { if (e.target.closest('[data-cupo-cerrar]')) dlgEl()?.close(); });
                    document.addEventListener('input', (e) => {
                        const el = e.target.closest('[data-cupo-monto]');
                        if (! el) return;
                        const d = digitos(el.value);
                        el.value = d ? Number(d).toLocaleString('es-CO') : '';
                        el.dispatchEvent(new CustomEvent('cupo-monto', { bubbles: true }));
                    });
                    document.addEventListener('submit', async (e) => {
                        if (! e.target.matches('[data-cupo-form]')) return;
                        e.preventDefault();
                        if (! ctx?.enviar) return;
                        const boton = $('[data-cupo-enviar]');
                        boton.disabled = true;
                        $('[data-cupo-error]').textContent = '';
                        try { await ctx.enviar(); location.reload(); }
                        catch (err) { $('[data-cupo-error]').textContent = err.message; boton.disabled = false; }
                    });

                    const estadoOpciones = (actual) => ['activo', 'bloqueado'].map((k) => `<option value="${k}" ${k === actual ? 'selected' : ''}>${T.modal[k]}</option>`).join('');

                    const editar = () => {
                        abrir(`${T.modal.editar_titulo} · ${D.nombre}`, T.modal.editar_ayuda,
                            campo('cupo-actual', T.modal.cupo_actual, `<input id="cupo-actual" class="va-cupo-in" readonly value="${D.tiene_politica ? dinero(D.autorizado) : T.modal.sin_valor}">`)
                            + campo('cupo-nuevo', T.modal.nuevo_cupo, `<input id="cupo-nuevo" class="va-cupo-in" data-cupo-monto inputmode="numeric" autocomplete="off" required value="${D.tiene_politica ? Number(D.autorizado).toLocaleString('es-CO', { maximumFractionDigits: 0 }) : ''}">`)
                            + campo('cupo-estado', T.modal.estado, `<select id="cupo-estado" class="va-cupo-in">${estadoOpciones(D.estado_politica)}</select>`)
                            + campo('cupo-motivo', T.modal.motivo, `<textarea id="cupo-motivo" class="va-cupo-in" rows="2" maxlength="500" required></textarea>`)
                            + '<p class="va-cupo-aviso" data-cupo-aviso hidden></p>',
                            async () => {
                                const nuevo = digitos($('#cupo-nuevo').value);
                                if (nuevo === '') throw new Error(T.modal.nuevo_cupo + ' *');
                                if (! $('#cupo-motivo').value.trim()) throw new Error(T.modal.motivo + ' *');
                                await llamar(R.editar, 'POST', {
                                    cupo: nuevo, estado: $('#cupo-estado').value, motivo: $('#cupo-motivo').value.trim(),
                                    cupo_esperado: String(D.autorizado), estado_esperado: D.estado_politica,
                                });
                            });

                        const avisar = () => {
                            const nuevo = Number(digitos($('#cupo-nuevo').value) || 0);
                            const textos = [];
                            if ($('#cupo-estado').value === 'bloqueado') textos.push(T.modal.aviso_bloqueo);
                            if (D.exposicion > 0 && nuevo < D.exposicion) textos.push(T.modal.aviso_menor_deuda.replace(':exposicion', dinero(D.exposicion)));
                            const aviso = $('[data-cupo-aviso]');
                            aviso.textContent = textos.join(' ');
                            aviso.hidden = textos.length === 0;
                        };
                        dlgEl().addEventListener('cupo-monto', avisar);
                        $('#cupo-estado').addEventListener('change', avisar);
                        avisar();
                    };

                    const exceso = () => {
                        if (D.bloqueado) {
                            abrir(T.modal.exceso_titulo, '', `<p class="va-cupo-aviso va-cupo-aviso--rojo">${T.modal.exceso_bloqueado}</p>`, null);
                            return;
                        }
                        abrir(`${T.modal.exceso_titulo} · ${D.nombre}`, T.modal.exceso_ayuda.replace(':dias', D.dias_exceso),
                            campo('cupo-exceso', T.modal.exceso_monto, `<input id="cupo-exceso" class="va-cupo-in" data-cupo-monto inputmode="numeric" autocomplete="off" required>`)
                            + campo('cupo-exceso-motivo', T.modal.motivo, `<textarea id="cupo-exceso-motivo" class="va-cupo-in" rows="2" maxlength="500" required></textarea>`),
                            async () => {
                                const monto = digitos($('#cupo-exceso').value);
                                if (monto === '' || Number(monto) <= 0) throw new Error(T.modal.exceso_monto + ' *');
                                if (! $('#cupo-exceso-motivo').value.trim()) throw new Error(T.modal.motivo + ' *');
                                await llamar(R.exceso, 'POST', { exceso: monto, motivo: $('#cupo-exceso-motivo').value.trim() });
                            }, T.bloque.autorizar_exceso);
                    };

                    // Historial: fecha · cambio · anterior → nuevo · usuario · motivo (la exposicion de ese momento como dato secundario).
                    const historial = async () => {
                        abrir(`${T.modal.historial_titulo} · ${D.nombre}`, '', '<p class="va-cupo-ayuda">…</p>', null);
                        let j;
                        try { j = await llamar(R.historial, 'GET'); }
                        catch (err) { $('[data-cupo-campos]').innerHTML = `<p class="va-cupo-aviso va-cupo-aviso--rojo">${esc(err.message)}</p>`; return; }

                        const cambios = (j.historial ?? []).map((h) => {
                            const cupo = h.cupo_anterior === null ? `${dinero(h.cupo_nuevo)} <span class="va-sub">(${T.modal.primera_vez})</span>` : (h.cupo_anterior === h.cupo_nuevo ? dinero(h.cupo_nuevo) : `${dinero(h.cupo_anterior)} → <strong>${dinero(h.cupo_nuevo)}</strong>`);
                            const estado = h.estado_anterior !== null && h.estado_anterior !== h.estado_nuevo
                                ? `<div>${T.modal.estado_cambio}: ${T.modal[h.estado_anterior]} → <strong>${T.modal[h.estado_nuevo]}</strong></div>`
                                : (h.estado_nuevo === 'bloqueado' ? `<div>${T.modal.estado_cambio}: <strong>${T.modal.bloqueado}</strong></div>` : '');

                            return `<li><div class="va-cupo-hist-cab"><span>${T.modal.acciones_estados[h.accion] ?? esc(h.accion)}</span><span class="va-cupo-hist-fecha">${esc(fecha(h.fecha))}</span></div>`
                                + `<div class="va-cupo-hist-cambio">${T.modal.cupo_cambio}: ${cupo}</div>${estado}`
                                + (h.motivo ? `<div class="va-cupo-hist-motivo">«${esc(h.motivo)}»</div>` : '')
                                + `<div class="va-sub">${esc(h.actor ?? '')}${h.exposicion_al_cambiar === null ? '' : ` · ${T.modal.exposicion_al_cambiar}: ${dinero(h.exposicion_al_cambiar)}`}</div></li>`;
                        }).join('') || `<li class="va-sub">${T.modal.sin_historial}</li>`;

                        const excesos = (j.excesos ?? []).map((x) => {
                            const pedido = x.order_id ? ` · ${T.modal.pedido}: <a href="${R.pedido}?pedido=${x.order_id}" style="color:#1d4ed8;text-decoration:underline">#${esc(x.increment_id)}</a>` : '';
                            const uso = x.estado === 'consumida' ? `<div class="va-sub">${T.modal.exposicion_antes}: ${dinero(x.exposicion_antes ?? 0)} · ${T.modal.exceso_consumido}: ${dinero(x.exceso_consumido ?? 0)}${pedido}</div>` : '';
                            const anul = x.estado === 'anulada' ? `<div class="va-sub">${T.modal.anulada_por}: ${esc(x.anulada_motivo ?? '')} (${esc(x.anulada_en ?? '')})</div>` : '';
                            const boton = x.estado === 'vigente' && PUEDE_EXCESO
                                ? `<div style="margin-top:8px"><input class="va-cupo-in" data-cupo-anular-motivo="${x.id}" maxlength="500" placeholder="${T.modal.motivo_anular}"> <button type="button" class="va-btn va-btn--no" data-cupo-anular="${x.id}" style="margin-top:6px;min-height:36px">${T.bloque.anular}</button></div>` : '';

                            return `<li data-cupo-exceso-fila="${x.id}"><div class="va-cupo-hist-cab"><span>${dinero(x.exceso_autorizado)} · ${T.modal.exceso_estados[x.estado] ?? esc(x.estado)}</span><span class="va-cupo-hist-fecha">${esc(fecha(x.creada))}</span></div>`
                                + (x.motivo ? `<div class="va-cupo-hist-motivo">«${esc(x.motivo)}»</div>` : '')
                                + `<div class="va-sub">${esc(x.autorizado_por ?? '')} · ${T.modal.vence}: ${esc(fecha(x.vence_en))}</div>${uso}${anul}${boton}</li>`;
                        }).join('') || `<li class="va-sub">${T.modal.sin_historial}</li>`;

                        $('[data-cupo-campos]').innerHTML = `<p class="va-cupo-sub">${T.modal.cambios}</p><ul class="va-cupo-hist">${cambios}</ul><p class="va-cupo-sub">${T.modal.excesos}</p><ul class="va-cupo-hist">${excesos}</ul>`;
                    };

                    document.addEventListener('click', async (ev) => {
                        const accion = ev.target.closest('[data-cupo-accion]')?.dataset.cupoAccion;
                        if (accion === 'editar') editar();
                        else if (accion === 'exceso') exceso();
                        else if (accion === 'historial') historial();

                        const anular = ev.target.closest('[data-cupo-anular]');
                        if (anular) {
                            const id = anular.dataset.cupoAnular;
                            const motivo = dlgEl().querySelector(`[data-cupo-anular-motivo="${id}"]`)?.value.trim();
                            if (! motivo) { $('[data-cupo-error]').textContent = T.modal.motivo_anular + ' *'; return; }
                            try { await llamar(`${R.excesoAnular}/${id}/anular`, 'POST', { motivo }); location.reload(); }
                            catch (err) { $('[data-cupo-error]').textContent = err.message; }
                        }
                    });
                })();
            </script>
        @endpushOnce
    @endif
</section>
