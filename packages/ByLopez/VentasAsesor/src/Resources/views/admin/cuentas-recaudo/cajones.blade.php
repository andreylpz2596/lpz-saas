{{--
    Doc. 38: cajones del tablero (una sola instancia). Los botones del HTML de servidor (`data-cr-nueva`, `data-cr-editar`,
    `data-cr-sin-identificar`) se atienden por delegación. El servidor valida todo otra vez (CuentasRecaudoService).
--}}
@php
    $catalogoJson = $catalogo->map(fn ($c) => $c->only(['id', 'tipo', 'banco', 'tipo_cuenta', 'numero', 'titular', 'alias', 'dueno_tipo', 'taller_id', 'cortador_id', 'dueno_nombre', 'mostrar_a_clientes', 'orden', 'activa']))->values();
    $activasJson = $cuentasActivas->map(fn ($c) => ['id' => $c->id, 'etiqueta' => $c->alias.' · '.$c->numeroEnmascarado()])->values();
    $sinJson = collect($sinIdentificar)->map(fn ($p) => $p + [
        'monto_texto' => \ByLopez\Logistica\Support\Moneda::formatear((float) $p['monto']),
        'fecha_texto' => \Carbon\Carbon::parse($p['fecha'])->format('d/m/Y'),
        'url' => route('admin.ventas_asesor.cartera.index', ['pago' => $p['id']]),
        'pedidos_texto' => collect($p['pedidos'])->map(fn ($o) => '#'.$o['numero'])->implode(', '),
    ])->values();
@endphp

<v-cuentas-recaudo
    url-guardar="{{ route('admin.ventas_asesor.cuentas_recaudo.store') }}"
    url-actualizar="{{ route('admin.ventas_asesor.cuentas_recaudo.update', ['cuenta' => '__ID__']) }}"
    url-estado="{{ route('admin.ventas_asesor.cuentas_recaudo.estado', ['cuenta' => '__ID__']) }}"
    url-asignar="{{ route('admin.ventas_asesor.cuentas_recaudo.asignar', ['pago' => '__ID__']) }}"
    :puede-gestionar="{{ $puedeGestionar ? 'true' : 'false' }}"
    :catalogo='@json($catalogoJson)'
    :activas='@json($activasJson)'
    :sin-identificar='@json($sinJson)'
    :talleres='@json($talleres)'
    :cortadores='@json($cortadores)'
    :textos='@json(trans('ventasasesor::cuentas.form'))'
></v-cuentas-recaudo>

