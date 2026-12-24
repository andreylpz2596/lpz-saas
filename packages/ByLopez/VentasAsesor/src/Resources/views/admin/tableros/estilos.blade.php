<style>
    .tg { color: #0f172a; font-variant-numeric: tabular-nums; }
    .tg *, .tg *::before, .tg *::after { box-sizing: border-box; }
    .tg a { text-decoration: none; }

    /* Encabezado */
    .tg-cab { display: flex; flex-wrap: wrap; align-items: flex-end; justify-content: space-between; gap: 12px; }
    .tg-titulo { font-size: 22px; font-weight: 700; line-height: 1.2; margin: 0; }
    .tg-sub { margin-top: 4px; font-size: 13px; color: #64748b; }
    .tg-tabs { display: inline-flex; gap: 4px; padding: 4px; border-radius: 12px; background: #eef2f7; }
    .tg-tab { padding: 8px 14px; border-radius: 9px; font-size: 13px; font-weight: 600; color: #475569; white-space: nowrap; }
    .tg-tab:hover { color: #0f172a; }
    .tg-tab.is-on { background: #fff; color: #0f172a; box-shadow: 0 1px 2px rgba(15, 23, 42, .1); }
    .tg-periodos { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 16px; }
    .tg-chips { display: contents; }
    .tg-aviso { margin-top: 12px; padding: 8px 12px; border-radius: 10px; background: #f1f5f9; font-size: 12.5px; color: #475569; }
    .tg-chip { padding: 6px 12px; border: 1px solid #e2e8f0; border-radius: 999px; background: #fff; font-size: 12.5px; font-weight: 500; color: #334155; white-space: nowrap; }
    .tg-chip:hover { border-color: #94a3b8; }
    .tg-chip.is-on { border-color: #0f172a; background: #0f172a; color: #fff; }
    .tg-rango { display: inline-flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-left: 4px; }
    .tg-rango input { height: 32px; padding: 0 8px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff; font-size: 12.5px; color: #334155; }
    .tg-rango button { height: 32px; padding: 0 12px; border: 0; border-radius: 8px; background: #2563eb; font-size: 12.5px; font-weight: 600; color: #fff; cursor: pointer; }

    /* Tarjetas e indicadores */
    .tg-card { padding: 18px; border: 1px solid #e5e7eb; border-radius: 14px; background: #fff; }
    .tg-grid-4 { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; }
    .tg-grid-5 { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 14px; }
    .tg-2col { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 14px; }
    .tg-3-2 { display: grid; grid-template-columns: minmax(0, 3fr) minmax(0, 2fr); gap: 14px; }
    .tg-mt { margin-top: 14px; }
    .tg-kpi { position: relative; overflow: hidden; }
    .tg-kpi::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 4px; background: var(--tg-acento, #2563eb); }
    .tg-kpi-cab { display: flex; align-items: center; gap: 10px; }
    .tg-icono { display: grid; place-items: center; flex: none; width: 32px; height: 32px; border-radius: 9px; background: var(--tg-fondo, #eff6ff); color: var(--tg-acento, #2563eb); }
    .tg-icono svg { width: 18px; height: 18px; }
    .tg-kpi-label { font-size: 12px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: #64748b; }
    .tg-kpi-valor { margin-top: 12px; font-size: 28px; font-weight: 700; line-height: 1.1; letter-spacing: -.01em; }
    .tg-kpi-nota { margin-top: 8px; font-size: 12.5px; color: #64748b; }
    .tg-kpi-pie { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; margin-top: 10px; }
    .tg-mini .tg-kpi-valor { margin-top: 6px; font-size: 20px; }
    .tg-mini .tg-kpi-label { font-size: 11.5px; }
    .tg-var { display: inline-flex; align-items: center; gap: 3px; padding: 2px 8px; border-radius: 999px; font-size: 12px; font-weight: 600; white-space: nowrap; }
    .tg-var.sube { background: #dcfce7; color: #166534; }
    .tg-var.baja { background: #fee2e2; color: #991b1b; }
    .tg-var.sin { background: #f1f5f9; color: #64748b; font-weight: 500; }
    .tg-vs { font-size: 11.5px; color: #94a3b8; }

    /* Secciones */
    .tg-sec-cab { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 6px 12px; margin-bottom: 14px; }
    .tg-sec-titulo { margin: 0; font-size: 15px; font-weight: 700; }
    .tg-sec-sub { font-size: 12.5px; color: #64748b; }
    .tg-nota { margin-top: 12px; padding: 9px 12px; border-radius: 10px; background: #f8fafc; font-size: 12px; color: #64748b; }
    .tg-vacio { padding: 26px 12px; text-align: center; font-size: 13px; color: #94a3b8; }
    .tg-link { font-size: 12.5px; font-weight: 600; color: #2563eb; }
    .tg-link:hover { text-decoration: underline; }

    /* Tablas */
    .tg-tabla-caja { overflow-x: auto; margin: 0 -4px; }
    .tg-tabla { width: 100%; border-collapse: collapse; font-size: 13px; }
    .tg-tabla th { padding: 0 8px 8px; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 600; letter-spacing: .03em; text-align: left; text-transform: uppercase; color: #64748b; white-space: nowrap; }
    .tg-tabla td { padding: 10px 8px; border-bottom: 1px solid #f1f5f9; vertical-align: middle; }
    .tg-tabla tr:last-child td { border-bottom: 0; }
    .tg-tabla .n { text-align: right; white-space: nowrap; }
    .tg-tabla th.n { text-align: right; }
    .tg-tabla tfoot td { border-top: 1px solid #e2e8f0; border-bottom: 0; font-weight: 700; }
    .tg-pos { display: inline-grid; place-items: center; width: 22px; height: 22px; border-radius: 6px; background: #f1f5f9; font-size: 11.5px; font-weight: 700; color: #475569; }
    .tg-pos.oro { background: #fef3c7; color: #92400e; }
    .tg-fuerte { font-weight: 600; }
    .tg-gris { color: #64748b; }
    .tg-verde { color: #15803d; }
    .tg-rojo { color: #b91c1c; }
    .tg-pill { display: inline-flex; align-items: center; gap: 6px; padding: 2px 8px; border-radius: 999px; background: #f1f5f9; font-size: 11.5px; font-weight: 600; color: #475569; white-space: nowrap; }
    .tg-pill.alerta { background: #fee2e2; color: #991b1b; }
    .tg-pill.aviso { background: #fef3c7; color: #92400e; }
    .tg-pill.ok { background: #dcfce7; color: #166534; }
    .tg-muestra { display: inline-block; flex: none; width: 14px; height: 14px; border: 1px solid rgba(15, 23, 42, .18); border-radius: 4px; vertical-align: -2px; }
    .tg-producto { display: flex; align-items: center; gap: 8px; min-width: 150px; }

    /* Barras */
    .tg-barra { position: relative; height: 8px; overflow: hidden; border-radius: 999px; background: #f1f5f9; min-width: 70px; }
    .tg-barra > span { display: block; height: 100%; border-radius: 999px; background: var(--tg-barra, #3b82f6); }
    .tg-filas-barra { display: grid; gap: 12px; }
    .tg-fila-barra { display: grid; grid-template-columns: minmax(90px, 140px) minmax(0, 1fr) auto; align-items: center; gap: 12px; font-size: 13px; }
    .tg-fila-barra .tg-barra { height: 12px; }
    .tg-fila-barra .v { min-width: 92px; text-align: right; white-space: nowrap; }
    .tg-fila-barra .v small { display: block; font-size: 11.5px; color: #94a3b8; }

    /* Cascada de ganancia */
    .tg-cascada { display: grid; gap: 10px; }
    .tg-cascada-fila { display: grid; grid-template-columns: minmax(120px, 190px) minmax(0, 1fr) auto; align-items: center; gap: 12px; font-size: 13px; }
    .tg-cascada-pista { position: relative; height: 22px; border-radius: 6px; background: #f8fafc; }
    .tg-cascada-pista > span { position: absolute; top: 0; bottom: 0; border-radius: 6px; }
    .tg-cascada-fila .v { min-width: 110px; text-align: right; font-weight: 600; white-space: nowrap; }
    .tg-cascada-fila.total { padding-top: 10px; border-top: 1px dashed #e2e8f0; }

    /* Grafico de tendencia */
    .tg-leyenda { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12px; color: #475569; }
    .tg-leyenda i { display: inline-block; width: 10px; height: 10px; margin-right: 6px; border-radius: 3px; vertical-align: -1px; }
    .tg-graf { position: relative; height: 230px; margin-left: 58px; }
    .tg-graf-linea { position: absolute; right: 0; left: 0; border-top: 1px dashed #e2e8f0; }
    .tg-graf-linea span { position: absolute; top: -8px; left: -58px; width: 52px; font-size: 10.5px; text-align: right; color: #94a3b8; }
    .tg-graf-cols { position: absolute; inset: 0; display: flex; align-items: flex-end; gap: 3px; border-bottom: 1px solid #cbd5e1; }
    .tg-graf-col { position: relative; display: flex; flex: 1; align-items: flex-end; justify-content: center; height: 100%; }
    .tg-graf-v { position: relative; width: 76%; max-width: 34px; min-height: 0; border-radius: 4px 4px 0 0; background: #bfdbfe; }
    .tg-graf-g { position: absolute; right: 0; bottom: 0; left: 0; border-radius: 4px 4px 0 0; background: #16a34a; }
    .tg-graf-col:hover .tg-graf-v { background: #93c5fd; }
    .tg-tip { position: absolute; bottom: calc(100% + 6px); left: 50%; z-index: 5; display: none; padding: 8px 10px; border-radius: 8px; background: #0f172a; font-size: 11.5px; line-height: 1.5; color: #fff; white-space: nowrap; transform: translateX(-50%); pointer-events: none; }
    .tg-graf-col:hover .tg-tip { display: block; }
    .tg-graf-x { display: flex; gap: 3px; margin: 6px 0 0 58px; }
    .tg-graf-x span { flex: 1; overflow: visible; font-size: 10.5px; text-align: center; color: #94a3b8; white-space: nowrap; }

    /* Cartera por antiguedad */
    .tg-tramos { display: flex; height: 14px; overflow: hidden; border-radius: 999px; background: #f1f5f9; }
    .tg-tramos span { height: 100%; }
    .tg-tramos-leyenda { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 8px; margin-top: 12px; font-size: 12px; }
    .tg-tramos-leyenda b { display: block; margin-top: 2px; font-size: 13px; color: #0f172a; }
    .tg-tramos-leyenda i { display: inline-block; width: 8px; height: 8px; margin-right: 5px; border-radius: 2px; }
    .tg-dos-cifras { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .tg-caja-suave { padding: 14px; border-radius: 12px; background: #f8fafc; }
    .tg-caja-suave .tg-kpi-valor { margin-top: 4px; font-size: 22px; }

    /* Tallas (columnas) */
    .tg-tallas { display: flex; align-items: flex-end; gap: 8px; height: 190px; padding-top: 22px; border-bottom: 1px solid #cbd5e1; }
    .tg-talla { display: flex; flex: 1; flex-direction: column; align-items: center; justify-content: flex-end; height: 100%; }
    .tg-talla b { margin-bottom: 4px; font-size: 11.5px; color: #334155; }
    .tg-talla span { width: 100%; max-width: 40px; border-radius: 5px 5px 0 0; background: #6366f1; }
    .tg-tallas-x { display: flex; gap: 8px; margin-top: 6px; }
    .tg-tallas-x span { flex: 1; font-size: 11.5px; font-weight: 600; text-align: center; color: #475569; }

    @media (max-width: 1180px) {
        .tg-grid-5 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
    }

    @media (max-width: 1100px) {
        .tg-grid-4 { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .tg-2col, .tg-3-2 { grid-template-columns: minmax(0, 1fr); }
    }

    @media (max-width: 640px) {
        .tg-titulo { font-size: 19px; }
        .tg-card { padding: 14px; border-radius: 12px; }
        .tg-grid-4, .tg-grid-5 { grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; }
        .tg-kpi-valor { margin-top: 8px; font-size: 19px; }
        .tg-mini .tg-kpi-valor { font-size: 16px; }
        .tg-kpi-label { font-size: 10.5px; }
        .tg-icono { width: 26px; height: 26px; }
        .tg-icono svg { width: 15px; height: 15px; }
        .tg-kpi-nota { font-size: 11.5px; }
        .tg-tabs { width: 100%; }
        .tg-tab { flex: 1; padding: 8px 6px; text-align: center; }
        /* nowrap: en una columna con wrap cada linea toma el ancho de su contenido (670 px) y no el de la pantalla */
        .tg-periodos { flex-direction: column; flex-wrap: nowrap; align-items: stretch; gap: 8px; }
        .tg-chips { display: flex; min-width: 0; gap: 6px; overflow-x: auto; padding-bottom: 2px; scrollbar-width: none; }
        .tg-chip { flex: none; }
        .tg-rango { flex-wrap: nowrap; margin-left: 0; }
        .tg-rango input { flex: 1; min-width: 0; }
        .tg-graf { height: 180px; margin-left: 44px; }
        .tg-graf-linea span { left: -46px; width: 42px; }
        .tg-graf-x { margin-left: 44px; }
        .tg-fila-barra { grid-template-columns: minmax(72px, 96px) minmax(0, 1fr) auto; gap: 8px; font-size: 12px; }
        .tg-cascada-fila { grid-template-columns: minmax(0, 1fr) auto; }
        .tg-cascada-fila .tg-cascada-pista { grid-column: 1 / -1; grid-row: 2; }
        .tg-tramos-leyenda { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .tg-tabla { font-size: 12.5px; }
    }

    @media (max-width: 480px) {
        .tg-dos-cifras { grid-template-columns: minmax(0, 1fr); }
    }

    /* Modo oscuro del panel */
    .dark .tg { color: #e5e7eb; }
    .dark .tg-card, .dark .tg-chip, .dark .tg-tab.is-on { border-color: #1f2937; background: #111827; color: #e5e7eb; }
    .dark .tg-tabs, .dark .tg-nota, .dark .tg-aviso, .dark .tg-caja-suave, .dark .tg-barra, .dark .tg-cascada-pista, .dark .tg-tramos { background: #1f2937; }
    .dark .tg-aviso { color: #cbd5e1; }
    .dark .tg-chip.is-on { background: #e5e7eb; color: #111827; }
    .dark .tg-tabla th, .dark .tg-tabla td { border-color: #1f2937; }
    .dark .tg-tramos-leyenda b { color: #e5e7eb; }
</style>
