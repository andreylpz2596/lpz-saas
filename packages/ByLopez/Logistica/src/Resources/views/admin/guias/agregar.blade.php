{{--
    E4 (2026-12-08) VENTANA «Agregar guia»: el numero que remite la transportadora para un envio que salio con la guia
    PENDIENTE. Una sola por pantalla (Despachos, «Ver envio», Mis ventas / Pedidos y el detalle del pedido).

    Los botones son HTML (o Vue) con `data-agregar-guia` y estos datos; se atienden por delegacion de eventos:
      data-url             endpoint POST (Logistica o la puerta de Ventas Asesor)
      data-pedido          numero visible del pedido (#…)
      data-transportadora  nombre de la transportadora
      data-sin-flete       "1" si salio sin flete: se pide como OBLIGATORIO a quien agrega la guia (asesora incluida)
      data-flete           flete registrado al despachar (solo si quien abre puede ajustarlo)
      data-puede-flete     "1" si puede ajustar el flete (permiso de corregir guias)

    Quien puede y que se escribe lo decide el servidor (AgregarGuiaService). Al terminar recarga la pantalla para que el aviso
    «Guia pendiente» desaparezca en todas partes.
--}}
@pushOnce('styles', 'lag-agregar-guia')
    <style>
        .lag-fondo { position: fixed; inset: 0; z-index: 10050; display: flex; align-items: center; justify-content: center; padding: 16px; background: rgba(15, 23, 42, .55); }
        .lag-caja { width: 100%; max-width: 460px; max-height: calc(100vh - 32px); overflow-y: auto; border-radius: 14px; background: #fff; color: #1f2937; box-shadow: 0 20px 50px rgba(0, 0, 0, .25); }
        .dark .lag-caja { background: #111827; color: #f3f4f6; }
        .lag-cab { display: flex; align-items: flex-start; justify-content: space-between; gap: 12px; padding: 16px 18px 10px; border-bottom: 1px solid #e5e7eb; }
        .dark .lag-cab { border-color: #1f2937; }
        .lag-tit { margin: 0; font-size: 18px; font-weight: 700; }
        .lag-sub { margin: 2px 0 0; font-size: 13px; color: #64748b; }
        .dark .lag-sub { color: #9ca3af; }
        .lag-cerrar { border: 0; background: transparent; font-size: 22px; line-height: 1; color: #64748b; cursor: pointer; padding: 2px 6px; border-radius: 6px; }
        .lag-cerrar:hover { background: #f1f5f9; }
        .dark .lag-cerrar:hover { background: #1f2937; }
        .lag-cuerpo { display: grid; gap: 14px; padding: 16px 18px; }
        .lag-intro { margin: 0; padding: 10px 12px; border-radius: 10px; background: #eff6ff; color: #1e3a8a; font-size: 13px; line-height: 1.45; }
        .dark .lag-intro { background: #172554; color: #dbeafe; }
        .lag-label { display: block; margin: 0 0 4px; font-size: 13px; font-weight: 600; }
        .lag-input { width: 100%; padding: 10px 12px; border: 1px solid #cbd5e1; border-radius: 8px; font-size: 16px; background: #fff; color: #111827; }
        .lag-input--grande { font-size: 20px; font-weight: 700; letter-spacing: .03em; }
        .lag-input:focus { outline: 2px solid #2563eb; outline-offset: 1px; border-color: #2563eb; }
        .lag-input--error { border-color: #e11d48; }
        .dark .lag-input { background: #030712; border-color: #374151; color: #f9fafb; }
        .lag-ayuda { margin: 4px 0 0; font-size: 12px; color: #64748b; }
        .dark .lag-ayuda { color: #9ca3af; }
        .lag-error { display: flex; gap: 6px; align-items: flex-start; margin: 6px 0 0; font-size: 13px; font-weight: 600; color: #be123c; }
        .dark .lag-error { color: #fda4af; }
        .lag-flete { display: grid; gap: 8px; padding: 10px 12px; border: 1px solid #e2e8f0; border-radius: 10px; }
        .dark .lag-flete { border-color: #374151; }
        .lag-par { display: flex; justify-content: space-between; gap: 12px; font-size: 14px; }
        .lag-par b { font-variant-numeric: tabular-nums; }
        .lag-check { display: flex; gap: 8px; align-items: center; font-size: 13px; cursor: pointer; }
        .lag-check input { width: 18px; height: 18px; }
        .lag-pie { display: flex; justify-content: flex-end; gap: 8px; padding: 12px 18px 16px; border-top: 1px solid #e5e7eb; }
        .dark .lag-pie { border-color: #1f2937; }
        .lag-exito { display: grid; justify-items: center; gap: 8px; padding: 28px 18px 8px; text-align: center; }
        .lag-exito-icono { display: flex; align-items: center; justify-content: center; width: 56px; height: 56px; border-radius: 50%; background: #dcfce7; color: #166534; font-size: 30px; font-weight: 700; }
        .dark .lag-exito-icono { background: #052e16; color: #86efac; }
        .lag-exito-tit { margin: 0; font-size: 18px; font-weight: 700; }
        .lag-exito-msg { margin: 0; font-size: 14px; color: #475569; }
        .dark .lag-exito-msg { color: #cbd5e1; }

        /* Aviso «Guia pendiente» en listas y tarjetas (servidor y Vue): amarillo, siempre con texto, nunca solo color. */
        .lag-pendiente { display: grid; gap: 6px; padding: 8px 10px; border: 1px solid #f59e0b; border-radius: 10px; background: #fffbeb; color: #78350f; font-size: 13px; }
        .lag-pendiente--prioritaria { border-color: #e11d48; background: #fff1f2; color: #881337; }
        .dark .lag-pendiente { border-color: #b45309; background: #451a03; color: #fef3c7; }
        .dark .lag-pendiente--prioritaria { border-color: #be123c; background: #4c0519; color: #ffe4e6; }
        .lag-pendiente-fila { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 6px 10px; }
        .lag-pendiente-tit { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-weight: 700; }
        .lag-pendiente-tit::before { content: "!"; display: inline-flex; align-items: center; justify-content: center; width: 18px; height: 18px; border-radius: 50%; background: #d97706; color: #fff; font-size: 12px; font-weight: 800; }
        .lag-pendiente--prioritaria .lag-pendiente-tit::before { background: #e11d48; }
        .dark .lag-pendiente-tit::before { color: #111827; background: #fbbf24; }
        .lag-pendiente-nivel { font-size: 12px; font-weight: 600; opacity: .9; }
        .lag-boton-agregar { display: inline-flex; align-items: center; gap: 6px; padding: 6px 12px; border: 0; border-radius: 8px; background: #d97706; color: #fff; font-size: 13px; font-weight: 700; cursor: pointer; white-space: nowrap; }
        .lag-boton-agregar:hover { background: #b45309; }
        .lag-pendiente--prioritaria .lag-boton-agregar { background: #e11d48; }
        .lag-pendiente--prioritaria .lag-boton-agregar:hover { background: #be123c; }
        .lag-boton-agregar:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }

        /* Indicador de Despachos «Guias pendientes»: es un enlace a la lista; amarillo si hay, rojo si alguna pasa de 48 h. */
        a.lag-kpi-activo, a.lag-kpi-prioritaria { text-decoration: none; }
        .lag-kpi-activo { border-color: #f59e0b !important; background: #fffbeb !important; }
        .lag-kpi-prioritaria { border-color: #e11d48 !important; background: #fff1f2 !important; }
        .dark .lag-kpi-activo { border-color: #b45309 !important; background: #451a03 !important; }
        .dark .lag-kpi-prioritaria { border-color: #be123c !important; background: #4c0519 !important; }
        .lag-kpi-sub { margin: 2px 0 0; font-size: 12px; font-weight: 700; color: #92400e; }
        .lag-kpi-prioritaria .lag-kpi-sub { color: #be123c; }
        .dark .lag-kpi-sub { color: #fcd34d; }
        .dark .lag-kpi-prioritaria .lag-kpi-sub { color: #fda4af; }
    </style>
@endPushOnce

{{-- Una sola ventana por pantalla aunque varias vistas incluyan este parcial (cada una escucharia los mismos clics). --}}
@once
    <v-logistica-agregar-guia :textos='@json(trans('logistica::app.guias.agregar'))'></v-logistica-agregar-guia>
@endonce

@pushOnce('scripts', 'lag-agregar-guia-js')
    <script type="text/x-template" id="v-logistica-agregar-guia-template">
        {{-- Teleport al body: el componente puede quedar dentro de una tabla oculta en movil (o de un contenedor con transform);
             la ventana fija siempre se pinta sobre toda la pantalla. --}}
        <teleport to="body">
        <div v-if="abierta" class="lag-fondo" data-agregar-guia-ventana @click.self="cerrar" @keydown.esc="cerrar">
            <div class="lag-caja" role="dialog" aria-modal="true" :aria-label="textos.titulo">
                <div class="lag-cab">
                    <div>
                        <p class="lag-tit">@{{ textos.titulo }}</p>
                        <p class="lag-sub">@{{ t(textos.subtitulo, { pedido: datos.pedido, transportadora: datos.transportadora }) }}</p>
                    </div>
                    <button type="button" class="lag-cerrar" :aria-label="textos.cancelar" @click="cerrar">&times;</button>
                </div>

                {{-- Exito: que paso y un solo boton para seguir. --}}
                <template v-if="exito">
                    <div class="lag-exito" data-agregar-guia-exito>
                        <span class="lag-exito-icono">&#10003;</span>
                        <p class="lag-exito-tit">@{{ textos['exito-tit'] }}</p>
                        <p class="lag-exito-msg">@{{ exito }}</p>
                    </div>
                    <div class="lag-pie">
                        <button type="button" class="primary-button" data-agregar-guia-listo @click="terminar">@{{ textos.listo }}</button>
                    </div>
                </template>

                <template v-else>
                    <div class="lag-cuerpo">
                        <p class="lag-intro">@{{ textos.intro }}</p>

                        <div>
                            <label class="lag-label" for="lag-numero">@{{ textos.numero }} *</label>
                            <input id="lag-numero" ref="numero" type="text" maxlength="100" autocomplete="off" inputmode="text"
                                   v-model="numero" data-agregar-guia-numero :placeholder="textos['numero-ph']"
                                   class="lag-input lag-input--grande" :class="errores.numero ? 'lag-input--error' : ''" @keydown.enter.prevent="guardar">
                            <p v-if="errores.numero" class="lag-error" data-agregar-guia-error="numero">@{{ errores.numero }}</p>
                        </div>

                        <div>
                            <label class="lag-label" for="lag-pdf">@{{ textos.pdf }}</label>
                            <input id="lag-pdf" ref="pdf" type="file" accept="application/pdf,.pdf" data-agregar-guia-pdf @change="alElegirPdf" class="text-sm">
                            <p class="lag-ayuda">@{{ textos['pdf-ayuda'] }}</p>
                            <p v-if="errores.archivo" class="lag-error" data-agregar-guia-error="archivo">@{{ errores.archivo }}</p>
                        </div>

                        {{-- Salio SIN flete: lo escribe quien agrega la guia (cualquiera, asesora incluida). Obligatorio. --}}
                        <div v-if="datos.sinFlete" data-agregar-guia-flete-requerido>
                            <label class="lag-label" for="lag-flete-req">@{{ textos['flete-requerido-l'] }} *</label>
                            <input id="lag-flete-req" type="text" inputmode="numeric" v-model="flete" data-agregar-guia-flete-nuevo class="lag-input" :class="errores.flete ? 'lag-input--error' : ''" placeholder="$ 0">
                            <p v-if="errores.flete" class="lag-error" data-agregar-guia-error="flete">@{{ errores.flete }}</p>
                            <p v-else class="lag-ayuda">@{{ textos['flete-requerido-ayuda'] }}</p>
                        </div>

                        {{-- Ya tenia flete al despachar: solo quien puede corregir guias lo ve y lo cambia (con motivo). --}}
                        <div v-else-if="datos.puedeFlete" class="lag-flete" data-agregar-guia-flete>
                            <div class="lag-par"><span>@{{ textos.flete }}</span><b>@{{ datos.flete !== null ? precio(datos.flete) : '—' }}</b></div>
                            <label class="lag-check"><input type="checkbox" v-model="cambiarFlete" data-agregar-guia-cambiar-flete> @{{ textos['flete-cambiar'] }}</label>
                            <template v-if="cambiarFlete">
                                <div>
                                    <label class="lag-label" for="lag-flete">@{{ textos['flete-nuevo'] }} *</label>
                                    <input id="lag-flete" type="text" inputmode="numeric" v-model="flete" data-agregar-guia-flete-nuevo class="lag-input" :class="errores.flete ? 'lag-input--error' : ''" placeholder="$ 0">
                                    <p v-if="errores.flete" class="lag-error" data-agregar-guia-error="flete">@{{ errores.flete }}</p>
                                </div>
                                <div>
                                    <label class="lag-label" for="lag-motivo">@{{ textos['flete-motivo'] }} *</label>
                                    <input id="lag-motivo" type="text" maxlength="500" v-model="motivo" data-agregar-guia-motivo class="lag-input" :class="errores.motivo ? 'lag-input--error' : ''" :placeholder="textos['flete-motivo-ph']">
                                    <p v-if="errores.motivo" class="lag-error" data-agregar-guia-error="motivo">@{{ errores.motivo }}</p>
                                </div>
                            </template>
                        </div>

                        <p v-if="error" class="lag-error" data-agregar-guia-error="general">@{{ error }}</p>
                    </div>

                    <div class="lag-pie">
                        <button type="button" class="transparent-button" :disabled="enviando" @click="cerrar">@{{ textos.cancelar }}</button>
                        <button type="button" class="primary-button" :disabled="enviando" data-agregar-guia-guardar @click="guardar">
                            @{{ enviando ? textos.guardando : textos.guardar }}
                        </button>
                    </div>
                </template>
            </div>
        </div>
        </teleport>
    </script>

    <script type="module">
        app.component('v-logistica-agregar-guia', {
            template: '#v-logistica-agregar-guia-template',

            props: ['textos'],

            data() {
                return { abierta: false, datos: {}, numero: '', archivo: null, cambiarFlete: false, flete: '', motivo: '', enviando: false, error: null, errores: {}, exito: null };
            },

            // Al corregir un campo, su aviso se va (no queda un error viejo junto a un dato ya bueno).
            watch: {
                numero() { delete this.errores.numero; this.error = null; },
                flete() { delete this.errores.flete; },
                motivo() { delete this.errores.motivo; },
                cambiarFlete() { delete this.errores.flete; delete this.errores.motivo; },
            },

            mounted() {
                // Delegacion: sirve para botones de servidor y para los que pinta Vue (drawer «Ver envio»).
                document.addEventListener('click', (evento) => {
                    const boton = evento.target.closest('[data-agregar-guia]');

                    if (! boton || ! boton.dataset.url) {
                        return;
                    }

                    evento.preventDefault();
                    this.abrir(boton.dataset);
                });
            },

            methods: {
                abrir(d) {
                    this.datos = {
                        url: d.url,
                        pedido: d.pedido || '',
                        transportadora: d.transportadora || '',
                        flete: d.flete !== undefined && d.flete !== '' ? parseFloat(d.flete) : null,
                        puedeFlete: d.puedeFlete === '1',
                        sinFlete: d.sinFlete === '1',
                    };
                    Object.assign(this, { numero: '', archivo: null, cambiarFlete: false, flete: '', motivo: '', enviando: false, error: null, errores: {}, exito: null });
                    this.abierta = true;
                    this.$nextTick(() => { if (this.$refs.numero) { this.$refs.numero.focus(); } });
                },

                cerrar() {
                    if (! this.enviando) {
                        this.exito ? this.terminar() : (this.abierta = false);
                    }
                },

                terminar() {
                    this.abierta = false;
                    window.location.reload();
                },

                alElegirPdf(e) {
                    this.archivo = (e.target.files && e.target.files[0]) || null;
                    delete this.errores.archivo;
                },

                t(texto, valores) {
                    return Object.keys(valores || {}).reduce((s, k) => s.split(':' + k).join(valores[k]), texto || '');
                },

                precio(v) {
                    return window.ByLopezMoneda ? window.ByLopezMoneda.precio(v) : '$ ' + Math.round(v).toLocaleString('es-CO');
                },

                // Validacion amable antes de ir al servidor (que valida todo otra vez).
                validar() {
                    const errores = {};

                    if (! this.numero.trim()) {
                        errores.numero = this.textos['numero-requerido'];
                    }

                    if (this.datos.sinFlete) {
                        if (! (parseFloat(this.limpiarMonto(this.flete)) > 0)) {
                            errores.flete = this.textos['flete-requerido'];
                        }
                    } else if (this.cambiarFlete) {
                        if (! (parseFloat(this.limpiarMonto(this.flete)) > 0)) {
                            errores.flete = this.textos['flete-nuevo'];
                        }

                        if (! this.motivo.trim()) {
                            errores.motivo = this.textos['flete-motivo-requerido'];
                        }
                    }

                    this.errores = errores;

                    return Object.keys(errores).length === 0;
                },

                limpiarMonto(v) {
                    return String(v || '').replace(/[^\d,]/g, '').replace(',', '.');
                },

                guardar() {
                    if (this.enviando || ! this.validar()) {
                        return;
                    }

                    this.enviando = true;
                    this.error = null;

                    const datos = new FormData();

                    datos.append('numero_guia', this.numero.trim());

                    if (this.archivo) {
                        datos.append('archivo', this.archivo);
                    }

                    if (this.datos.sinFlete) {
                        datos.append('valor_flete', this.limpiarMonto(this.flete));
                    } else if (this.cambiarFlete) {
                        datos.append('valor_flete', this.limpiarMonto(this.flete));
                        datos.append('motivo_flete', this.motivo.trim());
                    }

                    this.$axios.post(this.datos.url, datos)
                        .then(r => { this.exito = r.data.mensaje; })
                        .catch(e => this.alFallo(e))
                        .finally(() => { this.enviando = false; });
                },

                // El mensaje del servidor junto al campo que corresponde; si no hay respuesta, uno de conexion.
                alFallo(e) {
                    const d = (e.response && e.response.data) || {};
                    const mensaje = d.mensaje || (d.errors ? Object.values(d.errors)[0][0] : null) || this.textos['error-red'];
                    const campo = {
                        guia_requerida: 'numero', guia_duplicada: 'numero', guia_reservada: 'numero', datos_invalidos: 'numero', guia_ya_registrada: 'numero',
                        flete_invalido: 'flete', flete_requerido_guia_pendiente: 'flete', motivo_requerido: 'motivo',
                        archivo_invalido: 'archivo', archivo_no_pdf: 'archivo', archivo_muy_grande: 'archivo', archivo_limite_servidor: 'archivo',
                    }[d.codigo];

                    if (campo) {
                        this.errores = { [campo]: mensaje };
                    } else {
                        this.error = mensaje;
                    }
                },
            },
        });
    </script>
@endPushOnce
