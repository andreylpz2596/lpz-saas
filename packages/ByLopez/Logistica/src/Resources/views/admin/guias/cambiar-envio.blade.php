{{--
    2026-12-11 VENTANA «Cambiar envío»: cambia quién lleva un pedido ya despachado (otra transportadora u otro domiciliario) y, si
    cambia la CLASE (domicilio local ⇄ envío nacional), el cobro del domicilio en el pedido. Una sola por pantalla.

    Botones con `data-cambiar-envio` y:
      data-url   endpoint de la puerta (GET = contexto, POST = guardar)

    Todo lo decide el servidor (CambiarEnvioService): quién puede, hasta cuándo (antes de la entrega), qué se recalcula. Aquí solo
    se muestra el antes → después para que la asesora vea qué va a pasar. Al terminar recarga la pantalla.
--}}
@include('logistica::admin.guias.agregar')

@pushOnce('styles', 'lag-cambiar-envio')
    <style>
        .lce-boton { display: inline-flex; align-items: center; gap: 6px; padding: 5px 10px; border: 1px solid #cbd5e1; border-radius: 8px; background: #fff; color: #1e293b; font-size: 12px; font-weight: 700; cursor: pointer; white-space: nowrap; }
        .lce-boton:hover { background: #f1f5f9; }
        .dark .lce-boton { background: #111827; border-color: #374151; color: #e5e7eb; }
        .dark .lce-boton:hover { background: #1f2937; }
        .lce-boton:focus-visible { outline: 2px solid #2563eb; outline-offset: 2px; }
        .lce-actual { display: grid; gap: 2px; padding: 10px 12px; border-radius: 10px; background: #f8fafc; font-size: 13px; }
        .dark .lce-actual { background: #1f2937; }
        .lce-paso { margin: 0 0 6px; font-size: 14px; font-weight: 700; }
        .lce-aviso { margin: 8px 0 0; padding: 10px 12px; border-radius: 10px; font-size: 13px; line-height: 1.45; }
        .lce-aviso--cambio { border: 1px solid #f59e0b; background: #fffbeb; color: #78350f; }
        .lce-aviso--igual { background: #f0fdf4; color: #14532d; }
        .lce-aviso--bloqueo { border: 1px solid #e11d48; background: #fff1f2; color: #881337; font-weight: 600; }
        .dark .lce-aviso--cambio { border-color: #b45309; background: #451a03; color: #fef3c7; }
        .dark .lce-aviso--igual { background: #052e16; color: #bbf7d0; }
        .dark .lce-aviso--bloqueo { border-color: #be123c; background: #4c0519; color: #ffe4e6; }
        .lce-cifras { display: grid; gap: 2px; margin-top: 6px; font-variant-numeric: tabular-nums; font-weight: 700; }
    </style>
@endPushOnce

@once
    <v-logistica-cambiar-envio :textos='@json(trans('logistica::app.cambiar-envio'))'></v-logistica-cambiar-envio>
@endonce

@pushOnce('scripts', 'lag-cambiar-envio-js')
    <script type="text/x-template" id="v-logistica-cambiar-envio-template">
        <teleport to="body">
        <div v-if="abierta" class="lag-fondo" data-cambiar-envio-ventana @click.self="cerrar" @keydown.esc="cerrar">
            <div class="lag-caja" role="dialog" aria-modal="true" :aria-label="textos.titulo">
                <div class="lag-cab">
                    <div>
                        <p class="lag-tit">@{{ textos.titulo }}</p>
                        <p v-if="ctx" class="lag-sub">@{{ t(textos.subtitulo, { pedido: ctx.pedido }) }}</p>
                    </div>
                    <button type="button" class="lag-cerrar" :aria-label="textos.cancelar" @click="cerrar">&times;</button>
                </div>

                <div v-if="cargando" class="lag-cuerpo"><p class="lag-ayuda">@{{ textos.cargando }}</p></div>

                <div v-else-if="! ctx" class="lag-cuerpo">
                    <p class="lce-aviso lce-aviso--bloqueo" data-cambiar-envio-error="carga">@{{ error || textos['error-carga'] }}</p>
                </div>

                <template v-else-if="exito">
                    <div class="lag-exito" data-cambiar-envio-exito>
                        <span class="lag-exito-icono">&#10003;</span>
                        <p class="lag-exito-tit">@{{ textos['exito-tit'] }}</p>
                        <p class="lag-exito-msg">@{{ exito }}</p>
                    </div>
                    <div class="lag-pie">
                        <button type="button" class="primary-button" data-cambiar-envio-listo @click="terminar">@{{ textos.listo }}</button>
                    </div>
                </template>

                <template v-else>
                    <div class="lag-cuerpo">
                        <div class="lce-actual">
                            <span class="lag-ayuda" style="margin:0">@{{ textos.actual }}</span>
                            <b>@{{ ctx.actual.transportadora_nombre }} &middot; @{{ ctx.actual.numero_guia || '—' }}</b>
                            <span>@{{ t(textos['total-actual'], { total: precio(ctx.actual.total) }) }}</span>
                        </div>

                        <p v-if="ctx.bloqueo" class="lce-aviso lce-aviso--bloqueo" data-cambiar-envio-bloqueo>
                            @{{ ctx.bloqueo }}
                        </p>

                        <template v-else>
                            <p class="lag-intro">@{{ textos.intro }}</p>

                            {{-- Paso 1: quién lleva el pedido. --}}
                            <div>
                                <p class="lce-paso">@{{ textos['paso-transportadora'] }}</p>
                                <select v-model="codigo" class="lag-input" :class="errores.transportadora ? 'lag-input--error' : ''" data-cambiar-envio-transportadora>
                                    <option value="">@{{ textos['transportadora-ph'] }}</option>
                                    <option v-for="tr in ctx.transportadoras" :key="tr.codigo" :value="tr.codigo">@{{ tr.nombre }}</option>
                                </select>
                                <p v-if="errores.transportadora" class="lag-error" data-cambiar-envio-error="transportadora">@{{ errores.transportadora }}</p>

                                <template v-if="destino">
                                    <p v-if="cambiaTipo && ctx.varias_guias" class="lce-aviso lce-aviso--bloqueo" data-cambiar-envio-varias>@{{ textos['varias-guias'] }}</p>
                                    <div v-else-if="cambiaTipo" class="lce-aviso lce-aviso--cambio" data-cambiar-envio-tipo>
                                        <span v-if="destino.metodo === 'envio_nacional'">@{{ t(textos['tipo-cambia-nacional'], { cobro: precio(ctx.actual.cobro_cliente) }) }}</span>
                                        <span v-else>@{{ textos['tipo-cambia-local'] }}</span>
                                        <div class="lce-cifras">
                                            <span>@{{ t(textos['total-antes-despues'], { antes: precio(ctx.actual.total), despues: precio(totalNuevo) }) }}</span>
                                            <span v-if="ctx.actual.recaudo > 0">@{{ t(textos['recaudo-antes-despues'], { antes: precio(ctx.actual.recaudo), despues: precio(recaudoNuevo) }) }}</span>
                                        </div>
                                    </div>
                                    <p v-else class="lce-aviso lce-aviso--igual">@{{ textos['tipo-igual'] }}</p>
                                </template>
                            </div>

                            {{-- Pasa a domicilio local: el cobro del domicilio al cliente (obligatorio, puede ser 0). --}}
                            <div v-if="destino && cambiaTipo && destino.metodo === 'domicilio_local' && ! ctx.varias_guias">
                                <label class="lag-label" for="lce-cobro">@{{ textos['cobro-cliente'] }} *</label>
                                <input id="lce-cobro" type="text" inputmode="numeric" v-model="cobro" class="lag-input" :class="errores.cobro ? 'lag-input--error' : ''" placeholder="$ 0" data-cambiar-envio-cobro>
                                <p v-if="errores.cobro" class="lag-error" data-cambiar-envio-error="cobro">@{{ errores.cobro }}</p>
                            </div>

                            {{-- Paso 2: guía y flete. --}}
                            <div v-if="destino">
                                <p class="lce-paso">@{{ textos['paso-guia'] }}</p>

                                <p v-if="destino.interna" class="lag-ayuda" data-cambiar-envio-gi>
                                    @{{ ctx.actual.interna ? t(textos['guia-interna'], { numero: ctx.actual.numero_guia }) : textos['guia-interna-nueva'] }}
                                </p>

                                <template v-else>
                                    <label class="lag-check" style="margin-bottom:8px"><input type="checkbox" v-model="pendiente" data-cambiar-envio-pendiente> @{{ textos.pendiente }}</label>
                                    <div v-if="! pendiente">
                                        <label class="lag-label" for="lce-numero">@{{ textos.numero }} *</label>
                                        <input id="lce-numero" type="text" maxlength="100" autocomplete="off" v-model="numero" class="lag-input lag-input--grande" :class="errores.numero ? 'lag-input--error' : ''" :placeholder="textos['numero-ph']" data-cambiar-envio-numero>
                                        <p v-if="errores.numero" class="lag-error" data-cambiar-envio-error="numero">@{{ errores.numero }}</p>
                                    </div>
                                </template>

                                <div style="margin-top:10px">
                                    <label class="lag-label" for="lce-flete">@{{ textos.flete }}@{{ fleteObligatorio ? ' *' : '' }}</label>
                                    <input id="lce-flete" type="text" inputmode="numeric" v-model="flete" class="lag-input" :class="errores.flete ? 'lag-input--error' : ''" placeholder="$ 0" data-cambiar-envio-flete>
                                    <p v-if="errores.flete" class="lag-error" data-cambiar-envio-error="flete">@{{ errores.flete }}</p>
                                    <p v-else-if="destino.metodo === 'domicilio_local' && ctx.zona && destino.tarifa !== null" class="lag-ayuda">@{{ t(textos['flete-ayuda-local'], { zona: ctx.zona.nombre, tarifa: precio(destino.tarifa) }) }}</p>
                                    <p v-else-if="destino.metodo === 'envio_nacional'" class="lag-ayuda">@{{ textos['flete-ayuda-nacional'] }}</p>
                                </div>
                            </div>

                            {{-- Paso 3: motivo (queda en el historial de la guía). --}}
                            <div v-if="destino">
                                <p class="lce-paso">@{{ textos['paso-motivo'] }}</p>
                                <input type="text" maxlength="500" v-model="motivo" class="lag-input" :class="errores.motivo ? 'lag-input--error' : ''" :placeholder="textos['motivo-ph']" data-cambiar-envio-motivo>
                                <p v-if="errores.motivo" class="lag-error" data-cambiar-envio-error="motivo">@{{ errores.motivo }}</p>
                            </div>

                            <p v-if="error" class="lag-error" data-cambiar-envio-error="general">@{{ error }}</p>
                        </template>
                    </div>

                    <div class="lag-pie">
                        <button type="button" class="transparent-button" :disabled="enviando" @click="cerrar">@{{ textos.cancelar }}</button>
                        <button v-if="! ctx.bloqueo" type="button" class="primary-button" :disabled="enviando || ! destino || (cambiaTipo && ctx.varias_guias)" data-cambiar-envio-guardar @click="guardar">
                            @{{ enviando ? textos.guardando : textos.guardar }}
                        </button>
                    </div>
                </template>
            </div>
        </div>
        </teleport>
    </script>

    <script type="module">
        app.component('v-logistica-cambiar-envio', {
            template: '#v-logistica-cambiar-envio-template',

            props: ['textos'],

            data() {
                return { abierta: false, url: null, cargando: false, ctx: null, codigo: '', numero: '', pendiente: false, flete: '', cobro: '', motivo: '', enviando: false, error: null, errores: {}, exito: null };
            },

            computed: {
                destino() {
                    return (this.ctx && this.ctx.transportadoras.find(tr => tr.codigo === this.codigo)) || null;
                },

                cambiaTipo() {
                    return !! this.destino && this.destino.metodo !== this.ctx.actual.metodo;
                },

                // Mismo cálculo que el servidor, solo para mostrar el antes → después.
                cobroNuevo() {
                    if (! this.cambiaTipo) {
                        return this.ctx.actual.cobro_cliente;
                    }

                    return this.destino.metodo === 'envio_nacional' ? 0 : (parseFloat(this.limpiarMonto(this.cobro)) || 0);
                },

                totalNuevo() {
                    return Math.max(0, this.ctx.actual.total - this.ctx.actual.cobro_cliente + this.cobroNuevo);
                },

                recaudoNuevo() {
                    return Math.max(0, this.ctx.actual.recaudo + this.cobroNuevo - this.ctx.actual.cobro_cliente);
                },

                // Lo paga ByLopez (domicilio local) y hay guía: el flete es obligatorio.
                fleteObligatorio() {
                    return !! this.destino && this.destino.metodo === 'domicilio_local' && (this.destino.interna || ! this.pendiente);
                },
            },

            watch: {
                codigo() {
                    this.errores = {};
                    this.error = null;
                    // Si es la misma transportadora, el número actual sirve de punto de partida; si no, se escribe de nuevo.
                    const misma = this.destino && this.destino.codigo === this.ctx.actual.transportadora;
                    this.numero = misma && ! this.ctx.actual.pendiente ? (this.ctx.actual.numero_guia || '') : '';
                    this.pendiente = false;
                    // El flete es de QUIEN lleva el pedido: con otra transportadora no se arrastra el anterior. Se propone la
                    // tarifa del domiciliario en la zona; si no hay, queda vacío para escribirlo.
                    const actual = this.ctx.actual.flete;
                    this.flete = misma && actual !== null
                        ? String(Math.round(actual))
                        : (this.destino && this.destino.metodo === 'domicilio_local' && this.destino.tarifa !== null ? String(Math.round(this.destino.tarifa)) : '');
                },
                numero() { delete this.errores.numero; },
                flete() { delete this.errores.flete; },
                cobro() { delete this.errores.cobro; },
                motivo() { delete this.errores.motivo; },
                pendiente() { delete this.errores.numero; },
            },

            mounted() {
                document.addEventListener('click', (evento) => {
                    const boton = evento.target.closest('[data-cambiar-envio]');

                    if (! boton || ! boton.dataset.url) {
                        return;
                    }

                    evento.preventDefault();
                    this.abrir(boton.dataset.url);
                });
            },

            methods: {
                abrir(url) {
                    Object.assign(this, { url, ctx: null, codigo: '', numero: '', pendiente: false, flete: '', cobro: '', motivo: '', enviando: false, error: null, errores: {}, exito: null });
                    this.abierta = true;
                    this.cargando = true;

                    this.$axios.get(url)
                        .then(r => { this.ctx = r.data; this.flete = r.data.actual.flete !== null ? String(Math.round(r.data.actual.flete)) : ''; })
                        .catch(e => { this.error = ((e.response && e.response.data) || {}).mensaje || null; })
                        .finally(() => { this.cargando = false; });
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

                t(texto, valores) {
                    return Object.keys(valores || {}).reduce((s, k) => s.split(':' + k).join(valores[k]), texto || '');
                },

                precio(v) {
                    return window.ByLopezMoneda ? window.ByLopezMoneda.precio(v) : '$ ' + Math.round(v).toLocaleString('es-CO');
                },

                limpiarMonto(v) {
                    return String(v || '').replace(/[^\d,]/g, '').replace(',', '.');
                },

                validar() {
                    const errores = {};

                    if (! this.destino) {
                        errores.transportadora = this.textos['transportadora-requerida'];
                    } else {
                        if (! this.destino.interna && ! this.pendiente && ! this.numero.trim()) {
                            errores.numero = this.textos['numero-requerido'];
                        }

                        if (this.fleteObligatorio && ! (parseFloat(this.limpiarMonto(this.flete)) > 0)) {
                            errores.flete = this.textos['flete-requerido'];
                        }

                        if (this.cambiaTipo && this.destino.metodo === 'domicilio_local' && this.limpiarMonto(this.cobro) === '') {
                            errores.cobro = this.textos['cobro-requerido'];
                        }
                    }

                    if (! this.motivo.trim()) {
                        errores.motivo = this.textos['motivo-requerido'];
                    }

                    this.errores = errores;

                    return Object.keys(errores).length === 0;
                },

                guardar() {
                    if (this.enviando || ! this.validar()) {
                        return;
                    }

                    this.enviando = true;
                    this.error = null;

                    const datos = {
                        transportadora: this.codigo,
                        guia_pendiente: ! this.destino.interna && this.pendiente ? 1 : 0,
                        numero_guia: this.destino.interna || this.pendiente ? '' : this.numero.trim(),
                        valor_flete: this.limpiarMonto(this.flete),
                        motivo: this.motivo.trim(),
                    };

                    if (this.cambiaTipo && this.destino.metodo === 'domicilio_local') {
                        datos.cobro_cliente = this.limpiarMonto(this.cobro);
                    }

                    this.$axios.post(this.url, datos)
                        .then(r => { this.exito = r.data.mensaje; })
                        .catch(e => this.alFallo(e))
                        .finally(() => { this.enviando = false; });
                },

                alFallo(e) {
                    const d = (e.response && e.response.data) || {};
                    const mensaje = d.mensaje || (d.errors ? Object.values(d.errors)[0][0] : null) || this.textos['error-carga'];
                    const campo = {
                        transportadora_requerida: 'transportadora', transportadora_invalida: 'transportadora',
                        guia_requerida: 'numero', guia_duplicada: 'numero', guia_reservada: 'numero',
                        flete_invalido: 'flete', flete_requerido: 'flete',
                        valor_invalido: 'cobro', motivo_requerido: 'motivo',
                    }[d.codigo] || (d.codigo === 'datos_invalidos' && d.detalles && d.detalles.campo === 'cobro_cliente' ? 'cobro' : null);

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