@pushOnce('scripts')
    <script type="text/x-template" id="v-cuentas-recaudo-template">
        <div>
            {{-- Crear / editar cuenta --}}
            <x-admin::drawer ref="cajonCuenta" width="min(540px, 100vw)">
                <x-slot:header>
                    <p class="text-lg font-bold text-gray-800 dark:text-white">@{{ form.id ? textos['titulo-editar'] : textos['titulo-nueva'] }}</p>
                </x-slot>

                <x-slot:content>
                    <div class="cr-campos text-sm" data-cr-form>
                        {{-- 1. Tipo --}}
                        <div>
                            <p class="mb-2 font-semibold text-gray-700 dark:text-gray-200">@{{ textos['paso-tipo'] }}</p>
                            <div class="cr-opciones">
                                <button v-for="(etiqueta, valor) in textos.tipos" :key="valor" type="button" class="cr-opcion" :class="{ 'is-active': form.tipo === valor }" @click="form.tipo = valor">@{{ etiqueta }}</button>
                            </div>
                            <p v-if="errores.tipo" class="cr-error">@{{ errores.tipo }}</p>
                        </div>

                        {{-- 2. Datos de la cuenta --}}
                        <div v-if="form.tipo === 'banco' || form.tipo === 'llave'" class="cr-dos">
                            <div>
                                <label class="text-gray-600 dark:text-gray-300">@{{ textos.banco }}<span v-if="form.tipo === 'banco'"> *</span></label>
                                <input type="text" maxlength="60" class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.banco" :placeholder="textos['banco-ejemplo']">
                                <p v-if="errores.banco" class="cr-error">@{{ errores.banco }}</p>
                            </div>
                            <div v-if="form.tipo === 'banco'">
                                <label class="text-gray-600 dark:text-gray-300">@{{ textos['tipo-cuenta'] }}</label>
                                <select class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.tipo_cuenta">
                                    <option value="">—</option>
                                    <option value="ahorros">@{{ textos.ahorros }}</option>
                                    <option value="corriente">@{{ textos.corriente }}</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="text-gray-600 dark:text-gray-300">@{{ form.tipo === 'llave' ? textos.llave : textos.numero }} *</label>
                            <input type="text" maxlength="80" inputmode="text" class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.numero" data-cr-campo="numero">
                            <p class="cr-ayuda">@{{ textos['numero-ayuda'] }}</p>
                            <p v-if="errores.numero" class="cr-error">@{{ errores.numero }}</p>
                        </div>

                        <div class="cr-dos">
                            <div>
                                <label class="text-gray-600 dark:text-gray-300">@{{ textos.titular }}</label>
                                <input type="text" maxlength="120" class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.titular">
                                <p class="cr-ayuda">@{{ textos['titular-ayuda'] }}</p>
                            </div>
                            <div>
                                <label class="text-gray-600 dark:text-gray-300">@{{ textos.alias }} *</label>
                                <input type="text" maxlength="80" class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.alias" :placeholder="textos['alias-ejemplo']" data-cr-campo="alias">
                                <p v-if="errores.alias" class="cr-error">@{{ errores.alias }}</p>
                            </div>
                        </div>

                        {{-- 3. Dueño --}}
                        <div>
                            <p class="mb-2 font-semibold text-gray-700 dark:text-gray-200">@{{ textos['paso-dueno'] }}</p>
                            <div class="cr-opciones">
                                <button v-for="(etiqueta, valor) in textos.duenos" :key="valor" type="button" class="cr-opcion" :class="{ 'is-active': form.dueno_tipo === valor }" @click="form.dueno_tipo = valor">@{{ etiqueta }}</button>
                            </div>
                        </div>

                        <div v-if="form.dueno_tipo === 'taller'">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.taller }} *</label>
                            <select class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.taller_id">
                                <option value="">—</option>
                                <option v-for="(nombre, id) in talleres" :key="id" :value="id">@{{ nombre }}</option>
                            </select>
                            <p v-if="errores.taller_id" class="cr-error">@{{ errores.taller_id }}</p>
                        </div>

                        <div v-if="form.dueno_tipo === 'cortador'">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.cortador }} *</label>
                            <select class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.cortador_id">
                                <option value="">—</option>
                                <option v-for="(nombre, id) in cortadores" :key="id" :value="id">@{{ nombre }}</option>
                            </select>
                            <p v-if="errores.cortador_id" class="cr-error">@{{ errores.cortador_id }}</p>
                        </div>

                        <div v-if="form.dueno_tipo === 'tercero'">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos['dueno-nombre'] }} *</label>
                            <input type="text" maxlength="120" class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.dueno_nombre">
                            <p v-if="errores.dueno_nombre" class="cr-error">@{{ errores.dueno_nombre }}</p>
                        </div>

                        {{-- 4. Mostrar a clientes: SOLO cuentas de ByLopez --}}
                        <label v-if="form.dueno_tipo === 'bylopez'" class="cr-mostrar" data-cr-mostrar>
                            <input type="checkbox" class="mt-1" v-model="form.mostrar_a_clientes">
                            <span>
                                <span class="font-semibold text-gray-800 dark:text-white">@{{ textos.mostrar }}</span>
                                <span class="cr-ayuda block">@{{ textos['mostrar-ayuda'] }}</span>
                            </span>
                        </label>
                        <p v-else class="cr-ayuda">@{{ textos['mostrar-no'] }}</p>

                        <div v-if="form.dueno_tipo === 'bylopez' && form.mostrar_a_clientes" style="max-width: 160px">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.orden }}</label>
                            <input type="number" min="0" max="999" class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="form.orden">
                        </div>

                        <p v-if="error" class="cr-error" data-cr-error>@{{ error }}</p>
                    </div>
                </x-slot>

                <x-slot:footer>
                    <div class="flex w-full flex-wrap items-center justify-between gap-2 p-3">
                        <button v-if="form.id" type="button" class="transparent-button" :disabled="enviando" @click="cambiarEstado">
                            @{{ form.activa ? textos.inactivar : textos.activar }}
                        </button>
                        <span v-else></span>
                        <div class="flex gap-2">
                            <button type="button" class="transparent-button" :disabled="enviando" @click="$refs.cajonCuenta.close()">@{{ textos.cancelar }}</button>
                            <button type="button" class="primary-button" :disabled="enviando" @click="guardar" data-cr-guardar>@{{ enviando ? textos.guardando : textos.guardar }}</button>
                        </div>
                    </div>
                </x-slot>
            </x-admin::drawer>

            {{-- Pagos sin identificar --}}
            <x-admin::drawer ref="cajonSin" width="min(560px, 100vw)">
                <x-slot:header>
                    <p class="text-lg font-bold text-gray-800 dark:text-white">@{{ textos['sin-titulo'] }}</p>
                </x-slot>

                <x-slot:content>
                    <div class="grid gap-3 text-sm" data-cr-sin-lista>
                        <p class="text-gray-600 dark:text-gray-300">@{{ textos['sin-texto'] }}</p>
                        <p v-if="! pendientesSin.length" class="va-sub">@{{ textos['sin-vacio'] }}</p>
                        <div v-for="p in pendientesSin" :key="p.id" class="cr-sin" :data-cr-pago="p.id">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div class="min-w-0">
                                    <a :href="p.url" class="font-semibold text-blue-600 hover:underline">@{{ textos.pago }} #@{{ p.id }}</a>
                                    <p class="va-sub">@{{ p.fecha_texto }} · @{{ p.cliente || '—' }}<span v-if="p.pedidos_texto"> · @{{ p.pedidos_texto }}</span></p>
                                </div>
                                <span class="va-money va-money--strong">@{{ p.monto_texto }}</span>
                            </div>
                            <p class="text-amber-700 dark:text-amber-300">@{{ p.motivo }}</p>
                            <div v-if="puedeGestionar" class="cr-sin__fila">
                                <select class="rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" v-model="eleccion[p.id]">
                                    <option :value="undefined">@{{ textos['elige-cuenta'] }}</option>
                                    <option v-for="c in activas" :key="c.id" :value="c.id">@{{ c.etiqueta }}</option>
                                </select>
                                <button type="button" class="primary-button" :disabled="! eleccion[p.id] || enviando" @click="asignar(p)">@{{ textos.asignar }}</button>
                            </div>
                            <p v-if="erroresSin[p.id]" class="cr-error">@{{ erroresSin[p.id] }}</p>
                        </div>
                    </div>
                </x-slot>
            </x-admin::drawer>
        </div>
    </script>

    <script type="module">
        app.component('v-cuentas-recaudo', {
            template: '#v-cuentas-recaudo-template',

            props: ['urlGuardar', 'urlActualizar', 'urlEstado', 'urlAsignar', 'puedeGestionar', 'catalogo', 'activas', 'sinIdentificar', 'talleres', 'cortadores', 'textos'],

            data() {
                return { form: this.vacio(), errores: {}, error: null, enviando: false, eleccion: {}, erroresSin: {}, asignados: [] };
            },

            computed: {
                pendientesSin() {
                    return this.sinIdentificar.filter((p) => ! this.asignados.includes(p.id));
                },
            },

            mounted() {
                this.alClic = (e) => {
                    if (e.target.closest('[data-cr-nueva]')) {
                        this.abrir(null);
                    } else if (e.target.closest('[data-cr-editar]')) {
                        this.abrir(Number(e.target.closest('[data-cr-editar]').dataset.crEditar));
                    } else if (e.target.closest('[data-cr-sin-identificar]')) {
                        this.$refs.cajonSin.open();
                    }
                };
                this.alCambiar = (e) => {
                    if (e.target.matches('[data-cr-periodo]')) {
                        document.querySelector('[data-cr-rango]').hidden = e.target.value !== 'rango';
                    }
                };
                document.addEventListener('click', this.alClic);
                document.addEventListener('change', this.alCambiar);
            },

            beforeUnmount() {
                document.removeEventListener('click', this.alClic);
                document.removeEventListener('change', this.alCambiar);
            },

            methods: {
                vacio() {
                    return { id: null, tipo: 'nequi', banco: '', tipo_cuenta: '', numero: '', titular: '', alias: '', dueno_tipo: 'bylopez', taller_id: '', cortador_id: '', dueno_nombre: '', mostrar_a_clientes: false, orden: 0, activa: true };
                },

                abrir(id) {
                    const c = id ? this.catalogo.find((x) => x.id === id) : null;
                    this.form = c ? { ...this.vacio(), ...Object.fromEntries(Object.entries(c).map(([k, v]) => [k, v === null ? '' : v])) } : this.vacio();
                    this.errores = {};
                    this.error = null;
                    this.$refs.cajonCuenta.open();
                },

                fallo(e) {
                    const r = e.response || {};
                    if (r.status === 422 && r.data && r.data.errors) {
                        this.errores = Object.fromEntries(Object.entries(r.data.errors).map(([k, v]) => [k, v[0]]));
                        this.error = this.textos['revisa-campos'];
                    } else {
                        this.error = (r.data && r.data.message) || this.textos['error-general'];
                    }
                },

                guardar() {
                    this.enviando = true;
                    this.errores = {};
                    this.error = null;
                    const datos = { ...this.form, mostrar_a_clientes: this.form.dueno_tipo === 'bylopez' && this.form.mostrar_a_clientes ? 1 : 0 };
                    delete datos.activa;
                    const peticion = this.form.id
                        ? this.$axios.put(this.urlActualizar.replace('__ID__', this.form.id), datos)
                        : this.$axios.post(this.urlGuardar, datos);

                    peticion.then(() => window.location.reload()).catch((e) => { this.fallo(e); this.enviando = false; });
                },

                cambiarEstado() {
                    this.enviando = true;
                    this.$axios.post(this.urlEstado.replace('__ID__', this.form.id), { activa: this.form.activa ? 0 : 1 })
                        .then(() => window.location.reload())
                        .catch((e) => { this.fallo(e); this.enviando = false; });
                },

                asignar(p) {
                    this.enviando = true;
                    this.erroresSin = { ...this.erroresSin, [p.id]: null };
                    this.$axios.post(this.urlAsignar.replace('__ID__', p.id), { cuenta_id: this.eleccion[p.id] })
                        .then(() => {
                            this.asignados.push(p.id);
                            this.$emitter.emit('add-flash', { type: 'success', message: this.textos.asignado });
                            if (! this.pendientesSin.length) {
                                window.location.reload();
                            }
                        })
                        .catch((e) => {
                            const r = e.response || {};
                            this.erroresSin = { ...this.erroresSin, [p.id]: (r.data && r.data.message) || this.textos['error-general'] };
                        })
                        .finally(() => { this.enviando = false; });
                },
            },
        });
    </script>
@endPushOnce
