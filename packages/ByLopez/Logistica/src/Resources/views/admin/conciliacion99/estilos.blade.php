<style>
    /* Conciliación 99 Envíos. CSS propio: Tailwind de Bagisto no escanea packages/ByLopez. */
    .c99-cab { display: flex; flex-wrap: wrap; gap: 12px; justify-content: space-between; align-items: flex-start; }
    .c99-volver { display: inline-flex; align-items: center; gap: 4px; font-size: 12px; font-weight: 600; color: #2563eb; margin-bottom: 4px; }
    .c99-tabs { overflow-x: auto; -webkit-overflow-scrolling: touch; scrollbar-width: none; }
    .c99-tabs .lgc-tab { white-space: nowrap; text-decoration: none; }
    .c99-kpis { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 10px; }
    .c99-kpi { display: flex; flex-direction: column; gap: 2px; padding: 12px; text-decoration: none; border: 1px solid transparent; transition: border-color .15s; }
    .c99-kpi:hover { border-color: #93c5fd; }
    .c99-kpi--alerta { border-color: #fca5a5; }
    .c99-kpi-valor { font-size: 18px; font-weight: 800; color: #0f172a; font-variant-numeric: tabular-nums; }
    .dark .c99-kpi-valor { color: #f1f5f9; }
    .c99-kpi-ayuda { font-size: 11px; color: #64748b; line-height: 1.3; margin-top: 4px; }
    .c99-grid2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .c99-filtros { display: grid; grid-template-columns: repeat(auto-fill, minmax(140px, 1fr)); gap: 8px; align-items: end; padding: 12px; }
    .c99-filtros label, .c99-campo label { display: block; font-size: 11px; font-weight: 700; color: #475569; margin-bottom: 2px; }
    .c99-filtros .lg-input, .c99-campo .lg-input { width: 100%; }
    .c99-check { display: inline-flex; gap: 6px; align-items: center; font-size: 12px; color: #334155; }
    .c99-filtros-det > summary { display: none; list-style: none; }
    .c99-tabla-wrap { overflow-x: auto; }
    .c99-tabla td, .c99-tabla th { white-space: nowrap; }
    .c99-tabla td.c99-sit { white-space: normal; min-width: 170px; }
    .c99-tabla td.c99-sit .lg-pill { white-space: normal; }
    .c99-tabla td.c99-motivo { white-space: normal; min-width: 220px; max-width: 360px; font-size: 12px; color: #475569; }
    .c99-pie { display: flex; flex-wrap: wrap; gap: 8px; justify-content: space-between; align-items: center; padding: 10px 12px; font-size: 12px; color: #64748b; }
    .c99-barra-lote { position: sticky; bottom: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: 8px; align-items: center; justify-content: space-between; padding: 10px 12px; background: #eff6ff; border-top: 1px solid #bfdbfe; }
    .dark .c99-barra-lote { background: #172554; border-color: #1e3a8a; }
    .c99-cards { display: none; }
    .c99-card { padding: 12px; display: flex; flex-direction: column; gap: 4px; }
    .c99-card-fila { display: flex; justify-content: space-between; gap: 8px; font-size: 13px; }
    .c99-velo { position: fixed; inset: 0; z-index: 10010; display: flex; justify-content: flex-end; }
    .c99-velo-fondo { position: absolute; inset: 0; background: rgba(15, 23, 42, .45); }
    .c99-panel { position: relative; width: min(720px, 100%); height: 100%; overflow-y: auto; background: #fff; box-shadow: -8px 0 24px rgba(0,0,0,.15); padding: 16px 18px 40px; }
    .dark .c99-panel { background: #111827; }
    .c99-panel-cab { display: flex; justify-content: flex-end; margin-bottom: 8px; }
    .c99-panel h2 { font-size: 18px; font-weight: 800; color: #0f172a; }
    .dark .c99-panel h2 { color: #f1f5f9; }
    .c99-panel h3 { font-size: 13px; font-weight: 800; text-transform: uppercase; letter-spacing: .04em; color: #475569; margin: 18px 0 6px; }
    .c99-dl { display: grid; grid-template-columns: minmax(140px, 40%) 1fr; gap: 4px 12px; font-size: 13px; }
    .c99-dl dt { color: #64748b; }
    .c99-dl dd { color: #0f172a; font-weight: 600; font-variant-numeric: tabular-nums; word-break: break-word; }
    .dark .c99-dl dd { color: #e5e7eb; }
    .c99-consecuencia { border: 1px solid #bfdbfe; background: #eff6ff; border-radius: 10px; padding: 10px 12px; font-size: 13px; color: #1e3a8a; display: flex; flex-direction: column; gap: 4px; }
    .c99-consecuencia--rojo { border-color: #fecaca; background: #fef2f2; color: #991b1b; }
    .c99-form { display: flex; flex-direction: column; gap: 8px; margin-top: 8px; }
    .c99-form textarea { min-height: 60px; }
    .c99-acciones { display: flex; flex-wrap: wrap; gap: 8px; }
    .c99-hist { font-size: 12px; border-left: 2px solid #e2e8f0; padding-left: 10px; display: flex; flex-direction: column; gap: 6px; }
    .c99-hist p { margin: 0; }
    .c99-movs { max-height: 320px; overflow-y: auto; border: 1px solid #e2e8f0; border-radius: 8px; }
    .c99-movs label { display: grid; grid-template-columns: auto 1fr auto; gap: 8px; align-items: center; padding: 6px 10px; font-size: 12px; border-bottom: 1px solid #f1f5f9; }
    .c99-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .c99-chip { font-size: 12px; padding: 4px 10px; border-radius: 999px; border: 1px solid #cbd5e1; color: #334155; text-decoration: none; }
    .c99-chip--activa { background: #1d4ed8; border-color: #1d4ed8; color: #fff; }
    .lg-kpi-pregunta { font-size: 11px; color: #64748b; line-height: 1.3; }
    .c99-desglose { width: 100%; border-collapse: collapse; font-size: 13px; }
    .c99-desglose th { width: 22px; color: #64748b; font-weight: 700; text-align: left; vertical-align: top; padding: 4px 0; }
    .c99-desglose td { padding: 4px 6px; border-bottom: 1px solid #f1f5f9; vertical-align: top; }
    .c99-desglose td:last-child { text-align: right; font-weight: 600; white-space: nowrap; font-variant-numeric: tabular-nums; }
    .c99-desglose__sep td { border-top: 2px solid #e2e8f0; background: #f8fafc; }
    .dark .c99-desglose td { border-color: #1f2937; } .dark .c99-desglose__sep td { background: #111827; border-top-color: #374151; }
    .c99-traza { list-style: none; margin: 6px 0 0; padding: 0 0 0 14px; border-left: 2px solid #e2e8f0; font-size: 13px; display: flex; flex-direction: column; gap: 6px; }
    .c99-traza li { position: relative; }
    .c99-traza li::before { content: ''; position: absolute; left: -19px; top: 6px; width: 8px; height: 8px; border-radius: 999px; background: #94a3b8; }
    .c99-traza--tachado { opacity: .6; } .c99-traza--tachado > strong { text-decoration: line-through; }
    .c99-traza--rojo { color: #b91c1c; }
    .c99-movs__auto { opacity: .8; background: #fffbeb; }
    @media (max-width: 1100px) { .c99-kpis { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
    @media (max-width: 768px) {
        .c99-kpis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .c99-grid2 { grid-template-columns: 1fr; }
        .c99-kpi-ayuda { display: none; }
        .c99-filtros-det > summary { display: inline-flex; margin-bottom: 8px; }
        .c99-tabla-desktop { display: none; }
        .c99-cards { display: flex; flex-direction: column; gap: 8px; }
        .c99-dl { grid-template-columns: 1fr; }
        .c99-dl dt { margin-top: 6px; }
        .c99-panel { padding: 12px 12px 60px; }
    }
</style>
