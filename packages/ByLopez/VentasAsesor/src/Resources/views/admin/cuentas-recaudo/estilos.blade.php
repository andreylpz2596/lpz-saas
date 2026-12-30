{{-- Doc. 38: estilos propios (Tailwind del admin no escanea ByLopez: lo que no existe en Webkul/Admin va aquí, con prefijo cr-). --}}
<style>
    .cr-page { max-width: 100%; }
    .cr-encab { display: flex; flex-wrap: wrap; align-items: flex-start; justify-content: space-between; gap: 12px; }
    .cr-alerta { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; border: 1px solid #fcd34d; border-radius: 10px; background: #fffbeb; color: #92400e; }
    .dark .cr-alerta { border-color: #92400e; background: #451a03; color: #fcd34d; }
    .cr-filtros { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 12px; padding: 14px 16px; }
    .cr-filtros > div { min-width: 150px; }
    .cr-rango { display: flex; gap: 12px; }
    .cr-rango[hidden] { display: none; }
    .cr-check { display: inline-flex; align-items: center; gap: 6px; font-size: 13px; color: #475569; padding-bottom: 8px; }
    .dark .cr-check { color: #cbd5e1; }
    .cr-tabla { width: 100%; border-collapse: collapse; font-size: 13px; }
    .cr-tabla th { padding: 10px 12px; text-align: left; font-size: 11px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #64748b; border-bottom: 1px solid #e2e8f0; }
    .cr-tabla th.text-right, .cr-tabla td.text-right { text-align: right; }
    .cr-tabla td { padding: 10px 12px; vertical-align: top; border-bottom: 1px solid #f1f5f9; color: #334155; }
    .dark .cr-tabla th { border-color: #1f2937; }
    .dark .cr-tabla td { border-color: #1f2937; color: #e5e7eb; }
    .cr-inactiva { opacity: .6; }
    .cr-tarjeta { display: grid; gap: 10px; padding: 14px; }
    .cr-kpis { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    @media (min-width: 1100px) { .cr-kpis { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
    .cr-tarjeta__pie { display: flex; align-items: center; justify-content: space-between; gap: 8px; }
    .cr-tarjeta__marcas { display: flex; flex-wrap: wrap; align-items: center; gap: 6px; min-width: 0; }
    .cr-tarjeta__boton { flex-shrink: 0; }
    .cr-tarjeta__cifras { display: grid; grid-template-columns: 1fr 1fr; gap: 8px; }
    .cr-campos { display: grid; gap: 14px; }
    .cr-dos { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; }
    .cr-error { margin-top: 4px; font-size: 12px; font-weight: 600; color: #dc2626; }
    .cr-ayuda { margin-top: 4px; font-size: 12px; color: #64748b; }
    .cr-opciones { display: flex; flex-wrap: wrap; gap: 8px; }
    .cr-opcion { display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border: 1px solid #cbd5e1; border-radius: 999px; font-size: 13px; cursor: pointer; }
    .cr-opcion.is-active { border-color: #2563eb; background: #eff6ff; color: #1d4ed8; font-weight: 600; }
    .dark .cr-opcion { border-color: #374151; }
    .dark .cr-opcion.is-active { background: #1e3a8a; color: #fff; }
    .cr-mostrar { display: flex; gap: 10px; align-items: flex-start; padding: 12px; border: 1px solid #bbf7d0; border-radius: 10px; background: #f0fdf4; }
    .dark .cr-mostrar { border-color: #166534; background: #052e16; }
    .cr-sin { display: grid; gap: 10px; padding: 12px; border: 1px solid #e2e8f0; border-radius: 10px; }
    .dark .cr-sin { border-color: #1f2937; }
    .cr-sin__fila { display: flex; gap: 8px; align-items: center; }
    .cr-sin__fila select { flex: 1; min-width: 0; }

    @media (max-width: 640px) {
        .cr-encab__boton, .cr-alerta__boton { width: 100%; }
        .cr-filtros > div, .cr-rango, .cr-filtros button { width: 100%; }
        .cr-rango > div { flex: 1; }
        .cr-dos { grid-template-columns: 1fr; }
    }
</style>
