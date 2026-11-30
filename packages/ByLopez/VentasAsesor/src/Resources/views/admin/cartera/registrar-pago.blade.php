{{--
    Registrar pago de UN pedido (PAG-C) desde Cartera del cliente. Mismo formulario y mismo endpoint que <v-registrar-pago>
    del detalle del pedido (pedidos/detalle.blade.php); se dejo copia aparte para no chocar con la rama de lectura de comprobantes,
    que modifica el del detalle. Al aprobarse esa rama, unificar ambos en este parcial.

    Dos formas de uso:
      - Con boton propio: <v-pago-pedido-cartera :saldo saldo-formateado url ...>.
      - Un solo formulario para muchos pedidos (Cartera del cliente): <v-pago-pedido-cartera escuchar ...> sin saldo/url; cada fila
        emite `registrar-pago-pedido` con {saldo, saldoFormateado, url, numero} y se abre el mismo modal ya cargado con ese pedido.

    Solo ayuda de interfaz: la autoridad es RegistrarPagoService (alcance, saldo recalculado, idempotencia).
--}}

{{-- Mascara monetaria visual compartida (<v-moneda>): el valor que se envia no cambia. --}}
@include('corteconfeccion::admin.partials.moneda')

@pushOnce('scripts')
    <script type="text/x-template" id="v-pago-pedido-cartera-template">
        <div>
            <button v-if="! escuchar" type="button" class="primary-button" @click="abrir()">
                @{{ textos.bloque.registrar }}
            </button>

            <x-admin::modal ref="modalPago">
                <x-slot:header>
                    <div>
                        <p class="text-lg font-bold text-gray-800 dark:text-white">@{{ textos.modal.titulo }}</p>
                        <p v-if="actual.numero" class="text-sm text-gray-500 dark:text-gray-400" data-pago-pedido>@{{ textos.modal.pedido }} #@{{ actual.numero }}</p>
                    </div>
                </x-slot>

                <x-slot:content>
                    <div class="grid gap-3 text-sm">
                        <p class="rounded-lg bg-gray-100 px-3 py-2 dark:bg-gray-950">
                            @{{ textos.modal['saldo-actual'] }}:
                            <span class="font-bold">@{{ actual.saldoFormateado }}</span>
                        </p>

                        <div v-if="! esCombinado">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.monto }} *</label>
                            {{-- Solo visual: se muestra «$ 51.000» y form.monto sigue siendo el texto crudo de siempre ("51000"). --}}
                            <v-moneda
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                v-model="form.monto"
                                :max-enteros="10"
                            ></v-moneda>
                        </div>

                        <div>
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.medio }} *</label>
                            <select
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                v-model="form.medio_cobro"
                            >
                                <option v-for="m in medios" :key="m.codigo" :value="m.codigo">@{{ m.etiqueta }}</option>
                                <option v-if="puedeCombinar" value="__combinado">@{{ textos.modal.combinado }}</option>
                            </select>
                        </div>

                        <div v-if="esTransferencia">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.plataforma }} *</label>
                            <select
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                v-model="form.plataforma"
                            >
                                <option value="">@{{ textos.modal['plataforma-elegir'] }}</option>
                                <option v-for="p in plataformas" :key="p.codigo" :value="p.codigo">@{{ p.etiqueta }}</option>
                            </select>
                        </div>

                        <div v-if="esCombinado" class="grid gap-3">
                            <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['combinado-ayuda'] }}</p>

                            <div
                                v-for="(parte, i) in partes"
                                :key="i"
                                class="grid gap-2 rounded-lg border p-3 dark:border-gray-800"
                            >
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase text-gray-500">@{{ textos.modal.parte.replace(':n', i + 1) }}</p>
                                    <button v-if="partes.length > 2" type="button" class="text-xs font-semibold text-red-600" @click="quitarParte(i)">@{{ textos.modal['quitar-parte'] }}</button>
                                </div>
                                <select class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="parte.plataforma">
                                    <option value="">@{{ textos.modal['plataforma-elegir'] }}</option>
                                    <option v-for="p in plataformas" :key="p.codigo" :value="p.codigo">@{{ p.etiqueta }}</option>
                                </select>
                                <v-moneda :placeholder="textos.modal.monto" class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="parte.monto" :max-enteros="10"></v-moneda>
                                <input type="text" maxlength="100" :placeholder="textos.modal.referencia" class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="parte.referencia" />
                                <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.comprobante }}</label>
                                <label class="secondary-button relative cursor-pointer">
                                    @{{ textos.modal['comprobante-adjuntar'] }}
                                    <input type="file" :key="clave" :aria-label="textos.modal.comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" class="absolute inset-0 w-full cursor-pointer opacity-0" @change="parte.comprobante = $event.target.files[0] || null" :disabled="enviando" />
                                </label>
                                <p v-if="parte.comprobante" class="break-all text-xs text-gray-500">@{{ parte.comprobante.name }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['comprobante-ayuda'] }}</p>
                            </div>

                            <button v-if="partes.length < 6" type="button" class="secondary-button" @click="agregarParte">@{{ textos.modal['agregar-parte'] }}</button>

                            <div class="rounded-lg bg-gray-100 px-3 py-2 text-xs dark:bg-gray-950">
                                <p>@{{ textos.modal.suma }}: <span class="font-bold">@{{ sumaPartes }}</span></p>
                                <p>@{{ textos.modal.falta }}: <span class="font-bold" :class="faltaPartes < 0 ? 'text-red-600' : ''">@{{ faltaPartes }}</span></p>
                            </div>
                        </div>
                        <div>
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.fecha }} *</label>
                            <input
                                type="date"
                                :max="hoy"
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                v-model="form.fecha_pago"
                            />
                        </div>

                        <div v-if="! esCombinado && politica !== 'no_aplica'">
                            <label class="text-gray-600 dark:text-gray-300">
                                @{{ textos.modal.referencia }}
                                <span v-if="politica === 'requerida' && ! esTransferencia">*</span>
                                <span v-else class="text-xs">(@{{ textos.modal.opcional }})</span>
                            </label>
                            <input
                                type="text"
                                maxlength="100"
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                v-model="form.referencia"
                            />
                        </div>

                        <div v-if="esTransferencia" class="grid gap-2">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.comprobante }}</label>
                                <label class="secondary-button relative cursor-pointer">
                                    @{{ textos.modal['comprobante-adjuntar'] }}
                                    <input type="file" :key="clave" :aria-label="textos.modal.comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" class="absolute inset-0 w-full cursor-pointer opacity-0" @change="comprobante = $event.target.files[0] || null" :disabled="enviando" />
                                </label>
                                <p v-if="comprobante" class="break-all text-xs text-gray-500">@{{ comprobante.name }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['comprobante-ayuda'] }}</p>
                        </div>
                        <div>
                            <label class="text-gray-600 dark:text-gray-300">
                                @{{ textos.modal.observacion }}
                                <span class="text-xs">(@{{ textos.modal.opcional }})</span>
                            </label>
                            <textarea
                                rows="2"
                                maxlength="1000"
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                v-model="form.observacion"
                            ></textarea>
                        </div>

                        <p v-if="error" class="text-sm font-medium text-red-600 dark:text-red-400">@{{ error }}</p>
                    </div>
                </x-slot:content>

                <x-slot:footer>
                    <button type="button" class="transparent-button" :disabled="enviando" @click="$refs.modalPago.close()">
                        @{{ textos.modal.cancelar }}
                    </button>

                    <button type="button" class="primary-button" :disabled="enviando" @click="registrar">
                        @{{ enviando ? textos.modal.registrando : textos.modal.guardar }}
                    </button>
                </x-slot:footer>
            </x-admin::modal>
        </div>
    </script>

    <script type="module">
        app.component('v-pago-pedido-cartera', {
            template: '#v-pago-pedido-cartera-template',

            props: {
                saldo: { type: Number, default: 0 },
                saldoFormateado: { type: String, default: '' },
                url: { type: String, default: '' },
                numero: { type: String, default: '' },
                medios: { type: Array, required: true },
                plataformas: { type: Array, required: true },
                textos: { type: Object, required: true },
                // Sin boton propio: espera el evento `registrar-pago-pedido` de cada fila (un solo modal para toda la lista).
                escuchar: { type: Boolean, default: false },
            },

            data() {
                return {
                    // El pedido que se esta cobrando (de las props o del evento de la fila).
                    actual: { saldo: 0, saldoFormateado: '', url: '', numero: '' },
                    form: {},
                    comprobante: null,
                    partes: [],
                    hoy: new Date(new Date().getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10),
                    // Una clave por intento de registro: un reintento (doble clic, red) la reutiliza y el
                    // servidor no duplica el pago; se renueva al abrir de nuevo.
                    clave: null,
                    enviando: false,
                    error: null,
                };
            },

            mounted() {
                if (this.escuchar) {
                    this.$emitter.on('registrar-pago-pedido', this.abrir);
                }
            },

            beforeUnmount() {
                if (this.escuchar) {
                    this.$emitter.off('registrar-pago-pedido', this.abrir);
                }
            },

            computed: {
                // «Combinado» solo se ofrece si existe el medio transferencia y hay plataformas configuradas.
                puedeCombinar() {
                    return this.medios.some(m => m.plataforma) && this.plataformas.length > 0;
                },

                esCombinado() {
                    return this.form.medio_cobro === '__combinado';
                },

                esTransferencia() {
                    return !! (this.medios.find(m => m.codigo === this.form.medio_cobro) || {}).plataforma;
                },

                sumaPartes() {
                    return this.sumaNumerica().toLocaleString('es-CO', { maximumFractionDigits: 2 });
                },

                faltaPartes() {
                    return Math.round((this.actual.saldo - this.sumaNumerica()) * 100) / 100;
                },

                politica() {
                    return (this.medios.find(m => m.codigo === this.form.medio_cobro) || {}).referencia || 'opcional';
                },
            },

            methods: {
                sumaNumerica() {
                    return this.partes.reduce((t, p) => t + (parseFloat(String(p.monto || '').trim()) || 0), 0);
                },

                agregarParte() {
                    this.partes.push({ plataforma: '', monto: '', referencia: '', comprobante: null });
                },

                quitarParte(i) {
                    this.partes.splice(i, 1);
                },

                abrir(pedido = null) {
                    if (this.enviando) {
                        return;
                    }

                    this.actual = pedido
                        ? { saldo: Number(pedido.saldo) || 0, saldoFormateado: pedido.saldoFormateado || '', url: pedido.url || '', numero: String(pedido.numero || '') }
                        : { saldo: this.saldo, saldoFormateado: this.saldoFormateado, url: this.url, numero: this.numero };

                    this.partes = [{ plataforma: '', monto: '', referencia: '', comprobante: null }, { plataforma: '', monto: '', referencia: '', comprobante: null }];
                    this.comprobante = null;
                    this.form = {
                        // Pago total por defecto (mas rapido); se puede editar para un pago parcial.
                        monto: String(this.actual.saldo),
                        medio_cobro: this.medios.length ? this.medios[0].codigo : '',
                        fecha_pago: this.hoy,
                        plataforma: '',
                        referencia: '',
                        observacion: '',
                    };
                    this.clave = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('pago-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12));
                    this.error = null;
                    this.$refs.modalPago.open();
                },

                // Solo ayudas de interfaz: el servidor valida de nuevo todo con el saldo recalculado.
                validar() {
                    if (this.esCombinado) {
                        if (this.partes.length < 2) {
                            return this.textos.modal['combinado-minimo'];
                        }

                        for (const p of this.partes) {
                            const texto = String(p.monto || '').trim();

                            if (! /^\d{1,10}(\.\d{1,2})?$/.test(texto) || parseFloat(texto) <= 0) {
                                return this.textos.modal['combinado-monto'];
                            }

                            if (! p.plataforma) {
                                return this.textos.modal['plataforma-requerida'];
                            }

                            if (! String(p.referencia || '').trim() && ! p.comprobante) {
                                return this.textos.modal['evidencia-requerida'];
                            }
                        }

                        return this.sumaNumerica() > this.actual.saldo + 0.000001 ? this.textos.modal['combinado-excede'] : null;
                    }

                    if (this.esTransferencia && ! this.form.plataforma) {
                        return this.textos.modal['plataforma-requerida'];
                    }

                    const monto = parseFloat(this.form.monto);

                    if (! /^\d{1,10}(\.\d{1,2})?$/.test(String(this.form.monto).trim()) || monto <= 0) {
                        return this.textos.modal.error;
                    }

                    if (monto > this.actual.saldo) {
                        return this.textos.modal['monto-mayor'];
                    }

                    if (this.esTransferencia && ! String(this.form.referencia || '').trim() && ! this.comprobante) {
                        return this.textos.modal['evidencia-requerida'];
                    }
                    if (! this.esTransferencia && this.politica === 'requerida' && ! String(this.form.referencia || '').trim()) {
                        return this.textos.modal['referencia-requerida'];
                    }

                    return null;
                },

                registrar() {
                    if (this.enviando) {
                        return;
                    }

                    this.error = this.validar();

                    if (this.error) {
                        return;
                    }

                    this.enviando = true;

                    const carga = this.esCombinado
                        ? { partes: this.partes, fecha_pago: this.form.fecha_pago, observacion: this.form.observacion, idempotency_key: this.clave }
                        : { ...this.form, plataforma: this.esTransferencia ? this.form.plataforma : '', idempotency_key: this.clave };

                    const datos = new FormData();
                    Object.entries(carga).forEach(([clave, valor]) => {
                        if (clave === 'partes') {
                            valor.forEach((parte, i) => Object.entries(parte).forEach(([campo, contenido]) => {
                                if (contenido !== null && contenido !== undefined) datos.append('partes[' + i + '][' + campo + ']', contenido);
                            }));
                        } else if (valor !== null && valor !== undefined) datos.append(clave, valor);
                    });
                    if (this.esTransferencia && this.comprobante) datos.append('comprobante', this.comprobante);
                    this.$axios.post(this.actual.url, datos)
                        .then(respuesta => {
                            const r = respuesta.data;
                            const aviso = r.aviso_confirmacion;

                            this.$emitter.emit('add-flash', {
                                type: aviso ? 'warning' : 'success',
                                message: r.duplicado ? this.textos.modal.duplicado
                                    : (aviso ? this.textos.modal['auto-no-confirmado'].replace(':motivo', aviso)
                                    : (r.confirmado ? this.textos.modal['exito-confirmado']
                                    : (r.combinado ? this.textos.modal['exito-combinado'] : this.textos.modal.exito))),
                            });

                            // Las cifras salen del servidor: se recarga en vez de recalcular aqui (con aviso, se deja leer antes).
                            setTimeout(() => window.location.reload(), aviso ? 4000 : 0);
                        })
                        .catch(e => {
                            const datos = (e.response && e.response.data) || {};
                            const primero = datos.errors ? Object.values(datos.errors)[0][0] : null;

                            this.error = datos.mensaje || primero || this.textos.modal.error;
                            this.enviando = false;
                        });
                },
            },
        });
    </script>
@endPushOnce
