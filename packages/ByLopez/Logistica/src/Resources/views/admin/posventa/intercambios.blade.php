@once
    @push('styles')
        @include('logistica::admin.estilos')
        @include('logistica::admin.posventa.estilos')
    @endpush
@endonce

@php
    $t = 'logistica::posventa.intercambio';
    $miles = fn ($n) => number_format((int) $n, 0, ',', '.');
@endphp

<x-admin::layouts>
    <x-slot:title>
        @lang($t.'.titulo')
    </x-slot>

    <div class="lg-page pv-lista" data-vista="intercambios">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h1 class="text-3xl font-bold leading-8 text-gray-900 dark:text-white">@lang('logistica::posventa.titulo')</h1>
                <p class="mt-1 text-sm text-slate-500 dark:text-gray-400">@lang($t.'.subtitulo')</p>
            </div>

            @if ($disponible && $permisos['intercambiar'])
                <button type="button" class="lg-btn lg-btn--ok" style="min-height: 44px; padding: 0 18px; font-size: 14px" data-int-nuevo>@lang($t.'.nuevo')</button>
            @endif
        </div>

        @include('logistica::admin.posventa.pestanas', ['activa' => 'intercambios'])

        @include('logistica::admin.flash')

        @if (! $disponible)
            <p class="pv-aviso error mt-4" data-int="sin-migracion">@lang($t.'.sin_migracion')</p>
        @else
            <p class="pv-aviso info mt-4" data-int="aviso">@lang($t.'.aviso')</p>

            @if ($saldos !== [])
                <section class="mt-4" data-int="saldos">
                    <h2 class="text-sm font-bold uppercase tracking-wide text-slate-500">@lang($t.'.saldos')</h2>
                    <p class="lg-nota-fina mb-2">@lang($t.'.saldos_ayuda')</p>
                    <div class="pv-saldos">
                        @foreach ($saldos as $s)
                            @php($clase = $s['saldo'] > 0 ? 'debe' : ($s['saldo'] < 0 ? 'debemos' : 'paz'))
                            <a href="{{ route('admin.logistica.posventa.intercambios.index', ['tercero' => $s['tercero']]) }}" class="pv-saldo {{ $clase }}" data-saldo="{{ $s['clave'] }}" data-valor="{{ $s['saldo'] }}">
                                <p class="t">{{ $s['tercero'] }}</p>
                                <p class="s">
                                    @if ($s['saldo'] > 0) @lang($t.'.nos_debe', ['n' => $s['saldo']])
                                    @elseif ($s['saldo'] < 0) @lang($t.'.le_debemos', ['n' => -$s['saldo']])
                                    @else @lang($t.'.a_paz')
                                    @endif
                                </p>
                                <p class="lg-sub">@lang($t.'.resumen_saldo', ['s' => $s['salieron'], 'e' => $s['entraron'], 'i' => $s['intercambios']])</p>
                            </a>
                        @endforeach
                    </div>
                </section>
            @endif

            <form method="GET" action="{{ route('admin.logistica.posventa.intercambios.index') }}" class="lg-panel lg-filters--4 mt-4 p-4">
                <div>
                    <label for="int-tercero" class="lg-caption">@lang($t.'.filtro.tercero')</label>
                    <input id="int-tercero" type="search" name="tercero" value="{{ $filtros['tercero'] }}" maxlength="120" class="lg-input" list="int-terceros">
                </div>
                <div>
                    <label for="int-estado" class="lg-caption">@lang($t.'.filtro.estado')</label>
                    <select id="int-estado" name="estado" class="lg-input">
                        <option value="">@lang($t.'.filtro.todos')</option>
                        @foreach (['aplicado', 'anulado'] as $e)
                            <option value="{{ $e }}" @selected($filtros['estado'] === $e)>@lang($t.'.estado.'.$e)</option>
                        @endforeach
                    </select>
                </div>
                <div></div>
                <div class="flex gap-2">
                    <button type="submit" class="lg-btn lg-btn--ok">@lang($t.'.filtro.filtrar')</button>
                    <a href="{{ route('admin.logistica.posventa.intercambios.index') }}" class="lg-btn">@lang($t.'.filtro.limpiar')</a>
                </div>
            </form>

            <datalist id="int-terceros">
                @foreach ($terceros as $nombre)
                    <option value="{{ $nombre }}"></option>
                @endforeach
            </datalist>

            @if ($intercambios->isEmpty())
                <p class="lg-panel mt-4 p-6 text-center text-sm text-slate-500" data-int="vacio">@lang($t.'.vacio')</p>
            @else
                <div class="mt-4" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 12px" data-int="lista">
                    @foreach ($intercambios as $i)
                        @php($anulado = $i->estado === 'anulado')
                        <div class="lg-panel p-4" data-intercambio="{{ $i->id }}" @if ($anulado) style="opacity: .7" @endif>
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <p class="font-bold text-gray-900">#{{ $i->id }} · {{ $i->tercero_nombre }}</p>
                                    <p class="lg-sub">{{ \Illuminate\Support\Carbon::parse($i->fecha)->format('d/m/Y') }} · {{ $i->actor_name_snapshot }}@if ($i->tercero_contacto) · {{ $i->tercero_contacto }}@endif</p>
                                </div>
                                <span class="lg-pill lg-pill--punto lg-pill--{{ $anulado ? 'gris' : 'verde' }}">@lang($t.'.estado.'.$i->estado)</span>
                            </div>

                            <div class="mt-3 pv-dos" style="gap: 8px">
                                @foreach (['sale' => 'salio', 'entra' => 'entro'] as $dir => $col)
                                    <div>
                                        <span class="lg-caption">@lang($t.'.col.'.$col)</span>
                                        <ul class="pv-lineas-mini">
                                            @forelse (collect($i->detalle)->where('direccion', $dir) as $l)
                                                <li><span class="pv-dir {{ $dir }}">{{ $dir === 'sale' ? '−' : '+' }}</span><b>{{ $miles($l['cantidad']) }}</b> · {{ $l['sku'] }}</li>
                                            @empty
                                                <li class="text-slate-400">—</li>
                                            @endforelse
                                        </ul>
                                    </div>
                                @endforeach
                            </div>

                            @if ($i->nota)
                                <p class="lg-sub mt-2">“{{ $i->nota }}”</p>
                            @endif

                            @if ($anulado)
                                <p class="lg-sub mt-2" data-int="anulacion">@lang($t.'.anular.anulado_por', ['quien' => $i->anulada_por_name_snapshot, 'motivo' => $i->motivo_anulacion])</p>
                            @elseif ($permisos['anular'])
                                <div class="mt-3"><button type="button" class="lg-btn lg-btn--no" style="min-height: 40px" data-int-anular="{{ $i->id }}">@lang($t.'.anular.boton')</button></div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <div class="mt-4">{{ $intercambios->links() }}</div>
            @endif
        @endif
    </div>

    @if ($disponible && ($permisos['intercambiar'] || $permisos['anular']))
        <v-intercambio
            url-variantes="{{ route('admin.logistica.posventa.intercambios.variantes') }}"
            url-guardar="{{ route('admin.logistica.posventa.intercambios.guardar') }}"
            url-anular="{{ route('admin.logistica.posventa.intercambios.anular', ['intercambio' => '__ID__']) }}"
            :textos='@json(trans($t))'
            :bodegas='@json($bodegas)'
            :saldos='@json($saldos)'
        ></v-intercambio>

        @pushOnce('scripts')
            <script type="text/x-template" id="v-intercambio-template">
                <div>
                    <x-admin::drawer ref="drawer" width="720px">
                        <x-slot:header>
                            <p class="text-lg font-bold text-gray-900 dark:text-white" data-int="titulo">@{{ modo === 'anular' ? textos.anular.titulo.replace(':id', anularId) : textos.nuevo }}</p>
                        </x-slot:header>

                        <x-slot:content>
                            <div class="pv-pila" data-int="contenido">
                                <template v-if="resultado">
                                    <div class="pv-aviso info" data-int="resultado">@{{ resultado }}</div>
                                    <div class="pv-barra"><span></span><button type="button" class="lg-btn lg-btn--ok" @click="recargar">OK</button></div>
                                </template>

                                {{-- ======================== ANULAR ======================== --}}
                                <template v-else-if="modo === 'anular'">
                                    <p class="pv-aviso">@{{ textos.anular.ayuda }}</p>
                                    <div class="pv-sec">
                                        <label class="lg-caption">@{{ textos.anular.motivo }}</label>
                                        <textarea class="pv-area" v-model="motivo" maxlength="500" data-int="motivo"></textarea>
                                    </div>
                                    <p v-if="error" class="pv-aviso error" data-int="error">@{{ error }}</p>
                                    <div class="pv-barra">
                                        <button type="button" class="lg-btn" @click="$refs.drawer.close()" :disabled="enviando">@{{ textos.form.cancelar }}</button>
                                        <button type="button" class="lg-btn lg-btn--no" @click="anular" :disabled="enviando || motivo.trim().length < 3" data-int="confirmar-anular">@{{ textos.anular.confirmar }}</button>
                                    </div>
                                </template>

                                {{-- ======================== NUEVO ======================== --}}
                                <template v-else>
                                    <section class="pv-sec">
                                        <h4>@{{ textos.form.paso1 }}</h4>
                                        <label class="lg-caption">@{{ textos.form.tercero }}</label>
                                        <input type="text" class="lg-input" style="min-height: 46px; font-size: 15px" v-model="tercero" list="int-terceros" maxlength="120" :placeholder="textos.form.tercero_ph" data-int="tercero" autocomplete="off">
                                        <p class="lg-nota-fina mt-1">@{{ textos.form.tercero_ayuda }}</p>
                                        <div class="pv-dos mt-2">
                                            <div>
                                                <label class="lg-caption">@{{ textos.form.contacto }}</label>
                                                <input type="text" class="lg-input" v-model="contacto" maxlength="120" :placeholder="textos.form.contacto_ph">
                                            </div>
                                            <div v-if="bodegas.length > 1">
                                                <label class="lg-caption">@{{ textos.form.bodega }}</label>
                                                <select class="lg-input" v-model.number="bodega" @change="limpiarBusquedas"><option v-for="b in bodegas" :key="b.id" :value="b.id">@{{ b.nombre }}</option></select>
                                            </div>
                                        </div>
                                    </section>

                                    <section v-for="dir in ['sale', 'entra']" :key="dir" class="pv-sec" :class="dir" :data-int="'lado-' + dir">
                                        <h4>@{{ dir === 'sale' ? textos.form.paso2 : textos.form.paso3 }}</h4>
                                        <input type="search" class="lg-input" style="min-height: 44px" v-model="q[dir]" :placeholder="textos.form.buscar" @input="buscar(dir)" :data-int="'buscar-' + dir" autocomplete="off">
                                        <div v-if="resultados[dir].length" class="pv-resultados">
                                            <button v-for="v in resultados[dir]" :key="v.product_id" type="button" @click="agregar(dir, v)" :data-variante="v.product_id">
                                                <span><b>@{{ v.sku }}</b><span class="lg-sub" style="display: block">@{{ v.nombre }}</span></span>
                                                <span class="lg-sub" style="white-space: nowrap">@{{ v.stock }} @{{ textos.form.stock }}</span>
                                            </button>
                                        </div>
                                        <p v-else-if="q[dir].trim().length >= 2 && ! cargando[dir] && buscado[dir]" class="lg-sub mt-2">@{{ textos.form.sin_resultados }}</p>

                                        <div class="mt-2">
                                            <p v-if="! lineas[dir].length" class="lg-sub">@{{ textos.form.ninguna }}</p>
                                            <div v-for="(l, idx) in lineas[dir]" :key="l.product_id" class="pv-fila" :data-linea="dir + '-' + l.product_id">
                                                <div class="pv-cuerpo">
                                                    <p class="pv-nombre">@{{ l.sku }}</p>
                                                    <p class="pv-meta">@{{ l.nombre }} · @{{ l.stock }} @{{ textos.form.stock }}</p>
                                                    <p v-if="dir === 'sale' && l.cantidad > l.stock" class="pv-meta" style="color: #b91c1c; font-weight: 700">@{{ textos.form.sin_stock.replace(':n', l.stock) }}</p>
                                                </div>
                                                <div class="pv-paso">
                                                    <button type="button" @click="l.cantidad = Math.max(1, l.cantidad - 1)" :disabled="l.cantidad <= 1">−</button>
                                                    <input type="number" min="1" max="10000" v-model.number="l.cantidad">
                                                    <button type="button" @click="l.cantidad++">+</button>
                                                </div>
                                                <button type="button" class="lg-btn" @click="lineas[dir].splice(idx, 1)">@{{ textos.form.quitar }}</button>
                                            </div>
                                        </div>
                                    </section>

                                    <p class="lg-nota-fina">@{{ textos.form.una_via }}</p>

                                    <section class="pv-sec">
                                        <label class="lg-caption">@{{ textos.form.nota }}</label>
                                        <textarea class="pv-area" v-model="nota" maxlength="500" :placeholder="textos.form.nota_ph"></textarea>
                                    </section>

                                    <section class="pv-sec" data-int="resumen">
                                        <h4>@{{ textos.form.resumen }}</h4>
                                        <div class="pv-kv"><span>@{{ textos.form.salen }}</span><b>− @{{ total('sale') }}</b></div>
                                        <div class="pv-kv"><span>@{{ textos.form.entran }}</span><b>+ @{{ total('entra') }}</b></div>
                                        <div v-if="tercero.trim().length >= 2" class="pv-kv fuerte"><span>@{{ textos.form.saldo_queda }}</span><b data-int="saldo-queda">@{{ textoSaldo(saldoQueda) }}</b></div>
                                    </section>

                                    <p v-if="error" class="pv-aviso error" data-int="error">@{{ error }}</p>

                                    <div class="pv-barra">
                                        <button type="button" class="lg-btn" @click="$refs.drawer.close()" :disabled="enviando">@{{ textos.form.cancelar }}</button>
                                        <button type="button" class="lg-btn lg-btn--ok" @click="guardar" :disabled="! puedeGuardar" data-int="guardar">@{{ enviando ? textos.form.guardando : textos.form.confirmar }}</button>
                                    </div>
                                </template>
                            </div>
                        </x-slot:content>
                    </x-admin::drawer>
                </div>
            </script>

            <script type="module">
                app.component('v-intercambio', {
                    template: '#v-intercambio-template',

                    props: ['urlVariantes', 'urlGuardar', 'urlAnular', 'textos', 'bodegas', 'saldos'],

                    data() {
                        return this.inicial();
                    },

                    computed: {
                        saldoPrevio() {
                            const clave = this.tercero.trim().replace(/\s+/g, ' ').toLowerCase();
                            const s = this.saldos.find(x => x.clave === clave);
                            return s ? s.saldo : 0;
                        },
                        saldoQueda() { return this.saldoPrevio + this.total('sale') - this.total('entra'); },
                        lineasValidas() {
                            return [...this.lineas.sale, ...this.lineas.entra].every(l => Number.isInteger(l.cantidad) && l.cantidad >= 1 && l.cantidad <= 10000)
                                && this.lineas.sale.every(l => l.cantidad <= l.stock);
                        },
                        puedeGuardar() {
                            return ! this.enviando && this.tercero.trim().length >= 2 && (this.lineas.sale.length + this.lineas.entra.length) > 0 && this.lineasValidas;
                        },
                    },

                    mounted() {
                        document.addEventListener('click', e => {
                            const nuevo = e.target.closest('[data-int-nuevo]');
                            const anular = e.target.closest('[data-int-anular]');
                            if (nuevo) { e.preventDefault(); this.reiniciar(); this.$refs.drawer.open(); }
                            if (anular) { e.preventDefault(); this.reiniciar(); this.modo = 'anular'; this.anularId = anular.getAttribute('data-int-anular'); this.$refs.drawer.open(); }
                        });
                    },

                    methods: {
                        inicial() {
                            return {
                                modo: 'nuevo', resultado: null, error: null, enviando: false, clave: this.nuevaClave(),
                                tercero: '', contacto: '', nota: '', bodega: this.bodegas.length ? this.bodegas[0].id : null,
                                q: { sale: '', entra: '' }, resultados: { sale: [], entra: [] }, cargando: { sale: false, entra: false }, buscado: { sale: false, entra: false },
                                lineas: { sale: [], entra: [] }, temporizador: { sale: null, entra: null },
                                anularId: null, motivo: '',
                            };
                        },
                        reiniciar() { Object.assign(this.$data, this.inicial()); },
                        recargar() { window.location.reload(); },
                        nuevaClave() { return 'int-' + (window.crypto && crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(16).slice(2)); },
                        mensaje(e) { return (e.response && e.response.data && e.response.data.mensaje) || this.textos.error; },
                        total(dir) { return this.lineas[dir].reduce((t, l) => t + (Number(l.cantidad) || 0), 0); },
                        textoSaldo(n) {
                            if (n > 0) return this.textos.nos_debe.replace(':n', n);
                            if (n < 0) return this.textos.le_debemos.replace(':n', -n);
                            return this.textos.a_paz;
                        },
                        limpiarBusquedas() {
                            this.q = { sale: '', entra: '' }; this.resultados = { sale: [], entra: [] };
                            this.lineas = { sale: [], entra: [] };
                        },
                        buscar(dir) {
                            clearTimeout(this.temporizador[dir]);
                            this.buscado[dir] = false;
                            if (this.q[dir].trim().length < 2) { this.resultados[dir] = []; return; }
                            this.temporizador[dir] = setTimeout(() => {
                                this.cargando[dir] = true;
                                this.$axios.get(this.urlVariantes, { params: { q: this.q[dir], bodega: this.bodega } })
                                    .then(r => { this.resultados[dir] = r.data.variantes; this.buscado[dir] = true; })
                                    .catch(e => { this.error = this.mensaje(e); })
                                    .finally(() => { this.cargando[dir] = false; });
                            }, 250);
                        },
                        agregar(dir, v) {
                            const ya = this.lineas[dir].find(l => l.product_id === v.product_id);
                            if (ya) { ya.cantidad++; } else { this.lineas[dir].push({ ...v, cantidad: 1 }); }
                            this.q[dir] = ''; this.resultados[dir] = [];
                        },
                        guardar() {
                            if (! this.puedeGuardar) return;
                            this.enviando = true; this.error = null;
                            const map = dir => this.lineas[dir].map(l => ({ product_id: l.product_id, cantidad: l.cantidad }));
                            this.$axios.post(this.urlGuardar, {
                                tercero: this.tercero, contacto: this.contacto, bodega: this.bodega, nota: this.nota,
                                sale: map('sale'), entra: map('entra'), clave: this.clave,
                            })
                                .then(r => { this.resultado = r.data.mensaje; })
                                .catch(e => { this.error = this.mensaje(e); })
                                .finally(() => { this.enviando = false; });
                        },
                        anular() {
                            this.enviando = true; this.error = null;
                            this.$axios.post(this.urlAnular.replace('__ID__', this.anularId), { motivo: this.motivo })
                                .then(r => { this.resultado = r.data.mensaje; })
                                .catch(e => { this.error = this.mensaje(e); })
                                .finally(() => { this.enviando = false; });
                        },
                    },
                });
            </script>
        @endPushOnce
    @endif
</x-admin::layouts>
