{{-- Posventa: solo lo que el CSS compartido de Logistica (`lg-`) no cubre. Sin dashboard decorativo: pantalla operativa. --}}
<style>
    .pv-pila { display: grid; gap: 14px; }
    .pv-pasos { position: sticky; top: 0; z-index: 3; display: flex; gap: 6px; margin: 0; padding: 4px 0; background: #fff; }
    .pv-pasos button { flex: 1 1 0; min-width: 0; min-height: 44px; padding: 6px 8px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; font-size: 11px; font-weight: 700; color: #64748b; text-align: center; line-height: 1.2; cursor: pointer; }
    .pv-pasos button.activo { border: 2px solid #2563eb; background: #eff6ff; color: #1d4ed8; }
    .pv-pasos button.hecho { border-color: #86efac; background: #f0fdf4; color: #166534; }
    .pv-progreso { display: flex; justify-content: space-between; gap: 10px; padding: 10px 12px; border: 1px solid #fcd34d; border-radius: 10px; background: #fffbeb; font-size: 13px; color: #92400e; }
    .pv-progreso.listo { border-color: #86efac; background: #f0fdf4; color: #166534; }
    .pv-cambio { border: 1px solid #cbd5e1; border-radius: 12px; background: #fff; padding: 12px; }
    .pv-cambio-cab { display: flex; align-items: center; gap: 10px; padding-bottom: 8px; border-bottom: 1px dashed #e2e8f0; }
    .pv-cambio-etq { font-size: 10px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #64748b; }
    .pv-punto { flex: 0 0 auto; display: inline-block; width: 18px; height: 18px; border-radius: 999px; border: 1px solid rgba(15, 23, 42, .3); }
    .pv-lleva { margin-top: 10px; padding: 8px 10px; border-radius: 10px; background: #eff6ff; }
    .pv-lleva-fila { display: flex; align-items: center; gap: 10px; padding: 6px 0; }
    .pv-pregunta { margin: 12px 0 6px; font-size: 13px; font-weight: 800; color: #0f172a; }
    .pv-colores { display: flex; flex-wrap: wrap; gap: 6px; max-height: 190px; overflow-y: auto; padding: 2px; }
    .pv-color { display: inline-flex; align-items: center; gap: 7px; min-height: 38px; padding: 4px 12px 4px 8px; border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; font-size: 12px; font-weight: 600; color: #334155; cursor: pointer; }
    .pv-color small { color: #94a3b8; }
    .pv-color.on { border: 2px solid #2563eb; background: #eff6ff; color: #1d4ed8; font-weight: 800; }
    .pv-color:disabled, .pv-talla:disabled { opacity: .4; cursor: not-allowed; }
    .pv-tallas { display: grid; grid-template-columns: repeat(auto-fill, minmax(74px, 1fr)); gap: 8px; }
    .pv-talla { display: flex; flex-direction: column; align-items: center; justify-content: center; min-height: 56px; border: 2px solid #e2e8f0; border-radius: 10px; background: #fff; color: #0f172a; cursor: pointer; }
    .pv-talla b { font-size: 17px; }
    .pv-talla small { font-size: 10px; color: #64748b; }
    .pv-talla.misma { border-style: dashed; border-color: #94a3b8; }
    .pv-talla.on { border: 2px solid #16a34a; background: #f0fdf4; }
    .pv-detalle-otra summary { cursor: pointer; font-size: 13px; font-weight: 700; color: #2563eb; }
    .pv-sec { border: 1px solid #e2e8f0; border-radius: 12px; background: #fff; padding: 12px; }
    .pv-sec h4 { margin: 0 0 8px; font-size: 11px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; color: #64748b; }
    .pv-fila { display: flex; align-items: flex-start; gap: 10px; padding: 10px 0; border-top: 1px solid #f1f5f9; }
    .pv-fila:first-of-type { border-top: 0; }
    .pv-fila.sel { background: #f0f9ff; margin: 0 -12px; padding-left: 12px; padding-right: 12px; }
    .pv-fila > .pv-cuerpo { flex: 1 1 auto; min-width: 0; }
    .pv-nombre { font-size: 14px; font-weight: 700; color: #0f172a; word-break: break-word; }
    .pv-meta { margin-top: 2px; font-size: 12px; color: #64748b; }
    .pv-num { font-variant-numeric: tabular-nums; }
    .pv-paso { display: inline-flex; align-items: center; border: 1px solid #cbd5e1; border-radius: 8px; overflow: hidden; background: #fff; }
    .pv-paso button { width: 40px; height: 40px; border: 0; background: #f8fafc; font-size: 20px; font-weight: 700; color: #1e293b; cursor: pointer; }
    .pv-paso button:disabled { color: #cbd5e1; cursor: not-allowed; }
    .pv-paso input { width: 52px; height: 40px; border: 0; text-align: center; font-size: 15px; font-weight: 700; font-variant-numeric: tabular-nums; background: #fff; }
    .pv-check { width: 22px; height: 22px; margin-top: 2px; flex: 0 0 auto; accent-color: #2563eb; }
    .pv-opciones { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .pv-opcion { display: flex; align-items: center; justify-content: center; min-height: 48px; padding: 8px 10px; border: 2px solid #e2e8f0; border-radius: 10px; background: #fff; font-size: 14px; font-weight: 700; color: #334155; text-align: center; cursor: pointer; }
    .pv-opcion.on { border-color: #2563eb; background: #eff6ff; color: #1d4ed8; }
    .pv-dos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .pv-kv { display: flex; justify-content: space-between; gap: 12px; padding: 5px 0; font-size: 13px; color: #334155; }
    .pv-kv b { font-variant-numeric: tabular-nums; color: #0f172a; text-align: right; }
    .pv-kv.fuerte { margin-top: 4px; padding-top: 8px; border-top: 1px solid #e2e8f0; font-size: 14px; font-weight: 800; }
    .pv-aviso { padding: 9px 11px; border: 1px solid #fcd34d; border-radius: 8px; background: #fffbeb; font-size: 12px; color: #92400e; }
    .pv-aviso.info { border-color: #bfdbfe; background: #eff6ff; color: #1e40af; }
    .pv-aviso.error { border-color: #fda4af; background: #fff1f2; color: #9f1239; }
    .pv-barra { position: sticky; bottom: 0; z-index: 2; display: flex; gap: 8px; justify-content: space-between; margin: 0 -2px; padding: 10px 2px 4px; border-top: 1px solid #e2e8f0; background: #fff; box-shadow: 0 -6px 12px -8px rgba(15, 23, 42, .18); }
    .pv-veredicto { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border: 2px solid; border-radius: 14px; }
    .pv-veredicto.ok { border-color: #86efac; background: #f0fdf4; color: #14532d; }
    .pv-veredicto.favor { border-color: #93c5fd; background: #eff6ff; color: #1e3a8a; }
    .pv-veredicto.cobrar { border-color: #fbbf24; background: #fffbeb; color: #78350f; }
    .pv-veredicto-icono { flex: 0 0 auto; display: flex; align-items: center; justify-content: center; width: 42px; height: 42px; border-radius: 999px; font-size: 20px; font-weight: 900; }
    .pv-veredicto-icono { background: rgba(255, 255, 255, .9); box-shadow: inset 0 0 0 2px currentColor; }
    .pv-veredicto-titulo { font-size: 17px; font-weight: 800; line-height: 1.2; }
    .pv-veredicto-sub { margin-top: 2px; font-size: 12px; opacity: .85; }
    .pv-veredicto-monto { margin-left: auto; font-size: 24px; font-weight: 900; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .pv-swap { display: grid; grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr); gap: 8px; align-items: stretch; }
    .pv-swap.solo { grid-template-columns: minmax(0, 1fr); }
    .pv-swap-col { display: flex; flex-direction: column; padding: 12px; border: 1px solid; border-radius: 12px; }
    .pv-swap-col.entra { border-color: #bbf7d0; background: #f7fef9; }
    .pv-swap-col.sale { border-color: #bfdbfe; background: #f5f9ff; }
    .pv-swap-titulo { display: flex; flex-wrap: wrap; align-items: baseline; gap: 6px; margin-bottom: 4px; font-size: 13px; font-weight: 800; color: #0f172a; }
    .pv-swap-titulo small { font-size: 11px; font-weight: 600; color: #64748b; }
    .pv-swap-col.entra .pv-swap-titulo small { color: #15803d; } .pv-swap-col.sale .pv-swap-titulo small { color: #1d4ed8; }
    .pv-swap-flecha { align-self: center; font-size: 24px; font-weight: 900; color: #94a3b8; }
    .pv-item { display: flex; align-items: center; gap: 10px; padding: 8px 0; border-top: 1px dashed #e2e8f0; }
    .pv-item:first-of-type { border-top: 0; }
    .pv-item-nombre { font-size: 13px; font-weight: 700; color: #0f172a; line-height: 1.25; word-break: break-word; }
    .pv-qty { flex: 0 0 auto; display: flex; align-items: center; justify-content: center; min-width: 34px; height: 34px; padding: 0 6px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font-size: 15px; font-weight: 800; color: #0f172a; }
    .pv-qty::after { content: '×'; margin-left: 1px; font-size: 11px; color: #94a3b8; }
    .pv-swap-total { display: flex; justify-content: space-between; margin-top: auto; padding-top: 8px; border-top: 1px solid #e2e8f0; font-size: 13px; color: #475569; }
    .pv-swap-total b { color: #0f172a; font-variant-numeric: tabular-nums; }
    .pv-ok { color: #15803d; font-weight: 600; } .pv-mal { color: #b91c1c; font-weight: 700; }
    .pv-recibo { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; font-size: 14px; color: #334155; }
    .pv-recibo b { font-variant-numeric: tabular-nums; color: #0f172a; text-align: right; white-space: nowrap; }
    .pv-recibo.menos b { color: #15803d; }
    .pv-recibo.total { margin-top: 4px; padding-top: 10px; border-top: 2px solid #0f172a; font-size: 16px; font-weight: 800; color: #0f172a; }
    .pv-nota { margin-top: 6px; font-size: 12px; color: #64748b; }
    .pv-detalle { margin-top: 10px; border-top: 1px solid #f1f5f9; padding-top: 8px; }
    .pv-detalle summary { cursor: pointer; font-size: 12px; font-weight: 700; color: #2563eb; }
    .pv-detalle[open] summary { margin-bottom: 6px; }
    .pv-opciones-final { border-color: #c7d2fe; background: #f8faff; }
    .pv-opciones-final label { padding: 4px 0; font-size: 14px; }
    .pv-barra .lg-btn { min-height: 44px; padding: 0 16px; font-size: 14px; }
    .pv-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; font-size: 12px; font-weight: 600; color: #334155; cursor: pointer; }
    .pv-chip.on { border-color: #2563eb; background: #eff6ff; color: #1d4ed8; }
    .pv-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .pv-area { width: 100%; min-height: 70px; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; font-size: 14px; }
    .pv-tabla-mini { width: 100%; border-collapse: collapse; font-size: 12px; }
    .pv-tabla-mini th, .pv-tabla-mini td { padding: 6px 4px; text-align: left; border-top: 1px solid #f1f5f9; }
    .pv-tabla-mini th { color: #64748b; font-size: 10px; text-transform: uppercase; }
    .pv-tabla-mini .der { text-align: right; font-variant-numeric: tabular-nums; }
    .pv-pestanas { display: flex; gap: 4px; border-bottom: 2px solid #e2e8f0; overflow-x: auto; }
    .pv-pestanas a { flex: 0 0 auto; padding: 10px 14px; margin-bottom: -2px; border-bottom: 3px solid transparent; font-size: 14px; font-weight: 700; color: #64748b; white-space: nowrap; }
    .pv-pestanas a:hover { color: #1e293b; }
    .pv-pestanas a.on { border-bottom-color: #2563eb; color: #1d4ed8; }
    .pv-saldos { display: grid; grid-template-columns: repeat(auto-fill, minmax(220px, 1fr)); gap: 10px; }
    .pv-saldo { padding: 12px; border: 1px solid #e2e8f0; border-left-width: 4px; border-radius: 10px; background: #fff; }
    .pv-saldo.debe { border-left-color: #f59e0b; }
    .pv-saldo.debemos { border-left-color: #8b5cf6; }
    .pv-saldo.paz { border-left-color: #22c55e; }
    .pv-saldo .t { font-size: 14px; font-weight: 800; color: #0f172a; }
    .pv-saldo .s { margin-top: 2px; font-size: 13px; font-weight: 700; }
    .pv-saldo.debe .s { color: #b45309; } .pv-saldo.debemos .s { color: #6d28d9; } .pv-saldo.paz .s { color: #15803d; }
    .pv-lineas-mini { margin: 0; padding: 0; list-style: none; font-size: 12px; color: #334155; }
    .pv-lineas-mini li { padding: 1px 0; }
    .pv-lineas-mini b { font-variant-numeric: tabular-nums; }
    .pv-dir { display: inline-block; min-width: 18px; font-weight: 800; }
    .pv-dir.sale { color: #b91c1c; } .pv-dir.entra { color: #15803d; }
    .pv-sec.sale { border-left: 4px solid #fca5a5; } .pv-sec.entra { border-left: 4px solid #86efac; }
    .pv-resultados { max-height: 220px; overflow-y: auto; margin-top: 6px; border: 1px solid #e2e8f0; border-radius: 8px; }
    .pv-resultados button { display: flex; width: 100%; justify-content: space-between; gap: 8px; padding: 8px 10px; border: 0; border-top: 1px solid #f1f5f9; background: #fff; text-align: left; font-size: 13px; cursor: pointer; }
    .pv-resultados button:first-child { border-top: 0; }
    .pv-resultados button:hover { background: #f0f9ff; }
    /* La tabla tiene 9 columnas y el menu lateral de Bagisto le quita ~270 px: por debajo de 1180 px se usan tarjetas (si no, «Ver» queda cortado). */
    @media (max-width: 1180px) {
        .pv-lista .lg-desktop { display: none; }
        .pv-lista .lg-mobile { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    }
    @media (max-width: 640px) {
        .pv-lista .lg-mobile { grid-template-columns: minmax(0, 1fr); }
        .pv-dos { grid-template-columns: minmax(0, 1fr); }
        .pv-opciones { grid-template-columns: minmax(0, 1fr); }
        .pv-swap { grid-template-columns: minmax(0, 1fr); }
        .pv-swap-flecha { justify-self: center; transform: rotate(90deg); line-height: 1; }
        .pv-veredicto { flex-wrap: wrap; }
        .pv-veredicto-monto { margin-left: 54px; font-size: 22px; }
        .pv-tabla-mini { display: block; overflow-x: auto; }
    }
</style>
