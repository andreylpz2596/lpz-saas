{{-- Doc. 38 — estilos de Finanzas. Se suman a los de los tableros (`tg-*`). Clases propias porque Tailwind no escanea ByLopez. --}}
<style>
    .fz-mes { display: inline-flex; align-items: center; gap: 6px; }
    .fz-mes select { height: 36px; padding: 0 30px 0 10px; border: 1px solid #e2e8f0; border-radius: 9px; background: #fff; font-size: 13px; font-weight: 600; color: #0f172a; }
    .fz-mes a { display: grid; place-items: center; width: 34px; height: 36px; border: 1px solid #e2e8f0; border-radius: 9px; background: #fff; font-size: 15px; color: #334155; }
    .fz-mes a:hover { border-color: #94a3b8; }
    .fz-barra-cab { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; margin-top: 14px; }

    /* Avisos */
    .fz-avisos { display: grid; gap: 8px; margin-top: 14px; }
    .fz-aviso { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 10px; background: #f8fafc; font-size: 13px; color: #334155; }
    .fz-aviso.alerta { border-color: #fcd34d; background: #fffbeb; color: #78350f; }
    .fz-aviso.error { border-color: #fca5a5; background: #fef2f2; color: #7f1d1d; }
    .fz-aviso b { font-weight: 700; }
    .fz-aviso a { margin-left: auto; font-weight: 600; color: #1d4ed8; white-space: nowrap; }
    .fz-aviso-icono { flex: none; font-size: 15px; line-height: 1.2; }
    .fz-aviso > span:not(.fz-aviso-icono) { flex: 1 1 0; min-width: 0; }

    /* Las cuatro preguntas */
    .fz-preguntas { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-top: 14px; }
    .fz-pregunta { position: relative; display: flex; flex-direction: column; overflow: hidden; padding: 18px; border: 1px solid #e5e7eb; border-radius: 14px; background: #fff; }
    .fz-pregunta::before { content: ""; position: absolute; inset: 0 0 auto 0; height: 4px; background: var(--fz-acento); }
    .fz-pregunta-num { display: inline-grid; place-items: center; width: 26px; height: 26px; border-radius: 999px; background: var(--fz-fondo); font-size: 13px; font-weight: 800; color: var(--fz-acento); }
    .fz-pregunta-cab { display: flex; align-items: center; gap: 10px; font-size: 15px; font-weight: 700; color: #0f172a; }
    .fz-pregunta-valor { margin-top: 14px; font-size: 30px; font-weight: 800; line-height: 1.05; letter-spacing: -.02em; color: var(--fz-valor, #0f172a); }
    .fz-pregunta-nota { margin-top: 6px; font-size: 12.5px; color: #64748b; }
    .fz-pregunta-pie { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: auto; padding-top: 12px; border-top: 1px dashed #e2e8f0; font-size: 12.5px; color: #475569; }
    .fz-pregunta-pie b { font-weight: 700; color: #0f172a; white-space: nowrap; }
    .fz-pregunta-pie b.tg-rojo { color: #b91c1c; }
    .fz-pregunta .fz-espacio { flex: 1; min-height: 12px; }

    /* Cascada de resultado */
    .fz-lineas { display: grid; }
    .fz-linea { display: grid; grid-template-columns: minmax(0, 1fr) auto auto; align-items: center; gap: 4px 14px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; font-size: 13.5px; }
    .fz-linea:last-child { border-bottom: 0; }
    .fz-linea small { display: block; margin-top: 2px; font-size: 12px; color: #94a3b8; }
    .fz-linea .v { min-width: 120px; text-align: right; font-weight: 700; white-space: nowrap; }
    .fz-linea .p { min-width: 54px; text-align: right; font-size: 12px; color: #64748b; white-space: nowrap; }
    .fz-linea.grupo { padding-top: 14px; border-bottom: 0; font-size: 11.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #64748b; }
    .fz-linea.entra .v { color: #1d4ed8; }
    .fz-linea.sale .v { color: #0f172a; }
    .fz-linea.pierde .v { color: #b91c1c; }
    .fz-linea.total { margin-top: 6px; padding: 14px 12px; border: 0; border-radius: 10px; background: #f0fdf4; font-size: 15px; font-weight: 700; }
    .fz-linea.total.negativo { background: #fef2f2; }
    .fz-linea.total .v { font-size: 18px; color: #15803d; }
    .fz-linea.total.negativo .v { color: #b91c1c; }

    /* Barras «a dónde se va la plata» */
    .fz-destino { display: grid; gap: 10px; }
    .fz-destino-fila { display: grid; grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr) auto; align-items: center; gap: 10px; font-size: 13px; }
    .fz-destino-fila .tg-barra { height: 10px; }
    .fz-destino-fila .v { min-width: 64px; text-align: right; font-weight: 700; white-space: nowrap; }
    .fz-destino-fila.utilidad { padding-top: 10px; border-top: 1px dashed #e2e8f0; font-weight: 700; }

    /* Punto de equilibrio */
    .fz-equilibrio-num { font-size: 32px; font-weight: 800; letter-spacing: -.02em; }
    .fz-progreso { position: relative; height: 16px; margin-top: 12px; overflow: hidden; border-radius: 999px; background: #f1f5f9; }
    .fz-progreso > span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, #f59e0b, #16a34a); }
    .fz-progreso.lleno > span { background: #16a34a; }
    .fz-datos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 14px; }
    .fz-dato { padding: 10px 12px; border-radius: 10px; background: #f8fafc; font-size: 12px; color: #64748b; }
    .fz-dato b { display: block; margin-top: 2px; font-size: 15px; color: #0f172a; }

    /* Estados y botones */
    .fz-estado { display: inline-flex; align-items: center; gap: 5px; padding: 2px 9px; border-radius: 999px; font-size: 11.5px; font-weight: 700; white-space: nowrap; }
    .fz-estado.sin_registrar, .fz-estado.estimado { background: #fef3c7; color: #92400e; }
    .fz-estado.pendiente { background: #e0f2fe; color: #075985; }
    .fz-estado.pagado, .fz-estado.registrado, .fz-estado.vigente { background: #dcfce7; color: #166534; }
    .fz-estado.anulado, .fz-estado.no_aplica, .fz-estado.reemplazada { background: #f1f5f9; color: #64748b; }
    .fz-estado.parcial { background: #fee2e2; color: #991b1b; }
    .fz-tipo { display: inline-flex; padding: 2px 8px; border-radius: 6px; background: #f1f5f9; font-size: 11px; font-weight: 600; color: #475569; white-space: nowrap; }
    .fz-tipo.perdida { background: #fee2e2; color: #991b1b; }
    .fz-tipo.caja { background: #ede9fe; color: #5b21b6; }
    .fz-acciones { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 6px; }
    .fz-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 32px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font-size: 12.5px; font-weight: 600; color: #0f172a; white-space: nowrap; cursor: pointer; }
    .fz-btn:hover { border-color: #64748b; }
    .fz-btn.primario { border-color: #2563eb; background: #2563eb; color: #fff; }
    .fz-btn.primario:hover { background: #1d4ed8; }
    .fz-btn.peligro { border-color: #fecaca; color: #b91c1c; }
    .fz-btn.grande { height: 38px; padding: 0 16px; font-size: 13.5px; }
    .fz-fila-anulada td { color: #94a3b8; text-decoration: line-through; }
    .fz-fila-anulada td .fz-estado, .fz-fila-anulada td .fz-acciones { text-decoration: none; }
    .fz-sec-acciones { display: flex; flex-wrap: wrap; gap: 8px; }

    /* Formularios (modales). El ancho lo da el panel del modal (`fz-panel` = 640 px). */
    .fz-panel { max-width: 640px; }
    /* Las ventanas «Marcar pagado», «Anular», «Editar»... nacen dentro de una celda de tabla (alineada a la derecha y sin saltos de
       línea): ni el formulario ni el título de la ventana heredan eso, o los textos largos se salen del panel. */
    .fz-form { display: grid; gap: 12px; padding: 6px 0; font-size: 13px; color: #0f172a; text-align: left; white-space: normal; }
    .fz-titulo-modal { text-align: left; white-space: normal; overflow-wrap: anywhere; }
    .fz-form .fz-aviso.error { margin: 0; }
    .fz-form hr { border: 0; border-top: 1px solid #e2e8f0; }
    .fz-grupo-pago { display: grid; gap: 12px; padding: 12px; border-radius: 10px; background: #f8fafc; }
    .fz-cifra-grande { font-size: 22px; font-weight: 800; letter-spacing: -.01em; }
    .fz-sub-tabla { display: block; margin-top: 2px; font-size: 11.5px; color: #94a3b8; }
    .fz-vacio-accion { display: grid; justify-items: center; gap: 10px; padding: 22px 12px; text-align: center; font-size: 13px; color: #64748b; }
    .fz-pasos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
    .fz-pasos a.tg-card { display: block; color: inherit; text-decoration: none; transition: border-color .15s; }
    .fz-pasos a.tg-card:hover { border-color: #94a3b8; }
    .fz-inactivo td { color: #94a3b8; }
    .fz-form .fz-2 { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; }
    .fz-form .fz-3 { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    .fz-campo label, .fz-campo .fz-etiqueta { display: block; margin-bottom: 4px; font-size: 12.5px; font-weight: 600; color: #334155; }
    .fz-campo input[type=text], .fz-campo input[type=number], .fz-campo input[type=date], .fz-campo input[type=month], .fz-campo input:not([type]),
    .fz-campo select, .fz-campo textarea { width: 100%; min-height: 38px; padding: 8px 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; font-size: 13.5px; color: #0f172a; }
    .fz-campo textarea { min-height: 64px; resize: vertical; }
    .fz-campo input[type=file] { width: 100%; font-size: 12.5px; }
    .fz-ayuda { margin-top: 4px; font-size: 11.5px; line-height: 1.4; color: #64748b; }
    .fz-caja-info { padding: 10px 12px; border-radius: 10px; background: #eff6ff; font-size: 12.5px; line-height: 1.45; color: #1e3a8a; }
    .fz-check { display: flex; align-items: center; gap: 8px; font-weight: 600; }
    .fz-check input { width: 18px; height: 18px; }
    .fz-opciones { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px; }
    .fz-opcion { position: relative; display: block; padding: 10px 12px 10px 38px; border: 1px solid #cbd5e1; border-radius: 10px; cursor: pointer; }
    .fz-opcion input { position: absolute; top: 12px; left: 12px; width: 16px; height: 16px; }
    .fz-opcion b { display: block; font-size: 13px; }
    .fz-opcion span { display: block; margin-top: 2px; font-size: 11.5px; color: #64748b; }
    .fz-opcion:has(input:checked) { border-color: #2563eb; background: #eff6ff; }
    .fz-subtitulo { margin: 4px 0 -4px; font-size: 11.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: #64748b; }

    /* Campos que dependen de una eleccion (CSS puro: el contenido del modal lo maneja Vue) */
    .fz-form [data-si] { display: none; }
    .fz-form:has(input[name=tipo][value=solo_comision]:checked) [data-si~=solo_comision],
    .fz-form:has(input[name=tipo][value=basico_comision]:checked) [data-si~=basico_comision],
    .fz-form:has(input[name=tipo][value=solo_basico]:checked) [data-si~=solo_basico],
    .fz-form:has(input[name=tipo][value=sin_pago]:checked) [data-si~=sin_pago],
    .fz-form:has(input[name=pagado]:checked) [data-si~=pagado] { display: block; }
    .fz-form:has(input[name=pagado]:checked) .fz-2[data-si~=pagado],
    .fz-form:has(input[name=tipo][value=basico_comision]:checked) .fz-2[data-si~=basico_comision],
    .fz-form:has(input[name=tipo][value=solo_comision]:checked) .fz-2[data-si~=solo_comision],
    .fz-form:has(input[name=tipo][value=solo_basico]:checked) .fz-2[data-si~=solo_basico] { display: grid; }

    /* Comprobante con lectura asistida: adjuntar o pegar, vista previa, resultado de la lectura y marcas en los campos llenados */
    .fz-lector .fz-lector-acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
    .fz-lector .fz-lector-adjuntar { position: relative; display: inline-flex; margin: 0; overflow: hidden; font-size: 12.5px; color: #0f172a; cursor: pointer; }
    .fz-lector .fz-lector-adjuntar input[type=file] { position: absolute; inset: 0; width: 100%; height: 100%; opacity: 0; cursor: pointer; }
    .fz-lector [data-fz-lector-pegar] { display: none; }
    .fz-puede-pegar .fz-lector [data-fz-lector-pegar] { display: inline-flex; }
    .fz-lector-archivo { display: flex; align-items: center; gap: 10px; margin-top: 8px; }
    .fz-lector-archivo[hidden] { display: none; }
    .fz-lector-archivo img, .fz-lector-pdf { flex: none; width: 56px; height: 56px; border: 1px solid #e2e8f0; border-radius: 8px; object-fit: cover; }
    .fz-lector-pdf { display: grid; place-items: center; background: #f8fafc; font-size: 12px; font-weight: 700; color: #64748b; }
    .fz-lector-nombre { flex: 1 1 auto; min-width: 0; font-size: 12px; color: #64748b; word-break: break-all; }
    .fz-lector-quitar, .fz-lector-releer { padding: 0; border: 0; background: none; font-size: 12px; font-weight: 600; cursor: pointer; }
    .fz-lector-quitar { flex: none; color: #b91c1c; }
    .fz-lector-releer { justify-self: start; color: #1d4ed8; }
    .fz-lector-estado { display: grid; gap: 6px; margin-top: 8px; }
    .fz-lector-estado:empty { display: none; }
    /* Con el archivo ya puesto, la ayuda de «cómo adjuntar» sobra: queda el resultado de la lectura. */
    .fz-lector-archivo:not([hidden]) ~ .fz-ayuda { display: none; }
    .fz-lector-estado p { margin: 0; font-size: 12px; line-height: 1.45; }
    .fz-lector-estado .fz-aviso { font-size: 12.5px; }
    .fz-lector-leyendo { font-weight: 600; color: #1d4ed8; }
    .fz-lector-ok { font-weight: 600; color: #15803d; }
    .fz-lector-msj { color: #64748b; }
    .fz-lector-adv { color: #b45309; }
    .fz-aviso a.fz-lector-ver { flex-basis: auto; margin-left: 4px; }
    .fz-campo.fz-leido input:not([type=hidden]):not([type=file]):not([type=checkbox]), .fz-campo.fz-leido select { border-color: #16a34a; background-color: #f0fdf4; box-shadow: 0 0 0 1px #16a34a; }
    .fz-campo.fz-revisar input:not([type=hidden]):not([type=file]):not([type=checkbox]), .fz-campo.fz-revisar select { border-color: #d97706; background-color: #fffbeb; box-shadow: 0 0 0 1px #d97706; }
    .fz-lector-nota { display: block; margin-top: 3px; font-size: 11.5px; font-weight: 600; }
    .fz-leido > .fz-lector-nota { color: #15803d; }
    .fz-revisar > .fz-lector-nota { color: #b45309; }
    @media (hover: none) { .fz-lector-ctrlv { display: none; } }

    /* Ficha de la asesora */
    .fz-ficha { margin-top: 22px; }
    .fz-lista { display: grid; gap: 0; margin: 0; }
    .fz-lista > div { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid #f1f5f9; font-size: 13px; }
    .fz-lista > div:last-child { border-bottom: 0; }
    .fz-lista dt { color: #64748b; }
    .fz-lista dd { margin: 0; font-weight: 600; text-align: right; }
    .fz-lista > div.total { margin-top: 4px; padding: 10px 0 4px; border-top: 1px solid #e2e8f0; border-bottom: 0; font-size: 14px; }
    .fz-lista > div.total dd { font-size: 16px; }
    .fz-saldo { margin-top: 12px; padding: 12px 14px; border-radius: 12px; background: #eff6ff; }
    .fz-saldo.cero { background: #f0fdf4; }
    .fz-saldo.negativo { background: #fef2f2; }
    .fz-saldo p { font-size: 12px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: #475569; }
    .fz-saldo b { display: block; margin-top: 2px; font-size: 24px; font-weight: 800; color: #0f172a; }
    .fz-detalles summary { cursor: pointer; font-size: 13px; font-weight: 600; color: #2563eb; }

    @media (max-width: 1180px) {
        .fz-preguntas { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (max-width: 640px) {
        .fz-preguntas { gap: 10px; }
        .fz-pregunta { padding: 14px; }
        .fz-pregunta-cab { font-size: 13px; }
        .fz-pregunta-valor { margin-top: 10px; font-size: 21px; }
        .fz-pregunta-pie { flex-direction: column; align-items: flex-start; gap: 2px; }
        .fz-linea { grid-template-columns: minmax(0, 1fr) auto; }
        .fz-linea .p { display: none; }
        .fz-linea .v { min-width: 0; }
        .fz-destino-fila { grid-template-columns: minmax(0, 1fr) auto; }
        .fz-destino-fila .tg-barra { grid-column: 1 / -1; grid-row: 2; }
        .fz-form .fz-2, .fz-form .fz-3, .fz-opciones { grid-template-columns: minmax(0, 1fr); }
        .fz-aviso { flex-wrap: wrap; }
        .fz-aviso a { flex-basis: 100%; margin-left: 25px; }
        .fz-datos { grid-template-columns: minmax(0, 1fr); }
    }

    @media (max-width: 900px) {
        .fz-pasos { grid-template-columns: minmax(0, 1fr); }
    }

    .dark .fz-pregunta, .dark .fz-mes select, .dark .fz-mes a, .dark .fz-btn, .dark .fz-campo input, .dark .fz-campo select, .dark .fz-campo textarea { border-color: #1f2937; background: #111827; color: #e5e7eb; }
    .dark .fz-pregunta-cab, .dark .fz-pregunta-pie b, .dark .fz-dato b, .dark .fz-saldo b, .dark .fz-form { color: #e5e7eb; }
    .dark .fz-aviso, .dark .fz-dato, .dark .fz-progreso, .dark .fz-saldo, .dark .fz-grupo-pago, .dark .fz-opcion:has(input:checked) { border-color: #1f2937; background: #1f2937; color: #cbd5e1; }
    .dark .fz-aviso.error { border-color: #991b1b; background: #450a0a; color: #fecaca; }
    .dark .fz-aviso.alerta { border-color: #92400e; background: #422006; color: #fde68a; }
    .dark .fz-aviso a { color: #93c5fd; }
    .dark .fz-caja-info { background: #172554; color: #bfdbfe; }
    .dark .fz-campo label, .dark .fz-campo .fz-etiqueta { color: #cbd5e1; }
    .dark .fz-linea, .dark .fz-lista > div { border-color: #1f2937; }
    .dark .fz-linea.total { background: #052e16; }
    .dark .fz-linea.total.negativo { background: #450a0a; }
    .dark .fz-lector .fz-lector-adjuntar { color: #e5e7eb; }
    .dark .fz-lector-pdf { border-color: #1f2937; background: #111827; color: #9ca3af; }
    .dark .fz-campo.fz-leido input:not([type=hidden]):not([type=file]):not([type=checkbox]), .dark .fz-campo.fz-leido select { background-color: rgba(22, 163, 74, .14); }
    .dark .fz-campo.fz-revisar input:not([type=hidden]):not([type=file]):not([type=checkbox]), .dark .fz-campo.fz-revisar select { background-color: rgba(217, 119, 6, .14); }
    .dark .fz-leido > .fz-lector-nota, .dark .fz-lector-ok { color: #4ade80; }
    .dark .fz-revisar > .fz-lector-nota, .dark .fz-lector-adv { color: #fbbf24; }
</style>
