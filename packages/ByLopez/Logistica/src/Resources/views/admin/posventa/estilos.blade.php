{{-- Posventa: solo lo que el CSS compartido de Logistica (`lg-`) no cubre. Sin dashboard decorativo: pantalla operativa. --}}
<style>
    .pv-pila { display: grid; gap: 14px; }
    .pv-pasos { display: flex; gap: 6px; list-style: none; margin: 0; padding: 0; }
    .pv-pasos li { flex: 1 1 0; min-width: 0; padding: 7px 8px; border: 1px solid #e2e8f0; border-radius: 8px; background: #f8fafc; font-size: 11px; font-weight: 700; color: #64748b; text-align: center; line-height: 1.2; }
    .pv-pasos li.activo { border-color: #2563eb; background: #eff6ff; color: #1d4ed8; }
    .pv-pasos li.hecho { border-color: #86efac; background: #f0fdf4; color: #166534; }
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
    .pv-barra { position: sticky; bottom: 0; display: flex; gap: 8px; justify-content: space-between; padding: 10px 0 2px; background: linear-gradient(#fff0, #fff 28%); }
    .pv-barra .lg-btn { min-height: 44px; padding: 0 16px; font-size: 14px; }
    .pv-chip { display: inline-flex; align-items: center; gap: 6px; padding: 4px 10px; border: 1px solid #cbd5e1; border-radius: 999px; background: #fff; font-size: 12px; font-weight: 600; color: #334155; cursor: pointer; }
    .pv-chip.on { border-color: #2563eb; background: #eff6ff; color: #1d4ed8; }
    .pv-chips { display: flex; flex-wrap: wrap; gap: 6px; }
    .pv-area { width: 100%; min-height: 70px; border: 1px solid #e2e8f0; border-radius: 8px; padding: 8px 10px; font-size: 14px; }
    .pv-tabla-mini { width: 100%; border-collapse: collapse; font-size: 12px; }
    .pv-tabla-mini th, .pv-tabla-mini td { padding: 6px 4px; text-align: left; border-top: 1px solid #f1f5f9; }
    .pv-tabla-mini th { color: #64748b; font-size: 10px; text-transform: uppercase; }
    .pv-tabla-mini .der { text-align: right; font-variant-numeric: tabular-nums; }
    /* La tabla tiene 9 columnas y el menu lateral de Bagisto le quita ~270 px: por debajo de 1180 px se usan tarjetas (si no, «Ver» queda cortado). */
    @media (max-width: 1180px) {
        .pv-lista .lg-desktop { display: none; }
        .pv-lista .lg-mobile { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    }
    @media (max-width: 640px) {
        .pv-lista .lg-mobile { grid-template-columns: minmax(0, 1fr); }
        .pv-dos { grid-template-columns: minmax(0, 1fr); }
        .pv-pasos li { font-size: 10px; padding: 6px 3px; }
        .pv-opciones { grid-template-columns: minmax(0, 1fr); }
        .pv-tabla-mini { display: block; overflow-x: auto; }
    }
</style>
