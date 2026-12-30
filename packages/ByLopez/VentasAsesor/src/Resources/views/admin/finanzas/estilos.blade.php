{{-- Doc. 38 — estilos de Finanzas. Se suman a los de los tableros (`tg-*`). Clases propias porque Tailwind no escanea ByLopez. --}}
<style>
    /* =====================================================================================================================
       Piel de Finanzas: colores con significado (entra = azul, sale = ámbar, sobra = verde, pierdo = rojo, configurar = violeta),
       tarjetas suaves y modo oscuro por variables. Solo presentación: ninguna regla de negocio vive aquí.
       ===================================================================================================================== */
    .fz {
        --fz-tinta: #0f172a; --fz-suave: #64748b; --fz-mudo: #94a3b8; --fz-linea: #e5e7eb; --fz-linea-suave: #f1f5f9; --fz-card: #fff; --fz-fondo-suave: #f8fafc;
        --fz-azul: #2563eb; --fz-azul-t: #eff6ff; --fz-azul-b: #bfdbfe;
        --fz-ambar: #d97706; --fz-ambar-t: #fffbeb; --fz-ambar-b: #fde68a; --fz-ambar-x: #78350f; --fz-ambar-v: #b45309;
        --fz-verde: #16a34a; --fz-verde-t: #f0fdf4; --fz-verde-b: #bbf7d0; --fz-verde-x: #166534;
        --fz-rojo: #dc2626; --fz-rojo-t: #fef2f2; --fz-rojo-b: #fecaca; --fz-rojo-x: #991b1b;
        --fz-violeta: #7c3aed; --fz-violeta-t: #f5f3ff; --fz-violeta-b: #ddd6fe;
        --fz-sombra: 0 1px 2px rgba(15, 23, 42, .05), 0 12px 28px -16px rgba(15, 23, 42, .2);
    }
    .dark .fz {
        --fz-tinta: #e5e7eb; --fz-suave: #94a3b8; --fz-mudo: #64748b; --fz-linea: #1f2937; --fz-linea-suave: #1a2332; --fz-card: #111827; --fz-fondo-suave: #1f2937;
        --fz-azul: #60a5fa; --fz-azul-t: rgba(37, 99, 235, .16); --fz-azul-b: rgba(96, 165, 250, .35);
        --fz-ambar: #fbbf24; --fz-ambar-t: rgba(217, 119, 6, .16); --fz-ambar-b: rgba(251, 191, 36, .35); --fz-ambar-x: #fde68a; --fz-ambar-v: #fbbf24;
        --fz-verde: #4ade80; --fz-verde-t: rgba(22, 163, 74, .16); --fz-verde-b: rgba(74, 222, 128, .35); --fz-verde-x: #86efac;
        --fz-rojo: #f87171; --fz-rojo-t: rgba(220, 38, 38, .16); --fz-rojo-b: rgba(248, 113, 113, .35); --fz-rojo-x: #fecaca;
        --fz-violeta: #a78bfa; --fz-violeta-t: rgba(124, 58, 237, .16); --fz-violeta-b: rgba(167, 139, 250, .35);
        --fz-sombra: 0 1px 2px rgba(0, 0, 0, .3);
    }
    .fz .tg-card { border-color: var(--fz-linea); border-radius: 16px; background: var(--fz-card); box-shadow: var(--fz-sombra); }
    .fz .tg-sec-titulo { font-size: 16px; font-weight: 800; letter-spacing: -.01em; }
    .fz .tg-sec-sub { color: var(--fz-suave); }
    .fz .tg-nota { border-radius: 12px; background: var(--fz-fondo-suave); color: var(--fz-suave); }
    .fz .tg-vacio { color: var(--fz-mudo); }
    .fz .tg-2col { align-items: start; }
    .fz .tg-tabla th { border-color: var(--fz-linea); color: var(--fz-suave); }
    .fz .tg-tabla td { border-color: var(--fz-linea-suave); }
    .fz-ic { flex: none; width: 18px; height: 18px; }

    /* Significado por color: entra = azul, sale = ámbar, sobra = verde, pierdo/falta = rojo, configurar = violeta */
    .e-entra { --fz-acento: #2563eb; --fz-fondo: #dbeafe; --fz-tinte: #eff6ff; --fz-valor: #1d4ed8; }
    .e-sale { --fz-acento: #d97706; --fz-fondo: #fef3c7; --fz-tinte: #fffbeb; }
    .e-sobra { --fz-acento: #16a34a; --fz-fondo: #dcfce7; --fz-tinte: #f0fdf4; --fz-valor: #15803d; }
    .e-pierdo, .e-falta { --fz-acento: #dc2626; --fz-fondo: #fee2e2; --fz-tinte: #fef2f2; --fz-valor: #b91c1c; }
    .e-config { --fz-acento: #7c3aed; --fz-fondo: #ede9fe; --fz-tinte: #f5f3ff; }
    .e-neutro { --fz-acento: #475569; --fz-fondo: #e2e8f0; --fz-tinte: #f8fafc; }
    .dark .e-entra { --fz-acento: #60a5fa; --fz-fondo: rgba(37, 99, 235, .24); --fz-tinte: rgba(37, 99, 235, .1); --fz-valor: #93c5fd; }
    .dark .e-sale { --fz-acento: #fbbf24; --fz-fondo: rgba(217, 119, 6, .24); --fz-tinte: rgba(217, 119, 6, .1); }
    .dark .e-sobra { --fz-acento: #4ade80; --fz-fondo: rgba(22, 163, 74, .24); --fz-tinte: rgba(22, 163, 74, .1); --fz-valor: #86efac; }
    .dark .e-pierdo, .dark .e-falta { --fz-acento: #f87171; --fz-fondo: rgba(220, 38, 38, .24); --fz-tinte: rgba(220, 38, 38, .1); --fz-valor: #fca5a5; }
    .dark .e-config { --fz-acento: #a78bfa; --fz-fondo: rgba(124, 58, 237, .26); --fz-tinte: rgba(124, 58, 237, .1); }
    .dark .e-neutro { --fz-acento: #94a3b8; --fz-fondo: #1f2937; --fz-tinte: rgba(148, 163, 184, .08); }

    /* Encabezado: título con icono, pestañas y selector de mes */
    .fz-cab { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 14px 18px; }
    .fz-cab-titulo { display: flex; align-items: center; gap: 13px; min-width: 0; }
    .fz-cab-icono { display: grid; place-items: center; flex: none; width: 46px; height: 46px; border-radius: 14px; background: linear-gradient(135deg, #2563eb, #7c3aed); color: #fff; box-shadow: 0 8px 18px -8px rgba(79, 70, 229, .7); }
    .fz-cab-icono .fz-ic { width: 24px; height: 24px; }
    .fz-h1 { margin: 0; font-size: 23px; font-weight: 800; line-height: 1.15; letter-spacing: -.02em; }
    .fz-sub { margin: 3px 0 0; font-size: 13px; color: var(--fz-suave); }
    .fz-sub-mes { font-weight: 700; color: var(--fz-tinta); }
    .fz-tabs { display: inline-flex; gap: 4px; padding: 4px; border-radius: 16px; background: #eef2f7; }
    .fz-tab { display: inline-flex; align-items: center; gap: 8px; padding: 9px 15px; border-radius: 12px; font-size: 13px; font-weight: 600; color: #475569; white-space: nowrap; transition: background .15s, color .15s; }
    .fz-tab .fz-ic { width: 16px; height: 16px; }
    .fz-tab:hover { color: #0f172a; }
    .fz-tab.is-on { background: #fff; color: #1d4ed8; box-shadow: 0 1px 2px rgba(15, 23, 42, .1), 0 4px 10px -6px rgba(37, 99, 235, .5); }
    .fz-barra-cab { display: flex; flex-wrap: wrap; align-items: center; gap: 10px 14px; margin-top: 16px; }
    .fz-mes { display: inline-flex; align-items: center; gap: 4px; padding: 4px; border: 1px solid var(--fz-linea); border-radius: 14px; background: var(--fz-card); box-shadow: var(--fz-sombra); }
    .fz-mes > a { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 10px; color: #334155; }
    .fz-mes > a:hover { background: var(--fz-linea-suave); }
    .fz-mes > a .fz-ic { width: 17px; height: 17px; }
    .fz-mes-sel { position: relative; display: inline-flex; align-items: center; }
    .fz-mes-sel .fz-ic { position: absolute; left: 10px; width: 16px; height: 16px; color: var(--fz-suave); pointer-events: none; }
    .fz-mes-sel select { height: 34px; padding: 0 28px 0 32px; border: 0; border-radius: 10px; background: transparent; font-size: 13.5px; font-weight: 700; color: var(--fz-tinta); cursor: pointer; }
    .fz-mes-actual { font-size: 12.5px; font-weight: 700; color: var(--fz-azul); }
    .fz-mes-actual:hover { text-decoration: underline; }

    /* Avisos sencillos (informativos o de error) */
    .fz-avisos { display: grid; gap: 8px; margin-top: 14px; }
    /* Se usa también dentro de los modales (fuera de `.fz`, sin variables): por eso lleva valores de respaldo. */
    .fz-aviso { display: flex; align-items: flex-start; gap: 10px; padding: 10px 12px; border: 1px solid var(--fz-linea, #e2e8f0); border-radius: 12px; background: var(--fz-fondo-suave, #f8fafc); font-size: 13px; color: #334155; }
    .fz-aviso.alerta { border-color: #fcd34d; background: #fffbeb; color: #78350f; }
    .fz-aviso.error { border-color: #fca5a5; background: #fef2f2; color: #7f1d1d; }
    .fz-aviso b { font-weight: 700; }
    .fz-aviso a { margin-left: auto; font-weight: 600; color: #1d4ed8; white-space: nowrap; }
    .fz-aviso-icono { flex: none; font-size: 15px; line-height: 1.2; }
    .fz-aviso > span:not(.fz-aviso-icono) { flex: 1 1 0; min-width: 0; }

    /* Resumen del mes: la frase que responde todo + a dónde se va cada peso */
    .fz-hero { --hero-t: #f1f5f9; --hero-b: #e2e8f0; --hero-c: #475569; position: relative; overflow: hidden; margin-top: 16px; padding: 22px 22px 20px; border: 1px solid var(--hero-b); border-radius: 20px; background: linear-gradient(135deg, var(--hero-t) 0%, var(--fz-card) 72%); box-shadow: var(--fz-sombra); }
    .fz-hero.sobra { --hero-t: #ecfdf5; --hero-b: #a7f3d0; --hero-c: #047857; }
    .fz-hero.falta { --hero-t: #fef2f2; --hero-b: #fecaca; --hero-c: #b91c1c; }
    .dark .fz-hero { --hero-t: #1f2937; --hero-b: #334155; --hero-c: #94a3b8; }
    .dark .fz-hero.sobra { --hero-t: rgba(22, 163, 74, .2); --hero-b: rgba(74, 222, 128, .4); --hero-c: #4ade80; }
    .dark .fz-hero.falta { --hero-t: rgba(220, 38, 38, .2); --hero-b: rgba(248, 113, 113, .4); --hero-c: #f87171; }
    .fz-hero::after { content: ""; position: absolute; top: -70px; right: -50px; width: 230px; height: 230px; border-radius: 50%; background: var(--hero-c); opacity: .07; pointer-events: none; }
    .fz-hero-top { position: relative; display: flex; align-items: flex-start; gap: 16px; }
    .fz-hero-icono { display: grid; place-items: center; flex: none; width: 48px; height: 48px; border-radius: 15px; background: var(--hero-c); color: #fff; }
    .dark .fz-hero-icono { color: #0f172a; }
    .fz-hero-icono .fz-ic { width: 26px; height: 26px; }
    .fz-hero-etiqueta { margin: 0; font-size: 11.5px; font-weight: 700; letter-spacing: .07em; text-transform: uppercase; color: var(--hero-c); }
    .fz-hero-titulo { margin: 5px 0 0; font-size: 25px; font-weight: 800; line-height: 1.2; letter-spacing: -.02em; color: var(--fz-tinta); }
    .fz-hero-titulo b { color: var(--hero-c); }
    .fz-hero-sub { margin: 7px 0 0; max-width: 64ch; font-size: 13.5px; line-height: 1.45; color: var(--fz-suave); }
    .fz-flujo-tit { position: relative; margin: 20px 0 8px; font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--fz-suave); }
    .fz-flujo { position: relative; display: flex; gap: 2px; height: 18px; }
    .fz-flujo > i { display: block; flex: var(--p, 1) 1 0; min-width: 3px; border-radius: 6px; background: var(--c); }
    .fz-flujo-leyenda { position: relative; display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 7px 22px; margin: 14px 0 0; padding: 0; list-style: none; }
    .fz-flujo-leyenda li { display: flex; align-items: flex-start; gap: 8px; min-width: 0; font-size: 12.5px; line-height: 1.35; color: var(--fz-suave); }
    .fz-flujo-leyenda li > span:nth-child(2) { flex: 1; min-width: 0; }
    .fz-flujo-leyenda b { white-space: nowrap; color: var(--fz-tinta); }
    .fz-punto { flex: none; width: 10px; height: 10px; margin-top: 3px; border-radius: 3px; background: var(--c, #94a3b8); }
    /* En celular la leyenda muestra los 5 conceptos más grandes y un toque abre los demás */
    .fz-ley-chk { position: absolute; opacity: 0; pointer-events: none; }
    .fz-ley-mas { display: none; }

    /* Pendientes: un solo cuadro. En computador siempre abierto; en celular se abre con un toque */
    .fz-pend { position: relative; margin-top: 14px; overflow: hidden; border: 1px solid var(--fz-ambar-b); border-radius: 16px; background: var(--fz-ambar-t); }
    .fz-pend-chk { position: absolute; opacity: 0; pointer-events: none; }
    .fz-pend-chk:focus-visible ~ .fz-pend-cab { outline: 2px solid var(--fz-azul); outline-offset: -2px; }
    .fz-pend-cab { display: flex; align-items: center; gap: 10px; padding: 12px 14px; font-size: 13.5px; font-weight: 700; color: var(--fz-ambar-x); cursor: pointer; }
    .fz-pend-num { display: inline-grid; place-items: center; min-width: 24px; height: 24px; padding: 0 7px; border-radius: 999px; background: #f59e0b; font-size: 12.5px; font-weight: 800; color: #fff; }
    .fz-pend-ayuda { margin-left: auto; font-size: 12px; font-weight: 600; color: var(--fz-ambar); }
    .fz-pend-chev { transition: transform .2s; color: var(--fz-ambar); }
    .fz-pend-chk:checked ~ .fz-pend-cab .fz-pend-chev { transform: rotate(180deg); }
    .fz-pend-cuerpo { display: none; border-top: 1px solid var(--fz-ambar-b); }
    .fz-pend-chk:checked ~ .fz-pend-cuerpo { display: block; }
    .fz-pend-fila { display: flex; align-items: center; gap: 12px; padding: 11px 14px; font-size: 13px; line-height: 1.4; color: var(--fz-ambar-x); }
    .fz-pend-fila + .fz-pend-fila { border-top: 1px dashed var(--fz-ambar-b); }
    .fz-pend-fila > .fz-ic { color: var(--fz-ambar); }
    .fz-pend-fila > span { flex: 1; min-width: 0; }
    .fz-pend-resolver { display: inline-flex; flex: none; align-items: center; gap: 6px; padding: 6px 12px; border: 1px solid #f59e0b; border-radius: 999px; background: var(--fz-card); font-size: 12.5px; font-weight: 700; color: var(--fz-ambar); white-space: nowrap; }
    .fz-pend-resolver .fz-ic { width: 14px; height: 14px; }
    .fz-pend-resolver:hover { background: #f59e0b; color: #fff; }
    .fz-nota-info { display: flex; align-items: center; gap: 8px; margin-top: 12px; padding: 9px 12px; border-radius: 12px; background: var(--fz-azul-t); font-size: 12.5px; color: var(--fz-azul); }
    .fz-nota-info .fz-ic { width: 16px; height: 16px; }

    /* Las cuatro preguntas */
    .fz-preguntas { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-top: 16px; }
    .fz-pregunta { position: relative; display: flex; flex-direction: column; overflow: hidden; padding: 18px; border: 1px solid var(--fz-linea); border-radius: 16px; background: linear-gradient(180deg, var(--fz-tinte, #f8fafc) 0%, var(--fz-card) 62%); box-shadow: var(--fz-sombra); }
    .fz-pregunta-cab { display: flex; align-items: center; gap: 10px; font-size: 14px; font-weight: 700; color: var(--fz-tinta); }
    .fz-pregunta-icono { display: grid; place-items: center; flex: none; width: 34px; height: 34px; border-radius: 11px; background: var(--fz-fondo); color: var(--fz-acento); }
    .fz-pregunta-num { margin-left: auto; font-size: 11px; font-weight: 800; letter-spacing: .06em; color: var(--fz-acento); opacity: .75; }
    .fz-pregunta-valor { margin-top: 14px; font-size: 30px; font-weight: 800; line-height: 1.05; letter-spacing: -.025em; color: var(--fz-valor, var(--fz-tinta)); }
    .fz-pregunta-nota { margin-top: 7px; font-size: 12.5px; line-height: 1.45; color: var(--fz-suave); }
    .fz-pregunta-pie { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: auto; padding-top: 12px; border-top: 1px dashed var(--fz-linea); font-size: 12.5px; color: var(--fz-suave); }
    .fz-pregunta-pie b { font-weight: 700; color: var(--fz-tinta); white-space: nowrap; }
    .fz-pregunta-pie b.tg-rojo { color: var(--fz-rojo); }
    .fz-pregunta .fz-espacio { flex: 1; min-height: 12px; }

    /* Detalle: de lo que entra a lo que sobra. Grupos que en celular se pliegan; en computador siempre abiertos */
    .fz-det { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 14px; align-items: start; margin-top: 14px; }
    .fz-det-col { display: grid; gap: 14px; }
    .fz-grupo { position: relative; overflow: hidden; border: 1px solid var(--fz-linea); border-radius: 16px; background: var(--fz-card); box-shadow: var(--fz-sombra); }
    .fz-grupo-chk { position: absolute; opacity: 0; pointer-events: none; }
    .fz-grupo-chk:focus-visible ~ .fz-grupo-cab { outline: 2px solid var(--fz-azul); outline-offset: -2px; }
    .fz-grupo-cab { display: flex; align-items: center; gap: 12px; padding: 14px 16px; cursor: pointer; }
    .fz-grupo-icono { display: grid; place-items: center; flex: none; width: 34px; height: 34px; border-radius: 11px; background: var(--fz-fondo); color: var(--fz-acento); }
    .fz-grupo-titulo { flex: 1; min-width: 0; font-size: 15px; font-weight: 800; letter-spacing: -.01em; }
    .fz-grupo-titulo small { display: block; margin-top: 1px; font-size: 12px; font-weight: 500; letter-spacing: 0; color: var(--fz-suave); }
    .fz-grupo-total { text-align: right; white-space: nowrap; }
    .fz-grupo-total b { display: block; font-size: 16px; font-weight: 800; color: var(--fz-valor, var(--fz-tinta)); }
    .fz-grupo-total em { display: block; font-size: 12px; font-style: normal; color: var(--fz-suave); }
    .fz-grupo-chev { color: var(--fz-suave); transition: transform .2s; }
    .fz-grupo-chk:checked ~ .fz-grupo-cab .fz-grupo-chev { transform: rotate(180deg); }
    .fz-grupo-cuerpo { display: none; padding: 2px 16px 10px; border-top: 1px solid var(--fz-linea); }
    .fz-grupo-chk:checked ~ .fz-grupo-cuerpo { display: block; }
    .fz-filas { display: grid; }
    .fz-fila { display: grid; grid-template-columns: auto minmax(0, 1fr) auto; align-items: start; gap: 2px 10px; padding: 11px 0; border-bottom: 1px solid var(--fz-linea-suave); font-size: 13.5px; }
    .fz-fila:last-child { border-bottom: 0; }
    .fz-fila .fz-punto { margin-top: 5px; }
    .fz-fila-texto { min-width: 0; }
    .fz-fila-texto small { display: block; margin-top: 2px; font-size: 12px; color: var(--fz-mudo); }
    .fz-fila-valor { text-align: right; white-space: nowrap; }
    .fz-fila-valor b { display: block; font-weight: 700; }
    .fz-fila-valor em { display: block; font-size: 11.5px; font-style: normal; color: var(--fz-suave); }
    .fz-fila-barra { grid-column: 2 / -1; height: 5px; margin-top: 7px; overflow: hidden; border-radius: 999px; background: var(--fz-linea-suave); }
    .fz-fila-barra > i { display: block; height: 100%; border-radius: 999px; background: var(--c, #94a3b8); }
    .fz-fila.entra .fz-fila-valor b { color: var(--fz-azul); }
    .fz-fila.pierde .fz-fila-valor b { color: var(--fz-rojo); }
    .fz-fila.cero { opacity: .5; }
    .fz-fila.sin-punto { grid-template-columns: minmax(0, 1fr) auto; }
    .fz-subgrupo { margin: 14px 0 2px; font-size: 11.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--fz-suave); }
    .fz-total { display: flex; align-items: center; gap: 12px; padding: 16px 18px; border: 1px solid var(--fz-verde-b); border-radius: 16px; background: var(--fz-verde-t); }
    .fz-total.negativo { border-color: var(--fz-rojo-b); background: var(--fz-rojo-t); }
    .fz-total-icono { display: grid; place-items: center; flex: none; width: 38px; height: 38px; border-radius: 12px; background: var(--fz-verde); color: #fff; }
    .dark .fz-total-icono { color: #0f172a; }
    .fz-total.negativo .fz-total-icono { background: var(--fz-rojo); }
    .fz-total-texto { flex: 1; min-width: 0; font-size: 14px; font-weight: 700; }
    .fz-total-texto small { display: block; font-size: 12px; font-weight: 500; color: var(--fz-suave); }
    .fz-total-valor { font-size: 22px; font-weight: 800; letter-spacing: -.02em; color: var(--fz-verde); white-space: nowrap; }
    .fz-total.negativo .fz-total-valor { color: var(--fz-rojo); }

    /* Punto de equilibrio */
    .fz-equilibrio-num { font-size: 34px; font-weight: 800; letter-spacing: -.03em; }
    .fz-progreso { position: relative; height: 14px; margin-top: 12px; overflow: hidden; border-radius: 999px; background: var(--fz-linea-suave); }
    .fz-progreso > span { display: block; height: 100%; border-radius: 999px; background: linear-gradient(90deg, #f59e0b, #16a34a); }
    .fz-progreso.lleno > span, .fz-progreso.pago > span { background: #16a34a; }
    .fz-progreso.pago { height: 10px; margin-top: 0; }
    .fz-datos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; margin-top: 14px; }
    .fz-dato { padding: 11px 13px; border-radius: 12px; background: var(--fz-fondo-suave); font-size: 12px; color: var(--fz-suave); }
    .fz-dato b { display: block; margin-top: 2px; font-size: 15px; color: var(--fz-tinta); }

    /* Asesoras: una tarjeta por persona */
    .fz-asesoras { display: grid; grid-template-columns: repeat(auto-fill, minmax(310px, 1fr)); gap: 14px; }
    .fz-ases { display: flex; flex-direction: column; gap: 12px; padding: 16px; border: 1px solid var(--fz-linea); border-radius: 16px; background: var(--fz-card); box-shadow: var(--fz-sombra); }
    .fz-ases-cab { display: flex; align-items: center; gap: 12px; }
    .fz-avatar { display: grid; place-items: center; flex: none; width: 42px; height: 42px; border-radius: 999px; background: var(--av, #e0e7ff); font-size: 14px; font-weight: 800; color: var(--avt, #3730a3); }
    .fz-avatar.fz-avatar-s { width: 34px; height: 34px; font-size: 12px; }
    .fz-ases-nombre { display: block; font-size: 14.5px; font-weight: 700; color: var(--fz-tinta); }
    .fz-ases-nombre:hover { text-decoration: underline; }
    .fz-ases-tipo { display: block; margin-top: 2px; font-size: 12px; color: var(--fz-suave); }
    .fz-ases-deja { padding: 12px 14px; border-radius: 12px; background: var(--fz-verde-t); }
    .fz-ases-deja.negativo { background: var(--fz-rojo-t); }
    .fz-ases-deja span { display: block; font-size: 12px; font-weight: 600; color: var(--fz-suave); }
    .fz-ases-deja b { display: block; margin-top: 1px; font-size: 22px; font-weight: 800; letter-spacing: -.02em; color: var(--fz-verde); }
    .fz-ases-deja.negativo b { color: var(--fz-rojo); }
    .fz-ases-deja small { display: block; margin-top: 1px; font-size: 11.5px; color: var(--fz-suave); }
    .fz-ases-datos { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 8px 14px; margin: 0; }
    .fz-ases-datos div { min-width: 0; }
    .fz-ases-datos dt { font-size: 11.5px; color: var(--fz-suave); }
    .fz-ases-datos dd { margin: 1px 0 0; font-size: 13.5px; font-weight: 700; color: var(--fz-tinta); }
    .fz-ases-datos dd small { display: block; font-size: 11px; font-weight: 500; color: var(--fz-mudo); }
    .fz-ases-pago { padding-top: 12px; border-top: 1px dashed var(--fz-linea); }
    .fz-ases-pago-txt { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 7px; font-size: 12.5px; color: var(--fz-suave); }
    .fz-ases-pago-txt b { color: var(--fz-tinta); }
    .fz-ases-pie { display: flex; align-items: center; justify-content: space-between; gap: 8px; margin-top: 8px; }
    .fz-ases.sin-ases { background: var(--fz-fondo-suave); box-shadow: none; }
    .fz-resumen-ases { display: flex; flex-wrap: wrap; gap: 8px 20px; margin: -4px 0 14px; font-size: 13px; color: var(--fz-suave); }
    .fz-resumen-ases b { color: var(--fz-tinta); }

    /* Pérdidas y riesgos */
    .fz-doble { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }
    .fz-doble h3 { margin: 0 0 4px; font-size: 12px; font-weight: 800; letter-spacing: .05em; text-transform: uppercase; }
    .fz-doble .perdido h3 { color: var(--fz-rojo); }
    .fz-doble .riesgo h3 { color: var(--fz-ambar); }
    .fz-cuadro-caja { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 18px; }

    /* Estados, chips y botones */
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
    .fz-btn { display: inline-flex; align-items: center; justify-content: center; gap: 6px; height: 32px; padding: 0 12px; border: 1px solid #cbd5e1; border-radius: 9px; background: #fff; font-size: 12.5px; font-weight: 600; color: #0f172a; white-space: nowrap; cursor: pointer; transition: border-color .15s, background .15s; }
    .fz-btn:hover { border-color: #64748b; }
    .fz-btn.primario { border-color: #2563eb; background: #2563eb; color: #fff; }
    .fz-btn.primario:hover { background: #1d4ed8; }
    .fz-btn.peligro { border-color: #fecaca; color: #b91c1c; }
    .fz-btn.grande { height: 38px; padding: 0 16px; font-size: 13.5px; }
    .fz-fila-anulada td { color: #94a3b8; text-decoration: line-through; }
    .fz-fila-anulada td .fz-estado, .fz-fila-anulada td .fz-acciones { text-decoration: none; }
    .fz-sec-acciones { display: flex; flex-wrap: wrap; gap: 8px; }

    /* Gastos: resumen con icono, medidor de los fijos y filas con su estado a la vista */
    .fz-minis { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 14px; margin-top: 16px; }
    .fz-mini { display: flex; align-items: flex-start; gap: 13px; padding: 16px; border: 1px solid var(--fz-linea); border-radius: 16px; background: linear-gradient(180deg, var(--fz-tinte, #f8fafc) 0%, var(--fz-card) 70%); box-shadow: var(--fz-sombra); }
    .fz-mini-icono { display: grid; place-items: center; flex: none; width: 40px; height: 40px; border-radius: 12px; background: var(--fz-fondo); color: var(--fz-acento); }
    .fz-mini-texto { min-width: 0; }
    .fz-mini-label { display: block; font-size: 11.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--fz-suave); }
    .fz-mini-valor { display: block; margin-top: 2px; font-size: 22px; font-weight: 800; line-height: 1.1; letter-spacing: -.02em; color: var(--fz-valor, var(--fz-tinta)); }
    .fz-mini-nota { display: block; margin-top: 3px; font-size: 12px; color: var(--fz-suave); }
    .fz-medidor { margin: 0 0 14px; }
    .fz-medidor-txt { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 4px 12px; margin-bottom: 8px; font-size: 13px; color: var(--fz-suave); }
    .fz-medidor-txt b { color: var(--fz-tinta); }
    .fz-medidor-barra { display: flex; gap: 2px; height: 12px; }
    .fz-medidor-barra > i { display: block; flex: var(--p, 1) 1 0; min-width: 6px; border-radius: 999px; background: var(--c); }
    .fz-medidor-ley { display: flex; flex-wrap: wrap; gap: 6px 16px; margin-top: 9px; font-size: 12px; color: var(--fz-suave); }
    .fz-medidor-ley span { display: inline-flex; align-items: center; gap: 6px; }
    .fz-medidor-ley .fz-punto { margin-top: 0; border-radius: 999px; }
    .fz-estado-ic { display: grid; place-items: center; width: 34px; height: 34px; border-radius: 999px; background: var(--e-bg); color: var(--e-c); }
    .fz-estado-ic .fz-ic { width: 17px; height: 17px; }
    .fz-e-sin_registrar { --e-bg: #fef3c7; --e-c: #b45309; }
    .fz-e-pendiente { --e-bg: #e0f2fe; --e-c: #0369a1; }
    .fz-e-pagado { --e-bg: #dcfce7; --e-c: #15803d; }
    .fz-e-no_aplica { --e-bg: #f1f5f9; --e-c: #64748b; }
    .fz-e-anulado { --e-bg: #f1f5f9; --e-c: #64748b; }
    .fz-tabla-r tr[data-estado=sin_registrar] td:first-child { box-shadow: inset 3px 0 0 #f59e0b; }
    .fz-tabla-r tr[data-estado=pendiente] td:first-child { box-shadow: inset 3px 0 0 #0ea5e9; }
    .fz-tabla-r tr[data-estado=pagado] td:first-child { box-shadow: inset 3px 0 0 #16a34a; }
    .fz-tabla-r tr[data-perdida] td:first-child { box-shadow: inset 3px 0 0 #f87171; }
    .fz-celda-nombre { display: flex; align-items: center; gap: 12px; }
    .fz-celda-nombre > div { min-width: 0; }
    .fz-uso { min-width: 150px; }
    .fz-vacio-ilu { display: grid; justify-items: center; gap: 10px; padding: 26px 14px; text-align: center; font-size: 13px; color: var(--fz-suave); }
    .fz-vacio-ilu .fz-vacio-icono { display: grid; place-items: center; width: 54px; height: 54px; border-radius: 18px; background: var(--fz-azul-t); color: var(--fz-azul); }
    .fz-vacio-ilu .fz-vacio-icono .fz-ic { width: 26px; height: 26px; }
    .fz-vacio-ilu p { max-width: 52ch; margin: 0; }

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
    .fz-pasos { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; margin-top: 16px; }
    .fz-paso { position: relative; display: flex; flex-direction: column; gap: 6px; padding: 18px; border: 1px solid var(--fz-linea); border-radius: 16px; background: linear-gradient(180deg, var(--fz-tinte, #f8fafc) 0%, var(--fz-card) 62%); box-shadow: var(--fz-sombra); color: inherit; transition: transform .15s, border-color .15s; }
    .fz-paso:hover { transform: translateY(-2px); border-color: var(--fz-acento); }
    .fz-paso-cab { display: flex; align-items: center; gap: 10px; }
    .fz-paso-num { display: grid; place-items: center; flex: none; width: 34px; height: 34px; border-radius: 999px; background: var(--fz-acento); font-size: 15px; font-weight: 800; color: #fff; }
    .dark .fz-paso-num { color: #0f172a; }
    .fz-paso-etiqueta { font-size: 11.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--fz-suave); }
    .fz-paso-titulo { margin: 4px 0 0; font-size: 15.5px; font-weight: 800; letter-spacing: -.01em; color: var(--fz-tinta); }
    .fz-paso-texto { margin: 0; font-size: 12.5px; line-height: 1.45; color: var(--fz-suave); }
    .fz-paso-estado { display: inline-flex; align-items: center; gap: 6px; align-self: flex-start; margin-top: auto; padding: 4px 11px; border-radius: 999px; font-size: 12px; font-weight: 700; }
    .fz-paso-estado .fz-ic { width: 14px; height: 14px; }
    .fz-paso-estado.ok { background: var(--fz-verde-t); color: var(--fz-verde-x); }
    .fz-paso-estado.falta { background: var(--fz-ambar-t); color: var(--fz-ambar-x); }
    .fz-paso-estado.info { background: var(--fz-azul-t); color: var(--fz-azul); }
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

    /* Ficha de la asesora: «Pago a la asesora» */
    .fz-ficha { margin-top: 22px; }
    .fz-ficha-cab { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px 16px; margin-bottom: 14px; }
    .fz-h2 { margin: 0; font-size: 18px; font-weight: 800; line-height: 1.2; letter-spacing: -.015em; color: var(--fz-tinta); }
    .fz-cab-icono.fz-cab-icono-s { width: 40px; height: 40px; border-radius: 12px; }
    .fz-cab-icono.fz-cab-icono-s .fz-ic { width: 21px; height: 21px; }
    .fz-esquema { display: flex; align-items: center; gap: 12px; padding: 12px 14px; border: 1px solid var(--fz-violeta-b); border-radius: 14px; background: var(--fz-tinte); }
    .fz-esquema-ic { display: grid; place-items: center; flex: none; width: 38px; height: 38px; border-radius: 12px; background: var(--fz-fondo); color: var(--fz-acento); }
    .fz-esquema-ic .fz-ic { width: 20px; height: 20px; }
    .fz-esquema b { display: block; }
    .fz-esquema small { display: block; margin-top: 2px; font-size: 12px; color: var(--fz-suave); }
    .fz-tile small { display: block; margin-top: 2px; font-size: 11.5px; color: var(--fz-suave); }
    .fz-lista { display: grid; gap: 0; margin: 0; }
    .fz-lista > div { display: flex; justify-content: space-between; gap: 12px; padding: 8px 0; border-bottom: 1px solid var(--fz-linea-suave, #f1f5f9); font-size: 13px; }
    .fz-lista > div:last-child { border-bottom: 0; }
    .fz-lista dt { color: var(--fz-suave, #64748b); }
    .fz-lista dd { margin: 0; font-weight: 600; text-align: right; }
    .fz-lista > div.total { margin-top: 4px; padding: 10px 0 4px; border-top: 1px solid var(--fz-linea, #e2e8f0); border-bottom: 0; font-size: 14px; }
    .fz-lista > div.total dd { font-size: 16px; }
    .fz-saldo { margin-top: 12px; padding: 12px 14px; border-radius: 12px; background: #eff6ff; }
    .fz-saldo.cero { background: #f0fdf4; }
    .fz-saldo.negativo { background: #fef2f2; }
    .fz-saldo p { font-size: 12px; font-weight: 600; letter-spacing: .03em; text-transform: uppercase; color: #475569; }
    .fz-saldo b { display: block; margin-top: 2px; font-size: 24px; font-weight: 800; color: #0f172a; }
    .fz-detalles summary { cursor: pointer; font-size: 13px; font-weight: 600; color: #2563eb; }
    .fz-cuenta-tiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 10px; }
    .fz-tile { padding: 12px 14px; border: 1px solid var(--tb, var(--fz-linea)); border-radius: 14px; background: var(--tt, var(--fz-fondo-suave)); }
    .fz-tile span { display: block; font-size: 11.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--fz-suave); }
    .fz-tile b { display: block; margin-top: 3px; font-size: 19px; font-weight: 800; letter-spacing: -.02em; color: var(--tv, var(--fz-tinta)); }
    .fz-tile.debe { --tt: var(--fz-azul-t); --tb: var(--fz-azul-b); --tv: var(--fz-azul); }
    .fz-tile.pagado { --tt: var(--fz-verde-t); --tb: var(--fz-verde-b); --tv: var(--fz-verde); }
    .fz-tile.saldo { --tt: var(--fz-ambar-t); --tb: var(--fz-ambar-b); --tv: var(--fz-ambar-v); }
    .fz-tile.saldo.cero { --tt: var(--fz-verde-t); --tb: var(--fz-verde-b); --tv: var(--fz-verde); }
    .fz-tile.saldo.negativo { --tt: var(--fz-rojo-t); --tb: var(--fz-rojo-b); --tv: var(--fz-rojo); }
    .fz-avance { margin: 12px 0 4px; }
    .fz-avance-txt { display: flex; justify-content: space-between; gap: 8px; margin-bottom: 6px; font-size: 12.5px; color: var(--fz-suave); }
    .fz-avance-txt b { color: var(--fz-tinta); }

    /* Las tablas se vuelven tarjetas en el celular: cada fila es una tarjeta y cada dato lleva su rótulo */
    @media (max-width: 720px) {
        .fz-tabla-r thead { display: none; }
        .fz-tabla-r, .fz-tabla-r tbody { display: block; width: 100%; }
        .fz-tabla-r tr { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 2px 14px; margin-bottom: 10px; padding: 12px 14px; border: 1px solid var(--fz-linea); border-radius: 14px; background: var(--fz-card); }
        .fz-tabla-r tr:last-child { margin-bottom: 0; }
        .fz-tabla-r td { display: block; min-width: 0; padding: 4px 0; border: 0; text-align: left !important; white-space: normal !important; }
        .fz-tabla-r td.fz-sin-rotulo, .fz-tabla-r td.fz-celda-acc, .fz-tabla-r td.fz-ancho { grid-column: 1 / -1; }
        .fz-tabla-r td:first-child { box-shadow: none !important; }
        .fz-tabla-r tr[data-estado=sin_registrar] { border-left: 4px solid #f59e0b; }
        .fz-tabla-r tr[data-estado=pendiente] { border-left: 4px solid #0ea5e9; }
        .fz-tabla-r tr[data-estado=pagado] { border-left: 4px solid #16a34a; }
        .fz-tabla-r tr[data-perdida] { border-left: 4px solid #f87171; }
        .fz-tabla-r td[data-label]::before { content: attr(data-label); display: block; font-size: 10.5px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--fz-mudo); }
        .fz-tabla-r td.fz-sin-rotulo::before { display: none; }
        .fz-tabla-r .fz-tipo { max-width: 100%; white-space: normal; }
        .fz-tabla-r td.fz-celda-acc { padding-top: 10px; }
        .fz-tabla-r td.fz-celda-acc .fz-acciones { justify-content: flex-start; }
        .fz-tabla-r .tg-barra { max-width: 100%; }
    }

    @media (max-width: 1180px) {
        .fz-preguntas, .fz-minis { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    }

    @media (max-width: 900px) {
        .fz-pasos { grid-template-columns: minmax(0, 1fr); gap: 10px; }
        /* Las dos columnas del detalle se deshacen y los grupos vuelven al orden natural: entra, sale, se pierde, total (`order`). */
        .fz-det { grid-template-columns: minmax(0, 1fr); }
        .fz-det-col { display: contents; }
        .fz-doble, .fz-cuadro-caja { grid-template-columns: minmax(0, 1fr); }
    }

    /* Sección plegable (solo en celular): casilla oculta + etiqueta. En computador siempre está abierta. */
    .fz-acc-chk { position: absolute; width: 1px; height: 1px; opacity: 0; pointer-events: none; }
    .fz-acc-cab { display: flex; flex: 1 1 220px; align-items: center; justify-content: space-between; gap: 12px; min-width: 0; }
    .fz-acc-cab .tg-sec-titulo, .fz-acc-cab .tg-sec-sub { display: block; }
    .fz-acc-chev, .fz-acc-resumen { display: none; }
    @media (max-width: 900px) {
        .fz-acc-cab { cursor: pointer; }
        .fz-acc-chev { display: grid; place-items: center; flex: none; width: 30px; height: 30px; border-radius: 999px; background: var(--fz-linea-suave); color: var(--fz-suave); transition: transform .2s; }
        .fz-acc-chev .fz-ic { width: 16px; height: 16px; }
        .fz-acc-resumen { display: block; margin-top: 4px; font-size: 12px; font-weight: 700; color: var(--fz-azul); }
        .fz-acc-cuerpo { display: none; margin-top: 10px; }
        .fz-acc-chk:checked ~ .fz-acc-cuerpo { display: block; }
        .fz-acc-chk:checked ~ .fz-acc-top .fz-acc-chev { transform: rotate(180deg); }
        .fz-acc-chk:checked ~ .fz-acc-top .fz-acc-resumen { display: none; }
        .fz-acc-chk:focus-visible ~ .fz-acc-top .fz-acc-cab { outline: 2px solid var(--fz-azul); outline-offset: 4px; border-radius: 10px; }
    }

    /* En computador los grupos y los pendientes no se pliegan: todo está a la vista */
    @media (min-width: 901px) {
        .fz-pend-cuerpo, .fz-grupo-cuerpo { display: block; }
        .fz-pend-chev, .fz-grupo-chev, .fz-pend-ayuda { display: none; }
        .fz-pend-cab, .fz-grupo-cab { cursor: default; }
    }

    @media (max-width: 640px) {
        .fz-h1 { font-size: 20px; }
        .fz-cab-icono { width: 40px; height: 40px; border-radius: 12px; }
        .fz-cab-icono .fz-ic { width: 21px; height: 21px; }
        .fz-tabs { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); width: 100%; }
        .fz-tab { flex-direction: column; gap: 3px; padding: 8px 4px; font-size: 11.5px; line-height: 1.2; text-align: center; white-space: normal; }
        .fz-tab .fz-ic { width: 18px; height: 18px; }
        .fz-mes { width: 100%; }
        .fz-mes-sel { flex: 1; }
        .fz-mes-sel select { width: 100%; }
        .fz-hero { padding: 16px 16px 16px; border-radius: 18px; }
        .fz-hero-top { gap: 12px; }
        .fz-hero-icono { width: 40px; height: 40px; border-radius: 12px; }
        .fz-hero-icono .fz-ic { width: 22px; height: 22px; }
        .fz-hero-titulo { font-size: 19px; }
        .fz-hero-sub { font-size: 12.5px; }
        .fz-flujo { height: 14px; }
        .fz-flujo-leyenda { grid-template-columns: minmax(0, 1fr); gap: 6px; }
        .fz-flujo-leyenda li:nth-child(n+6) { display: none; }
        .fz-ley-chk:checked ~ .fz-flujo-leyenda li { display: flex; }
        .fz-ley-mas { display: inline-flex; align-items: center; gap: 6px; margin-top: 10px; font-size: 12.5px; font-weight: 700; color: var(--fz-azul); cursor: pointer; }
        .fz-ley-mas .fz-ic { width: 15px; height: 15px; }
        .fz-ley-chk:checked ~ .fz-ley-mas { display: none; }
        .fz-preguntas, .fz-minis { gap: 10px; }
        .fz-pregunta { padding: 14px; }
        .fz-pregunta-cab { font-size: 13px; }
        .fz-pregunta-icono { width: 30px; height: 30px; border-radius: 10px; }
        .fz-pregunta-icono .fz-ic { width: 16px; height: 16px; }
        .fz-pregunta-valor { margin-top: 10px; font-size: 20px; }
        .fz-pregunta-nota { font-size: 12px; }
        .fz-pregunta-pie { flex-direction: column; align-items: flex-start; gap: 2px; }
        .fz-mini { padding: 12px; gap: 10px; }
        .fz-mini-icono { width: 34px; height: 34px; border-radius: 10px; }
        .fz-mini-valor { font-size: 17px; }
        .fz-fila { padding: 10px 0; }
        .fz-asesoras { grid-template-columns: minmax(0, 1fr); }
        .fz-paso { padding: 14px; gap: 4px; }
        .fz-paso-num { width: 30px; height: 30px; font-size: 14px; }
        .fz-paso-titulo { margin-top: 2px; font-size: 15px; }
        .fz-cuenta-tiles { grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .fz-tile.saldo { grid-column: 1 / -1; }
        .fz-total { padding: 14px; }
        .fz-total-valor { font-size: 19px; }
        .fz-form .fz-2, .fz-form .fz-3, .fz-opciones { grid-template-columns: minmax(0, 1fr); }
        .fz-aviso { flex-wrap: wrap; }
        .fz-aviso a { flex-basis: 100%; margin-left: 25px; }
        .fz-datos { gap: 8px; }
        .fz-dato { padding: 10px; }
        .fz-pend-fila { flex-wrap: wrap; }
        .fz-pend-fila > span { flex-basis: calc(100% - 34px); }
        .fz-pend-resolver { margin-left: 30px; }
    }

    /* Modo oscuro: lo nuevo usa variables; aquí solo lo que sigue con colores propios */
    .dark .fz-tabs { background: #1f2937; }
    .dark .fz-tab { color: #94a3b8; }
    .dark .fz-tab:hover { color: #e5e7eb; }
    .dark .fz-tab.is-on { background: #111827; color: #93c5fd; box-shadow: none; }
    .dark .fz-mes > a { color: #cbd5e1; }
    .dark .fz-btn, .dark .fz-campo input, .dark .fz-campo select, .dark .fz-campo textarea { border-color: #1f2937; background: #111827; color: #e5e7eb; }
    .dark .fz-btn.primario { border-color: #2563eb; background: #2563eb; color: #fff; }
    .dark .fz-btn.peligro { border-color: #7f1d1d; color: #fca5a5; }
    .dark .fz-dato b, .dark .fz-saldo b, .dark .fz-form { color: #e5e7eb; }
    .dark .fz-aviso, .dark .fz-saldo, .dark .fz-grupo-pago, .dark .fz-opcion:has(input:checked) { border-color: #1f2937; background: #1f2937; color: #cbd5e1; }
    .dark .fz-aviso.error { border-color: #991b1b; background: #450a0a; color: #fecaca; }
    .dark .fz-aviso.alerta { border-color: #92400e; background: #422006; color: #fde68a; }
    .dark .fz-aviso a { color: #93c5fd; }
    .dark .fz-caja-info { background: #172554; color: #bfdbfe; }
    .dark .fz-campo label, .dark .fz-campo .fz-etiqueta { color: #cbd5e1; }
    .dark .fz-lista > div { border-color: #1f2937; }
    .dark .fz-lector .fz-lector-adjuntar { color: #e5e7eb; }
    .dark .fz-lector-pdf { border-color: #1f2937; background: #111827; color: #9ca3af; }
    .dark .fz-campo.fz-leido input:not([type=hidden]):not([type=file]):not([type=checkbox]), .dark .fz-campo.fz-leido select { background-color: rgba(22, 163, 74, .14); }
    .dark .fz-campo.fz-revisar input:not([type=hidden]):not([type=file]):not([type=checkbox]), .dark .fz-campo.fz-revisar select { background-color: rgba(217, 119, 6, .14); }
    .dark .fz-leido > .fz-lector-nota, .dark .fz-lector-ok { color: #4ade80; }
    .dark .fz-revisar > .fz-lector-nota, .dark .fz-lector-adv { color: #fbbf24; }
    .dark .fz-estado.sin_registrar, .dark .fz-estado.estimado { background: rgba(217, 119, 6, .2); color: #fcd34d; }
    .dark .fz-estado.pendiente { background: rgba(14, 165, 233, .2); color: #7dd3fc; }
    .dark .fz-estado.pagado, .dark .fz-estado.registrado, .dark .fz-estado.vigente { background: rgba(22, 163, 74, .2); color: #86efac; }
    .dark .fz-estado.anulado, .dark .fz-estado.no_aplica, .dark .fz-estado.reemplazada { background: #1f2937; color: #94a3b8; }
    .dark .fz-estado.parcial { background: rgba(220, 38, 38, .2); color: #fca5a5; }
    .dark .fz-tipo { background: #1f2937; color: #cbd5e1; }
    .dark .fz-tipo.perdida { background: rgba(220, 38, 38, .2); color: #fca5a5; }
    .dark .fz-tipo.caja { background: rgba(124, 58, 237, .22); color: #c4b5fd; }
    .dark .fz-e-sin_registrar { --e-bg: rgba(217, 119, 6, .2); --e-c: #fcd34d; }
    .dark .fz-e-pendiente { --e-bg: rgba(14, 165, 233, .2); --e-c: #7dd3fc; }
    .dark .fz-e-pagado { --e-bg: rgba(22, 163, 74, .2); --e-c: #86efac; }
    .dark .fz-e-no_aplica, .dark .fz-e-anulado { --e-bg: #1f2937; --e-c: #94a3b8; }
    .dark .fz-pend-resolver { border-color: #b45309; }
    .dark .fz-ases-datos dd, .dark .fz-ases-nombre { color: #e5e7eb; }
</style>
