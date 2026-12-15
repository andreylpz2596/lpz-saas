{{--
    Registrar pago de UN pedido (PAG-C), con pegar/leer el comprobante. Un solo componente <v-registrar-pago> para el detalle
    del pedido (boton propio) y para Cartera del cliente («escuchar»: un modal para toda la lista, abierto por cada fila con
    el evento «registrar-pago-pedido») y, en modo «abono», para el abono a varios pedidos del cliente (mismo comprobante, lectura,
    semaforo y combinado, mas la distribucion entre pedidos). Solo ayuda de interfaz: la autoridad es RegistrarPagoService /
    RegistrarAbonoClienteService.
--}}
{{-- Mascara monetaria visual compartida (<v-moneda>): el valor que se envia no cambia. --}}
@include('corteconfeccion::admin.partials.moneda')

@php
    /*
     * Caja de «pago duplicado» de un destino ('unico' o el indice de una transferencia del combinado). La decision la toma el
     * servidor (DetectorPagoDuplicadoService); aqui solo se muestra: rojo = bloquea (el boton queda deshabilitado), ambar = revisar.
     * Una sola definicion para el pago unico y para cada transferencia.
     */
    $cajaDuplicado = fn (string $d) => <<<HTML
        <div v-if="duplicados[{$d}] && duplicados[{$d}].cargando" class="text-xs font-semibold text-blue-600">{{ textos.modal['dup-verificando'] }}</div>
        <div v-else-if="dup({$d})" :data-duplicado="dup({$d}).bloquea ? 'bloquea' : 'posible'" :style="dup({$d}).bloquea ? 'border:1px solid #fca5a5;background:rgba(220,38,38,.08);border-radius:8px;padding:10px 12px' : 'border:1px solid #fcd34d;background:rgba(245,158,11,.10);border-radius:8px;padding:10px 12px'">
            <p class="font-semibold" :style="dup({$d}).bloquea ? 'color:#b91c1c' : 'color:#92400e'">{{ dup({$d}).bloquea ? textos.modal['dup-titulo-bloquea'] : textos.modal['dup-titulo-posible'] }}</p>
            <p class="text-xs" style="margin-top:2px">{{ dup({$d}).mensaje }}</p>
            <p v-if="dup({$d}).coincidencias.length > 1" class="text-xs font-semibold" style="margin-top:6px">{{ textos.modal['dup-varios'].replace(':n', dup({$d}).coincidencias.length) }}</p>
            <ul style="margin:6px 0 0;padding:0;list-style:none;display:grid;gap:6px">
                <li v-for="(c, n) in dup({$d}).coincidencias" :key="n" class="text-xs" style="display:flex;flex-wrap:wrap;align-items:center;gap:4px 10px" data-duplicado-pago>
                    <!-- Pago de cliente que el usuario PUEDE ver: detalle completo y enlaces -->
                    <template v-if="c.pago_id && c.visible !== false">
                        <span class="font-semibold">{{ textos.modal['dup-pago'] }} #{{ c.pago_id }}</span>
                        <span>{{ dinero(centavos(c.monto)) }} · {{ c.fecha }}<template v-if="c.plataforma || c.medio"> · {{ c.plataforma || c.medio }}</template><template v-if="c.referencia"> · {{ textos.modal['dup-referencia'] }} {{ c.referencia }}</template> · {{ (textos.pagos || {})['estado-' + c.estado] || c.estado }}</span>
                        <a v-for="p in (c.pedidos || [])" :key="p.id" :href="urlPedido(p.id)" target="_blank" rel="noopener" class="text-blue-600 underline">#{{ p.numero }}</a>
                        <a :href="urlPago(c.pago_id)" target="_blank" rel="noopener" class="font-semibold text-blue-600 underline" data-ver-pago>{{ textos.modal['dup-ver-pago'] }}</a>
                    </template>
                    <!-- Operacion de OTRO modulo que el usuario puede ver -->
                    <template v-else-if="c.visible">
                        <span class="font-semibold">{{ c.tipo }} · {{ c.etiqueta }}</span>
                        <span>{{ c.fecha }}<template v-if="c.monto"> · {{ dinero(centavos(c.monto)) }}</template><template v-if="c.estado"> · {{ c.estado }}</template><template v-if="c.referencia"> · {{ textos.modal['dup-referencia'] }} {{ c.referencia }}</template></span>
                        <a v-if="c.url" :href="c.url" target="_blank" rel="noopener" class="font-semibold text-blue-600 underline" data-ver-operacion>{{ (textos.comprobantes || {}).ver || 'Ver' }}</a>
                    </template>
                    <!-- Sin permiso para ver la operacion original: solo que existe (sin cliente, pedido ni monto) -->
                    <span v-else data-duplicado-oculto>{{ c.mensaje }}</span>
                </li>
            </ul>
            <p v-if="dup({$d}).bloquea" class="text-xs font-semibold" style="margin-top:6px;color:#b91c1c">{{ textos.modal['dup-no-puedes'] }}</p>
            <button v-if="dup({$d}).bloquea && dup({$d}).puede_liberar && huellas[{$d}]" type="button" class="text-xs font-semibold text-blue-700 underline" style="margin-top:6px" data-liberar-comprobante @click="liberarComprobante({$d})">{{ (textos.comprobantes || {}).liberar }}</button>
        </div>
    HTML;
@endphp

@pushOnce('scripts')
    <script type="text/x-template" id="v-registrar-pago-template">
        <div>
            <button v-if="! escuchar" type="button" class="primary-button whitespace-nowrap" :data-abrir-abono="abono ? '' : null" @click="abrir()">
                @{{ abono ? textos.cliente['registrar-abono'] : textos.bloque.registrar }}
            </button>

            <x-admin::modal ref="modalPago" @toggle="alCambiarModal" @close="alCambiarModal">
                <x-slot:header>
                    <div>
                        <p class="text-lg font-bold text-gray-800 dark:text-white">@{{ abono ? textos.abono.titulo : textos.modal.titulo }}</p>
                        <p v-if="actual.numero" class="text-sm text-gray-500 dark:text-gray-400" data-pago-pedido>@{{ textos.modal.pedido }} #@{{ actual.numero }}</p>
                    </div>
                </x-slot>

                <x-slot:content>
                    <div class="grid gap-3 text-sm">
                        <p class="rounded-lg bg-gray-100 px-3 py-2 dark:bg-gray-950">
                            @{{ abono ? textos.abono['deuda-elegible'] : textos.modal['saldo-actual'] }}:
                            <span class="font-bold">@{{ actual.saldoFormateado }}</span>
                        </p>

                        <div v-if="! esCombinado">
                            <label class="text-gray-600 dark:text-gray-300">@{{ abono ? textos.abono.monto : textos.modal.monto }} *</label>
                            {{-- Solo visual: se muestra «$ 51.000» y form.monto sigue siendo el texto crudo de siempre ("51000"). --}}
                            <v-moneda
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                :style="estiloMarca('unico', 'monto')"
                                v-model="form.monto"
                                @focusout="verificarDuplicado('unico')"
                                :max-enteros="10"
                            ></v-moneda>
                            <p v-if="marca('unico', 'monto')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'monto') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-monto>@{{ marca('unico', 'monto') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                        </div>

                        <div>
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.medio }} *</label>
                            <select
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                v-model="form.medio_cobro"
                                @change="verificarTodos()"
                            >
                                <option v-for="m in medios" :key="m.codigo" :value="m.codigo">@{{ m.etiqueta }}</option>
                                <option v-if="puedeCombinar" value="__combinado">@{{ textos.modal.combinado }}</option>
                            </select>
                        </div>

                        <div v-if="esTransferencia">
                            <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.plataforma }} *</label>
                            <select
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                :style="estiloMarca('unico', 'plataforma')"
                                v-model="form.plataforma"
                                @change="verificarDuplicado('unico')"
                            >
                                <option value="">@{{ textos.modal['plataforma-elegir'] }}</option>
                                <option v-for="p in plataformas" :key="p.codigo" :value="p.codigo">@{{ p.etiqueta }}</option>
                            </select>
                            <p v-if="marca('unico', 'plataforma')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'plataforma') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-plataforma>@{{ marca('unico', 'plataforma') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                        </div>

                        <div v-if="esCombinado" class="grid gap-3">
                            <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['combinado-ayuda'] }}</p>
                            <p v-if="! esTactil" class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['pegar-ayuda-combinado'] }}</p>

                            <div
                                v-for="(parte, i) in partes"
                                :key="i"
                                class="grid gap-2 rounded-lg border p-3 dark:border-gray-800"
                                :style="destino === i ? 'border-color:#2563eb;box-shadow:0 0 0 2px rgba(37,99,235,.25)' : ''"
                            >
                                <div class="flex items-center justify-between">
                                    <p class="text-xs font-semibold uppercase text-gray-500">@{{ textos.modal.parte.replace(':n', i + 1) }}</p>
                                    <button v-if="partes.length > 2" type="button" class="text-xs font-semibold text-red-600" @click="quitarParte(i)">@{{ textos.modal['quitar-parte'] }}</button>
                                </div>
                                <select class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" :style="estiloMarca(i, 'plataforma')" v-model="parte.plataforma" @change="verificarDuplicado(i)">
                                    <option value="">@{{ textos.modal['plataforma-elegir'] }}</option>
                                    <option v-for="p in plataformas" :key="p.codigo" :value="p.codigo">@{{ p.etiqueta }}</option>
                                </select>
                                <v-moneda :placeholder="textos.modal.monto" class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" :style="estiloMarca(i, 'monto')" v-model="parte.monto" :max-enteros="10" @focusout="verificarDuplicado(i)"></v-moneda>
                                <input type="text" maxlength="100" :placeholder="textos.modal.referencia" class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" :style="estiloMarca(i, 'referencia')" v-model="parte.referencia" @blur="verificarDuplicado(i)" />
                                <label class="text-xs text-gray-600 dark:text-gray-300">@{{ textos.modal.hora }}<span v-if="! String(parte.referencia || '').trim()"> *</span></label>
                                <input type="time" :aria-label="textos.modal.hora" class="w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900" :style="estiloMarca(i, 'hora_pago')" v-model="parte.hora_pago" />
                                <label class="text-gray-600 dark:text-gray-300">@{{ textos.modal.comprobante }}</label>
                                <div class="flex flex-wrap items-center gap-2" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
                                    <label class="secondary-button relative cursor-pointer">
                                        @{{ textos.modal['comprobante-adjuntar'] }}
                                        <input type="file" :key="claveInput" :aria-label="textos.modal.comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" class="absolute inset-0 w-full cursor-pointer opacity-0" @change="elegirArchivo($event, i)" :disabled="enviando" />
                                    </label>
                                    <button v-if="puedePegarBoton" type="button" class="secondary-button" :disabled="enviando" @click="pegarDesdeBoton(i)">@{{ textos.modal['pegar-imagen'] }}</button>
                                    <button v-if="! esTactil" type="button" class="secondary-button" :disabled="enviando" @click="destino = i">@{{ textos.modal['pegar-en-parte'] }}</button>
                                </div>
                                <p v-if="destino === i && ! esTactil" class="text-xs font-semibold text-blue-600">@{{ textos.modal['parte-elegida'] }}</p>
                                <div v-if="parte.comprobante" class="flex items-center gap-3" style="display:flex;align-items:center;gap:12px">
                                    <img v-if="vistas[i]" :src="vistas[i]" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid #d1d5db" />
                                    <span v-else class="text-xs font-semibold text-gray-500" style="display:inline-block;width:64px;text-align:center;border:1px solid #d1d5db;border-radius:6px;padding:20px 0">PDF</span>
                                    <div class="grid gap-1" style="display:grid;gap:4px">
                                        <p class="break-all text-xs text-gray-500">@{{ parte.comprobante.name }} · @{{ tamanoLegible(parte.comprobante.size) }}</p>
                                        <button type="button" class="text-xs font-semibold text-red-600" :disabled="enviando" @click="quitarComprobante(i)">@{{ textos.modal['quitar-comprobante'] }}</button>
                                    </div>
                                </div>
                                <div v-if="lecturas[i]" style="display:grid;gap:4px">
                                    <p v-if="lecturas[i].cargando" class="text-xs font-semibold text-blue-600">@{{ textos.modal.leyendo }}</p>
                                    <template v-else>
                                        <p v-if="lecturas[i].completados.length" class="text-xs font-semibold" style="color:#15803d">@{{ textos.modal['lectura-completado'].replace(':campos', lecturas[i].completados.join(', ')) }}</p>
                                        <p v-if="lecturas[i].mensaje" class="text-xs text-gray-500 dark:text-gray-400">@{{ lecturas[i].mensaje }}</p>
                                        <p v-for="(a, n) in lecturas[i].advertencias" :key="'a' + n" class="text-xs" style="color:#b45309">@{{ a }}</p>
                                        <p v-for="d in lecturas[i].duplicados.filter(d => d.por === 'hora')" :key="d.pago_id" class="text-xs font-semibold text-red-600">@{{ textoDuplicado(d) }}</p>
                                        <button type="button" class="text-xs font-semibold text-blue-600" style="text-align:left" :disabled="enviando" @click="leerComprobante(i)">@{{ textos.modal['volver-leer'] }}</button>
                                    </template>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['comprobante-ayuda'] }}</p>
                                {!! $cajaDuplicado('i') !!}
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
                                :style="estiloMarca('unico', 'fecha_pago')"
                                v-model="form.fecha_pago"
                                @change="verificarTodos()"
                            />
                            <p v-if="marca('unico', 'fecha_pago')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'fecha_pago') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-fecha-pago>@{{ marca('unico', 'fecha_pago') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                        </div>

                        <div v-if="! esCombinado && ! esFotoEfectivo" data-campo-hora-pago>
                            <label class="text-gray-600 dark:text-gray-300">
                                @{{ textos.modal.hora }}
                                <span v-if="horaRequerida">*</span>
                                <span v-else class="text-xs">(@{{ textos.modal.opcional }})</span>
                            </label>
                            <input
                                type="time"
                                class="mt-1 w-full rounded-lg border px-3 py-2 dark:border-gray-800 dark:bg-gray-900"
                                :style="estiloMarca('unico', 'hora_pago')"
                                v-model="form.hora_pago"
                            />
                            <p v-if="marca('unico', 'hora_pago')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'hora_pago') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-hora-pago>@{{ marca('unico', 'hora_pago') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                            <p v-else-if="horaRequerida" class="mt-1 text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['hora-ayuda'] }}</p>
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
                                :style="estiloMarca('unico', 'referencia')"
                                v-model="form.referencia"
                                @blur="verificarDuplicado('unico')"
                            />
                            <p v-if="marca('unico', 'referencia')" class="mt-1 text-xs font-semibold" :style="marca('unico', 'referencia') === 'ok' ? 'color:#15803d' : 'color:#b91c1c'" data-marca-referencia>@{{ marca('unico', 'referencia') === 'ok' ? textos.modal['campo-leido'] : textos.modal['campo-no-leido'] }}</p>
                        </div>

                        <div v-if="esTransferencia || esFotoEfectivo" class="grid gap-2" :data-foto-efectivo="esFotoEfectivo ? 1 : null">
                            <label class="text-gray-600 dark:text-gray-300">
                                @{{ esFotoEfectivo ? textos.modal['foto-efectivo'] : textos.modal.comprobante }}
                                <span v-if="esFotoEfectivo" class="text-xs">(@{{ textos.modal.opcional }})</span>
                            </label>
                            <div class="flex flex-wrap items-center gap-2" style="display:flex;flex-wrap:wrap;align-items:center;gap:8px">
                                <label class="secondary-button relative cursor-pointer">
                                    @{{ textos.modal['comprobante-adjuntar'] }}
                                    <input type="file" :key="claveInput" :aria-label="textos.modal.comprobante" accept="image/jpeg,image/png,image/webp,application/pdf" class="absolute inset-0 w-full cursor-pointer opacity-0" @change="elegirArchivo($event, 'unico')" :disabled="enviando" />
                                </label>
                                <button v-if="puedePegarBoton" type="button" class="secondary-button" :disabled="enviando" @click="pegarDesdeBoton('unico')">@{{ textos.modal['pegar-imagen'] }}</button>
                            </div>
                            <div v-if="comprobante" class="flex items-center gap-3" style="display:flex;align-items:center;gap:12px">
                                <img v-if="vistas.unico" :src="vistas.unico" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:6px;border:1px solid #d1d5db" />
                                <span v-else class="text-xs font-semibold text-gray-500" style="display:inline-block;width:64px;text-align:center;border:1px solid #d1d5db;border-radius:6px;padding:20px 0">PDF</span>
                                <div class="grid gap-1" style="display:grid;gap:4px">
                                    <p class="break-all text-xs text-gray-500">@{{ comprobante.name }} · @{{ tamanoLegible(comprobante.size) }}</p>
                                    <button type="button" class="text-xs font-semibold text-red-600" :disabled="enviando" @click="quitarComprobante('unico')">@{{ textos.modal['quitar-comprobante'] }}</button>
                                </div>
                            </div>
                            <p v-if="esFotoEfectivo" class="text-xs text-gray-500 dark:text-gray-400" data-foto-efectivo-ayuda>@{{ textos.modal['foto-efectivo-ayuda'] }}</p>
                            <div v-if="lecturas.unico && ! esFotoEfectivo" style="display:grid;gap:4px">
                                <p v-if="lecturas.unico.cargando" class="text-xs font-semibold text-blue-600">@{{ textos.modal.leyendo }}</p>
                                <template v-else>
                                    <p v-if="lecturas.unico.completados.length" class="text-xs font-semibold" style="color:#15803d">@{{ textos.modal['lectura-completado'].replace(':campos', lecturas.unico.completados.join(', ')) }}</p>
                                    <p v-if="lecturas.unico.mensaje" class="text-xs text-gray-500 dark:text-gray-400">@{{ lecturas.unico.mensaje }}</p>
                                    <p v-for="(a, n) in lecturas.unico.advertencias" :key="'a' + n" class="text-xs" style="color:#b45309">@{{ a }}</p>
                                    <p v-for="d in lecturas.unico.duplicados.filter(d => d.por === 'hora')" :key="d.pago_id" class="text-xs font-semibold text-red-600" data-duplicado-lectura>@{{ textoDuplicado(d) }}</p>
                                    <button type="button" class="text-xs font-semibold text-blue-600" style="text-align:left" :disabled="enviando" @click="leerComprobante('unico')">@{{ textos.modal['volver-leer'] }}</button>
                                </template>
                            </div>
                            <template v-if="esTransferencia">
                                <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['comprobante-ayuda'] }}</p>
                                <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['lectura-ayuda'] }}</p>
                                <p v-if="! esTactil" class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.modal['pegar-ayuda'] }}</p>
                            </template>
                        </div>
                        <div v-if="! esCombinado" data-duplicado-unico>
                            {!! $cajaDuplicado("'unico'") !!}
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

                        {{-- Abono a varios pedidos: como se reparte el total (una transferencia o la suma de las del combinado). --}}
                        <div v-if="abono" data-abono-distribucion>
                            <div class="flex items-center justify-between gap-2" style="display:flex;align-items:center;justify-content:space-between;gap:8px">
                                <p class="font-semibold text-gray-800 dark:text-white">@{{ textos.abono.distribucion }}</p>
                                <button type="button" class="transparent-button" @click="proponer(true)">@{{ textos.abono.proponer }}</button>
                            </div>
                            <p class="text-xs text-gray-500 dark:text-gray-400">@{{ textos.abono.ayuda }}</p>
                            {{-- Casillas: el abono se reparte solo entre los pedidos marcados (todos al abrir). --}}
                            <div class="mt-2 text-sm" style="display:flex;align-items:center;justify-content:space-between;gap:8px">
                                <span class="font-medium text-gray-700 dark:text-gray-300" data-abono-marcados>@{{ textos.abono.marcados.replace(':n', marcados).replace(':total', abono.elegibles.length) }}</span>
                                <button type="button" class="transparent-button" @click="marcarTodos(marcados < abono.elegibles.length)" data-abono-marcar-todos>
                                    @{{ marcados < abono.elegibles.length ? textos.abono['marcar-todos'] : textos.abono['desmarcar-todos'] }}
                                </button>
                            </div>
                            <p v-if="esCombinado" class="mt-1 text-xs text-gray-500 dark:text-gray-400">@{{ textos.abono['ayuda-combinado'] }}</p>

                            <div class="mt-1" style="max-height:34vh;overflow-y:auto">
                                <div
                                    v-for="p in abono.elegibles"
                                    :key="p.id"
                                    style="display:grid;grid-template-columns:minmax(0,1fr) 8.5rem;gap:10px;align-items:center;padding:8px 0;border-top:1px solid rgba(148,163,184,.25)"
                                >
                                    <label class="min-w-0 cursor-pointer" style="display:flex;align-items:center;gap:10px">
                                        <input type="checkbox" :checked="seleccion[p.id]" @change="marcar(p.id, $event.target.checked)" :data-abono-pedido="p.id" style="width:22px;height:22px;flex:none;accent-color:#2563eb" />
                                        <span class="min-w-0" :style="seleccion[p.id] ? '' : 'opacity:.5'">
                                            <span class="block font-bold text-gray-900 dark:text-white" style="overflow-wrap:anywhere">#@{{ p.increment_id }}</span>
                                            <span class="block text-xs text-gray-500 dark:text-gray-400">@{{ textos.abono.saldo }} @{{ dinero(centavos(p.saldo)) }}</span>
                                            <span v-if="seleccion[p.id] && montoTotalCent > 0 && ! centavos(lineas[p.id])" class="block text-xs" style="color:#b45309">@{{ textos.abono['sin-alcance'] }}</span>
                                        </span>
                                    </label>
                                    <input
                                        type="text"
                                        inputmode="decimal"
                                        class="w-full rounded-lg border px-3 py-2 text-right dark:border-gray-800 dark:bg-gray-900"
                                        :style="centavos(lineas[p.id]) > centavos(p.saldo) ? 'border-color:#dc2626;box-shadow:0 0 0 1px #dc2626' : (seleccion[p.id] ? '' : 'opacity:.4')"
                                        v-model="lineas[p.id]"
                                        @input="editado = true"
                                        :disabled="! seleccion[p.id]"
                                        :aria-label="'#' + p.increment_id"
                                        :data-abono-monto="p.id"
                                    />
                                </div>
                            </div>

                            <p class="mt-2 text-sm font-medium" :style="cuadra ? 'color:#15803d' : 'color:#b45309'" data-abono-asignado>
                                @{{ textos.abono.asignado }}: @{{ dinero(asignadoCent) }}
                                <span v-if="diferenciaCent > 0"> · @{{ textos.abono.falta }}: @{{ dinero(diferenciaCent) }}</span>
                                <span v-else-if="diferenciaCent < 0"> · @{{ textos.abono.sobra }}: @{{ dinero(-diferenciaCent) }}</span>
                            </p>
                        </div>

                        <p v-if="error" class="text-sm font-medium text-red-600 dark:text-red-400">@{{ error }}</p>
                    </div>
                </x-slot:content>

                <x-slot:footer>
                    <button type="button" class="transparent-button" :disabled="enviando" @click="$refs.modalPago.close()">
                        @{{ textos.modal.cancelar }}
                    </button>

                    <button type="button" class="primary-button" :disabled="enviando || hayBloqueo" :title="hayBloqueo ? textos.modal['dup-no-puedes'] : null" @click="registrar" data-registrar-pago>
                        @{{ enviando ? textos.modal.registrando : (abono ? textos.abono.titulo : textos.modal.guardar) }}
                    </button>
                </x-slot:footer>
            </x-admin::modal>
        </div>
    </script>

    <script type="module">
        // Detector de pagos duplicados (vista previa) y enlaces a lo que ya existe: detalle del pago (Cartera / Pagos) y del pedido.
        const URL_DUPLICADOS = @json(route('admin.ventas_asesor.cartera.pagos.duplicados'));
        const URL_CARTERA = @json(route('admin.ventas_asesor.cartera.index'));
        const URL_PEDIDOS = @json(route('admin.ventas_asesor.pedidos.index'));
        const URL_LIBERAR = @json(route('admin.ventas_asesor.cartera.comprobantes.liberar'));

        app.component('v-registrar-pago', {
            template: '#v-registrar-pago-template',

            props: {
                saldo: { type: Number, default: 0 },
                saldoFormateado: { type: String, default: '' },
                url: { type: String, default: '' },
                numero: { type: String, default: '' },
                medios: { type: Array, required: true },
                plataformas: { type: Array, required: true },
                textos: { type: Object, required: true },
                // Sin boton propio (Cartera del cliente): un solo modal para toda la lista; cada fila emite
                // «registrar-pago-pedido» con {saldo, saldoFormateado, url, numero} y se abre cargado con ese pedido.
                escuchar: { type: Boolean, default: false },
                // Modo ABONO a varios pedidos del cliente (Cartera del cliente, boton «Abono a varios pedidos»): mismo formulario
                // (comprobante, lectura, semaforo y combinado) mas la distribucion entre pedidos.
                // { elegibles: [{id, increment_id, saldo}], deuda, deudaFormateada, url, urlLectura (o vacio: sin lectura), urlCartera }
                abono: { type: Object, default: null },
            },

            data() {
                return {
                    // El pedido que se esta cobrando (de las props o del evento de la fila).
                    actual: { saldo: 0, saldoFormateado: '', url: '', numero: '' },
                    form: {},
                    comprobante: null,
                    partes: [],
                    // Vistas previas (URL temporales) por destino: 'unico' o el indice de la parte. Se liberan al quitar, reemplazar y cerrar.
                    vistas: {},
                    // Lectura asistida del comprobante por destino ('unico' o indice de parte): { cargando, mensaje, completados, advertencias, duplicados }.
                    lecturas: {},
                    // AbortController de la lectura en curso por destino (se cancela al registrar, al volver a leer o al quitar la parte).
                    cancelarLectura: {},
                    claveInput: 0,
                    // Pago combinado: parte elegida explicitamente para recibir el pegado (null = ninguna).
                    destino: null,
                    // Solo ayuda de interfaz: el servidor valida tipo y tamano de nuevo.
                    tiposPermitidos: ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'],
                    maxBytes: 10 * 1024 * 1024,
                    puedePegarBoton: !! (navigator.clipboard && typeof navigator.clipboard.read === 'function' && window.isSecureContext),
                    esTactil: !! (window.matchMedia && window.matchMedia('(hover: none)').matches),
                    hoy: new Date(new Date().getTime() - new Date().getTimezoneOffset() * 60000).toISOString().slice(0, 10),
                    // Una clave por intento de registro: un reintento (doble clic, red) la reutiliza y el
                    // servidor no duplica el pago; se renueva al abrir de nuevo.
                    clave: null,
                    enviando: false,
                    error: null,
                    // Abono: monto por pedido (texto crudo) y si la persona ya edito alguna linea (deja de re-proponer).
                    lineas: {},
                    editado: false,
                    // Abono: pedidos marcados y el ultimo monto puesto por la pantalla (si no se ha cambiado, sigue a los marcados).
                    seleccion: {},
                    montoAuto: '',
                    // Duplicados por destino ('unico' o indice de transferencia): huella sha256 del archivo ORIGINAL y respuesta del detector.
                    huellas: {},
                    duplicados: {},
                    esperaDuplicado: {},
                };
            },

            watch: {
                // Abono: al cambiar el total (monto o suma de transferencias) se re-propone FIFO, salvo que ya se haya editado una linea.
                montoTotalCent() {
                    if (this.abono && ! this.editado) {
                        this.proponer(false);
                    }
                },

                // Al pasar a efectivo, la imagen ya adjunta queda solo como foto (sin lectura ni huella). Al volver a transferencia
                // se trata otra vez como comprobante (se lee y se revisa).
                esFotoEfectivo(efectivo) {
                    // En efectivo no se pide hora: no hay comprobante bancario que distinguir.
                    if (efectivo) this.form.hora_pago = '';
                    if (! this.comprobante) return;
                    if (efectivo) {
                        const { unico: _l, ...lecturas } = this.lecturas;
                        const { unico: _h, ...huellas } = this.huellas;
                        this.lecturas = lecturas;
                        this.huellas = huellas;
                        this.verificarDuplicado('unico', 0);
                    } else if (this.esTransferencia) {
                        this.fijarComprobante('unico', this.comprobante);
                    }
                },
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
                document.removeEventListener('paste', this.alPegar);
                this.liberarVistas();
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

                // Efectivo: se puede adjuntar una foto (p. ej. de los billetes recibidos) solo como recordatorio. No se lee, no se
                // compara con otros comprobantes y no reemplaza nada: el pago se diligencia igual.
                esFotoEfectivo() {
                    return ! this.esCombinado && this.form.medio_cobro === 'efectivo';
                },

                // Transferencia sin referencia (p. ej. pago a una llave): la hora del comprobante es lo que la distingue; el servidor la exige igual.
                horaRequerida() {
                    return this.esTransferencia && ! String(this.form.referencia || '').trim();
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

                // ---- Abono: total a repartir y cuadre de la distribucion (centavos enteros) ----
                montoTotalCent() {
                    return this.esCombinado
                        ? this.partes.reduce((t, p) => t + this.centavos(p.monto), 0)
                        : this.centavos(this.form.monto);
                },

                marcados() {
                    return this.abono ? this.abono.elegibles.filter(p => this.seleccion[p.id]).length : 0;
                },

                asignadoCent() {
                    return this.abono ? this.abono.elegibles.reduce((t, p) => t + this.centavos(this.lineas[p.id]), 0) : 0;
                },

                diferenciaCent() {
                    return this.montoTotalCent - this.asignadoCent;
                },

                // Algun destino es un duplicado exacto o muy probable: no se puede registrar (el servidor lo vuelve a decidir igual).
                hayBloqueo() {
                    return Object.entries(this.duplicados).some(([destino, d]) => d && ! d.cargando && d.bloquea
                        && (destino === 'unico' ? ! this.esCombinado : this.esCombinado && !! this.partes[destino]));
                },

                cuadra() {
                    return this.montoTotalCent > 0 && this.diferenciaCent === 0;
                },
            },

            methods: {
                centavos(valor) {
                    const numero = parseFloat(String(valor ?? '').trim().replace(',', '.'));

                    return Number.isFinite(numero) ? Math.round(numero * 100) : 0;
                },

                dinero(centavos) {
                    return '$ ' + (centavos / 100).toLocaleString('es-CO', { maximumFractionDigits: 2 });
                },

                // ---- Pagos duplicados (la regla vive en el servidor: DetectorPagoDuplicadoService) ----

                // sha256 del contenido del archivo. Sin Web Crypto (sitio sin https) devuelve null: el servidor igual lo calcula al registrar.
                async calcularHuella(archivo) {
                    try {
                        if (! (window.crypto && crypto.subtle)) return null;
                        const resumen = await crypto.subtle.digest('SHA-256', await archivo.arrayBuffer());
                        return Array.from(new Uint8Array(resumen)).map(b => b.toString(16).padStart(2, '0')).join('');
                    } catch (e) {
                        return null;
                    }
                },

                dup(destino) {
                    const d = this.duplicados[destino];
                    return d && ! d.cargando && d.nivel ? d : null;
                },

                urlPago(id) {
                    return URL_CARTERA + '?pago=' + id;
                },

                urlPedido(id) {
                    return URL_PEDIDOS + '?pedido=' + id;
                },

                // Liberacion administrativa (solo administrador autorizado; el servidor revalida todo y exige que la operacion
                // original ya no este activa). Luego se vuelve a revisar el comprobante.
                async liberarComprobante(destino) {
                    const motivo = window.prompt((this.textos.comprobantes || {})['liberar-motivo'] || 'Motivo');
                    if (! motivo) return;
                    try {
                        const r = (await this.$axios.post(URL_LIBERAR, { sha256: this.huellas[destino], motivo })).data;
                        this.$emitter.emit('add-flash', { type: 'success', message: r.mensaje });
                    } catch (e) {
                        this.error = (e.response && e.response.data && e.response.data.mensaje) || this.textos.modal.error;
                    }
                    this.verificarDuplicado(destino, 0);
                },

                verificarTodos() {
                    if (this.esCombinado) this.partes.forEach((_p, i) => this.verificarDuplicado(i, 0));
                    else this.verificarDuplicado('unico', 0);
                },

                // Consulta al detector con lo que hay en el formulario. Se llama al adjuntar/pegar, al terminar la lectura y al salir de
                // referencia/monto o cambiar plataforma/fecha/medio (nunca por tecla). Una respuesta vieja no pisa a una nueva.
                verificarDuplicado(destino, demora = 400) {
                    clearTimeout(this.esperaDuplicado[destino]);
                    this.esperaDuplicado[destino] = setTimeout(async () => {
                        const parte = destino === 'unico' ? null : this.partes[destino];
                        if (destino !== 'unico' && ! parte) return;

                        const datos = parte
                            ? { medio: ((this.medios.find(m => m.plataforma) || {}).codigo) || '', plataforma: parte.plataforma, referencia: parte.referencia, monto: parte.monto }
                            : { medio: this.form.medio_cobro, plataforma: this.esTransferencia ? this.form.plataforma : '', referencia: this.form.referencia, monto: this.form.monto };
                        const huella = this.huellas[destino] || null;

                        // Sin nada que comparar no se consulta.
                        if (! huella && ! String(datos.referencia || '').trim() && ! (parseFloat(datos.monto) > 0)) {
                            const { [destino]: _q, ...resto } = this.duplicados;
                            this.duplicados = resto;
                            return;
                        }

                        const pedido = (String(this.actual.url || '').match(/\/pedidos\/(\d+)\/pagos/) || [])[1];
                        const carga = { ...datos, monto: String(datos.monto || '').trim(), fecha: this.form.fecha_pago, huellas: huella ? [huella] : [],
                            ...(this.abono ? { cliente_id: this.abono.clienteId } : (pedido ? { pedido_id: Number(pedido) } : {})) };
                        const turno = (this.duplicados[destino] || {}).turno + 1 || 1;
                        this.duplicados = { ...this.duplicados, [destino]: { ...(this.duplicados[destino] || {}), cargando: true, turno } };

                        try {
                            const r = (await this.$axios.post(URL_DUPLICADOS, carga)).data;
                            if ((this.duplicados[destino] || {}).turno !== turno) return;
                            this.duplicados = { ...this.duplicados, [destino]: { ...r, cargando: false, turno } };
                        } catch (e) {
                            // Sin vista previa (sin permiso o sin red) no se inventa nada: el servidor decide al registrar.
                            if ((this.duplicados[destino] || {}).turno === turno) {
                                const { [destino]: _q, ...resto } = this.duplicados;
                                this.duplicados = resto;
                            }
                        }
                    }, demora);
                },

                // Propuesta FIFO (el pedido mas antiguo primero; `elegibles` llega ya ordenado). Es solo una propuesta editable.
                proponer(forzar) {
                    if (! this.abono) {
                        return;
                    }

                    if (forzar) {
                        this.editado = false;
                    }

                    let restante = this.montoTotalCent;
                    const propuesta = {};

                    this.abono.elegibles.forEach(p => {
                        const aplicar = this.seleccion[p.id] ? Math.max(0, Math.min(restante, this.centavos(p.saldo))) : 0;

                        propuesta[p.id] = aplicar > 0 ? String(aplicar / 100) : '';
                        restante -= aplicar;
                    });

                    this.lineas = propuesta;
                },

                marcar(id, valor) {
                    this.seleccion[id] = valor;
                    this.alCambiarSeleccion();
                },

                marcarTodos(valor) {
                    this.abono.elegibles.forEach(p => { this.seleccion[p.id] = valor; });
                    this.alCambiarSeleccion();
                },

                // El monto que nadie ha escrito ni se leyo de un comprobante sigue a los marcados; el escrito se respeta.
                alCambiarSeleccion() {
                    if (! this.esCombinado && (this.form.monto === this.montoAuto || this.form.monto === '')) {
                        const suma = this.abono.elegibles.reduce((t, p) => t + (this.seleccion[p.id] ? this.centavos(p.saldo) : 0), 0);

                        this.form.monto = this.montoAuto = suma > 0 ? String(suma / 100) : '';
                    }

                    this.error = null;
                    this.proponer(true);
                },

                sumaNumerica() {
                    return this.partes.reduce((t, p) => t + (parseFloat(String(p.monto || '').trim()) || 0), 0);
                },

                // Aviso de posible duplicado: por referencia o, sin ella, por valor + fecha + hora del comprobante.
                textoDuplicado(d) {
                    return this.textos.modal[d.por === 'hora' ? 'lectura-duplicado-hora' : 'lectura-duplicado']
                        .replace(':id', d.pago_id).replace(':fecha', d.fecha).replace(':hora', d.hora || '').replace(':monto', d.monto).replace(':estado', d.estado);
                },

                agregarParte() {
                    this.partes.push({ plataforma: '', monto: '', referencia: '', hora_pago: '', comprobante: null });
                },

                quitarParte(i) {
                    this.liberarVista(i);
                    this.partes.splice(i, 1);
                    // Los indices cambian: se reubican las vistas y se pide elegir de nuevo la parte destino.
                    this.destino = null;
                    const previas = this.vistas;
                    const nuevas = {};
                    Object.keys(previas).forEach(k => {
                        if (k === 'unico') nuevas.unico = previas[k];
                        else if (Number(k) < i) nuevas[k] = previas[k];
                        else if (Number(k) > i) nuevas[Number(k) - 1] = previas[k];
                    });
                    this.vistas = nuevas;

                    const lecPrevias = this.lecturas;
                    const lecNuevas = {};
                    Object.keys(lecPrevias).forEach(k => {
                        if (k === 'unico') lecNuevas.unico = lecPrevias[k];
                        else if (Number(k) < i) lecNuevas[k] = lecPrevias[k];
                        else if (Number(k) > i) lecNuevas[Number(k) - 1] = lecPrevias[k];
                    });
                    this.lecturas = lecNuevas;

                    const canPrevias = this.cancelarLectura;
                    const canNuevas = {};
                    Object.keys(canPrevias).forEach(k => {
                        if (k === 'unico') canNuevas.unico = canPrevias[k];
                        else if (Number(k) < i) canNuevas[k] = canPrevias[k];
                        else if (Number(k) > i) canNuevas[Number(k) - 1] = canPrevias[k];
                        else if (canPrevias[k]) canPrevias[k].abort();
                    });
                    this.cancelarLectura = canNuevas;

                    // Huellas y duplicados se corren con los indices; se revisan de nuevo las transferencias que quedan.
                    const correr = (previas) => {
                        const nuevas = {};
                        Object.keys(previas).forEach(k => {
                            if (k === 'unico') nuevas.unico = previas[k];
                            else if (Number(k) < i) nuevas[k] = previas[k];
                            else if (Number(k) > i) nuevas[Number(k) - 1] = previas[k];
                        });
                        return nuevas;
                    };
                    this.huellas = correr(this.huellas);
                    this.duplicados = correr(this.duplicados);
                },

                // ---- Comprobante: selector, pegado (Ctrl/Cmd+V) y boton «Pegar imagen» ----
                // Todos terminan en fijarComprobante(), que deja un File en el mismo campo «comprobante» de siempre.

                modalAbierta() {
                    return !! (this.$refs.modalPago && this.$refs.modalPago.isOpen);
                },

                tamanoLegible(bytes) {
                    return bytes >= 1048576 ? (bytes / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(bytes / 1024)) + ' KB';
                },

                liberarVista(destino) {
                    if (this.vistas[destino]) {
                        URL.revokeObjectURL(this.vistas[destino]);
                        delete this.vistas[destino];
                    }
                },

                liberarVistas() {
                    Object.values(this.vistas).forEach(url => URL.revokeObjectURL(url));
                    this.vistas = {};
                },

                // Valida (solo ayuda visual: el servidor vuelve a validar) y deja el archivo en su destino.
                fijarComprobante(destino, archivo) {
                    if (! archivo) {
                        return false;
                    }

                    if (! this.tiposPermitidos.includes(archivo.type)) {
                        this.error = this.textos.modal['archivo-tipo'];
                        return false;
                    }

                    if (archivo.size > this.maxBytes) {
                        this.error = this.textos.modal['archivo-tamano'];
                        return false;
                    }

                    this.liberarVista(destino);
                    if (destino === 'unico') this.comprobante = archivo;
                    else this.partes[destino].comprobante = archivo;
                    if (archivo.type.startsWith('image/')) this.vistas[destino] = URL.createObjectURL(archivo);
                    this.error = null;

                    // Foto del efectivo: solo se guarda con el pago (sin lectura y sin control de comprobante repetido).
                    if (destino === 'unico' && this.esFotoEfectivo) {
                        delete this.huellas[destino];
                        return true;
                    }

                    // Huella del archivo ORIGINAL (el que se adjunta al registrar): el mismo comprobante se detecta al instante,
                    // aunque cambie el nombre o la referencia escrita. Luego la lectura completa campos y se vuelve a revisar.
                    delete this.huellas[destino];
                    this.calcularHuella(archivo).then(h => {
                        if (this.archivoDe(destino) === archivo) {
                            this.huellas = { ...this.huellas, [destino]: h };
                            this.verificarDuplicado(destino, 0);
                        }
                    });
                    this.leerComprobante(destino);

                    return true;
                },

                archivoDe(destino) {
                    return destino === 'unico' ? this.comprobante : (this.partes[destino] || {}).comprobante;
                },

                // Copia reducida (lado mayor 2200 px, JPEG 0.95) de una imagen pesada Y grande, solo para la lectura. Si algo falla se usa el original.
                async copiaParaLeer(archivo) {
                    if (! archivo.type || ! archivo.type.startsWith('image/') || archivo.size <= 400 * 1024) {
                        return archivo;
                    }

                    const url = URL.createObjectURL(archivo);

                    try {
                        const imagen = await new Promise((ok, mal) => {
                            const i = new Image();
                            i.onload = () => ok(i);
                            i.onerror = mal;
                            i.src = url;
                        });
                        const escala = Math.min(1, 2200 / Math.max(imagen.naturalWidth, imagen.naturalHeight));
                        // Si no hay que reducirla se lee el original: recomprimir un pantallazo a JPEG puede borrar un digito
                        // (pago 168: «$ 238.000,00» se leyo «38.000» en la copia JPEG 0.9 y bien en el original).
                        if (escala >= 1) {
                            return archivo;
                        }
                        const lienzo = document.createElement('canvas');
                        lienzo.width = Math.max(1, Math.round(imagen.naturalWidth * escala));
                        lienzo.height = Math.max(1, Math.round(imagen.naturalHeight * escala));
                        const ctx = lienzo.getContext('2d');
                        ctx.fillStyle = '#ffffff';
                        ctx.fillRect(0, 0, lienzo.width, lienzo.height);
                        ctx.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
                        const blob = await new Promise(ok => lienzo.toBlob(ok, 'image/jpeg', 0.95));

                        return blob && blob.size > 0 && blob.size < archivo.size ? new File([blob], 'comprobante-lectura.jpg', { type: 'image/jpeg' }) : archivo;
                    } catch (e) {
                        return archivo;
                    } finally {
                        URL.revokeObjectURL(url);
                    }
                },

                // Lectura asistida: manda el archivo al servidor SOLO para leerlo (no se guarda ni se registra nada) y propone los
                // datos en el formulario. Todo queda editable; si no hay lector o falla, se completa a mano como siempre.
                async leerComprobante(destino) {
                    const archivo = this.archivoDe(destino);

                    // Sin ruta de lectura (abono de quien no tiene «registrar pago»): el comprobante se adjunta, pero no se lee.
                    if (! archivo || ! this.actual.url) {
                        return;
                    }

                    if (this.cancelarLectura[destino]) {
                        this.cancelarLectura[destino].abort();
                    }

                    const control = new AbortController();
                    this.cancelarLectura[destino] = control;
                    this.lecturas = { ...this.lecturas, [destino]: { cargando: true, mensaje: null, completados: [], advertencias: [], duplicados: [], campos: {} } };

                    let respuesta = null;
                    let fallo = null;

                    try {
                        // Solo para leer se envia una copia liviana de la foto (en el celular una captura pesa 1-4 MB y la subida
                        // se quedaba sin terminar). El archivo original es el que se adjunta al registrar.
                        const datos = new FormData();
                        const copia = await this.copiaParaLeer(archivo);
                        datos.append('comprobante', copia, copia.name || 'comprobante');

                        respuesta = (await this.$axios.post(this.actual.url.replace(/\/$/, '') + '/leer-comprobante', datos, { timeout: 60000, signal: control.signal })).data;
                    } catch (e) {
                        fallo = (e.response && e.response.data && e.response.data.mensaje) || this.textos.modal['lectura-fallo'];
                    }

                    // Si se cancelo (al registrar o al volver a leer) o se quito o reemplazo el archivo, esta lectura ya no corresponde.
                    if (control.signal.aborted || this.archivoDe(destino) !== archivo) {
                        return;
                    }

                    this.cancelarLectura[destino] = null;

                    this.aplicarLectura(destino, respuesta, fallo);
                },

                aplicarLectura(destino, respuesta, fallo) {
                    const t = this.textos.modal;
                    const estado = { cargando: false, mensaje: fallo || (respuesta && respuesta.mensaje) || null, completados: [], advertencias: [], duplicados: [], campos: {} };
                    const objetivo = destino === 'unico' ? this.form : this.partes[destino];
                    // Semaforo por campo: 'ok' = se lleno desde el comprobante (verde); 'falla' = no se leyo o no coincide (rojo).
                    // Se guarda el valor del campo en ese momento: si la persona lo cambia, la marca desaparece (ya lo reviso).
                    const marcar = (campo, resultado) => {
                        const valor = campo === 'fecha_pago' ? this.form.fecha_pago : objetivo[campo];
                        estado.campos[campo] = { estado: resultado, valor: String(valor ?? '') };
                    };

                    if (respuesta && respuesta.estado === 'leida' && respuesta.lectura) {
                        const l = respuesta.lectura;
                        estado.advertencias = [...(l.advertencias || [])];
                        estado.duplicados = respuesta.posibles_duplicados || [];

                        if (l.monto) {
                            const m = parseFloat(l.monto);

                            if (destino === 'unico' && m > this.actual.saldo) {
                                estado.advertencias.push(t['lectura-monto-mayor'].replace(':monto', l.monto));
                            } else if (m > 0) {
                                objetivo.monto = String(l.monto);
                                // El monto leido del comprobante ya no sigue a las casillas del abono.
                                if (destino === 'unico') this.montoAuto = null;
                                estado.completados.push(t.monto);
                            }
                        }
                        marcar('monto', estado.completados.includes(t.monto) ? 'ok' : 'falla');

                        if (l.fecha) {
                            if (! /^\d{4}-\d{2}-\d{2}$/.test(l.fecha) || l.fecha > this.hoy) {
                                estado.advertencias.push(t['lectura-fecha-invalida'].replace(':fecha', l.fecha));
                            } else if (destino === 'unico' || this.form.fecha_pago === this.hoy || this.form.fecha_pago === l.fecha) {
                                this.form.fecha_pago = l.fecha;
                                estado.completados.push(t.fecha);
                            } else {
                                estado.advertencias.push(t['lectura-fecha-distinta'].replace(':fecha', l.fecha));
                            }
                        }
                        marcar('fecha_pago', estado.completados.includes(t.fecha) ? 'ok' : 'falla');

                        // La hora es de cada comprobante (en un combinado, de cada parte).
                        if (l.hora && /^\d{2}:\d{2}$/.test(l.hora)) {
                            objetivo.hora_pago = l.hora;
                            estado.completados.push(t.hora);
                        }
                        marcar('hora_pago', estado.completados.includes(t.hora) ? 'ok' : 'falla');

                        if (l.plataforma && this.plataformas.some(p => p.codigo === l.plataforma)) {
                            objetivo.plataforma = l.plataforma;
                            estado.completados.push(t.plataforma);
                        }
                        marcar('plataforma', estado.completados.includes(t.plataforma) ? 'ok' : 'falla');

                        const refLeida = l.referencia ? String(l.referencia).slice(0, 100) : '';

                        if (refLeida && ! String(objetivo.referencia || '').trim()) {
                            objetivo.referencia = refLeida;
                            estado.completados.push(t.referencia);
                        }
                        // Verde si quedo la del comprobante (o ya estaba escrita igual); rojo si no se leyo o la escrita no coincide.
                        marcar('referencia', refLeida && String(objetivo.referencia || '').trim() === refLeida ? 'ok' : 'falla');

                        if (! estado.completados.length && ! estado.mensaje) {
                            estado.mensaje = t['lectura-sin-campos'];
                        }
                    } else if (respuesta && ['sin_datos', 'error'].includes(respuesta.estado)) {
                        // Se intento leer y no salio nada: todo en rojo para que se complete mirando la imagen.
                        // (Sin lector disponible o archivo no legible no se pinta nada: no hubo lectura.)
                        ['monto', 'fecha_pago', 'hora_pago', 'plataforma', 'referencia'].forEach(c => marcar(c, 'falla'));
                    }

                    this.lecturas = { ...this.lecturas, [destino]: estado };
                    // Con los datos leidos (referencia, monto, fecha, plataforma) se revisa otra vez si el pago ya existe.
                    this.verificarDuplicado(destino, 0);
                },

                // 'ok' | 'falla' | null para un campo. La fecha es una sola para todo el pago: vale la marca de cualquier lectura.
                marca(destino, campo) {
                    const fuentes = campo === 'fecha_pago' ? Object.values(this.lecturas) : [this.lecturas[destino]];
                    const actual = String((campo === 'fecha_pago' ? this.form.fecha_pago : ((destino === 'unico' ? this.form : this.partes[destino]) || {})[campo]) ?? '');
                    const iguales = (a, b) => campo === 'monto' ? (parseFloat(a) || 0) === (parseFloat(b) || 0) : a.trim() === b.trim();
                    let resultado = null;

                    fuentes.forEach(l => {
                        const c = l && ! l.cargando && l.campos ? l.campos[campo] : null;

                        if (c && iguales(actual, c.valor) && resultado !== 'ok') {
                            resultado = c.estado;
                        }
                    });

                    return resultado;
                },

                // Borde y fondo suaves (funcionan en claro y oscuro); estilos en linea porque el CSS del panel no trae estas utilidades.
                estiloMarca(destino, campo) {
                    const m = this.marca(destino, campo);

                    return m === 'ok' ? 'border-color:#16a34a;background-color:rgba(22,163,74,.12);box-shadow:0 0 0 1px #16a34a'
                        : (m === 'falla' ? 'border-color:#dc2626;background-color:rgba(220,38,38,.10);box-shadow:0 0 0 1px #dc2626' : '');
                },

                quitarComprobante(destino) {
                    this.liberarVista(destino);
                    const { [destino]: _quitada, ...restantes } = this.lecturas;
                    this.lecturas = restantes;
                    if (destino === 'unico') this.comprobante = null;
                    else this.partes[destino].comprobante = null;
                    // El input se recrea para poder elegir de nuevo el mismo archivo.
                    this.claveInput += 1;
                    // Sin archivo ya no hay huella: la referencia o el monto pueden seguir coincidiendo.
                    const { [destino]: _huella, ...otrasHuellas } = this.huellas;
                    this.huellas = otrasHuellas;
                    this.verificarDuplicado(destino, 0);
                },

                elegirArchivo(evento, destino) {
                    const archivo = evento.target.files[0] || null;

                    if (! archivo) {
                        this.quitarComprobante(destino);
                        return;
                    }

                    if (! this.fijarComprobante(destino, archivo)) {
                        evento.target.value = '';
                    }
                },

                // La imagen pegada llega como «image.png»: se renombra para que quien la descargue sepa que es un comprobante.
                nombrar(archivo) {
                    if (! archivo.type.startsWith('image/')) {
                        return archivo;
                    }

                    const d = new Date();
                    const p = n => String(n).padStart(2, '0');
                    const ext = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }[archivo.type] || 'png';

                    return new File([archivo], 'comprobante-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds()) + '.' + ext, { type: archivo.type });
                },

                // Destino del pegado: pago normal = su unico campo (solo transferencias); combinado = SOLO la parte elegida explicitamente.
                destinoDelPegado() {
                    if (this.esCombinado) {
                        return this.destino !== null && this.partes[this.destino] ? this.destino : null;
                    }

                    return this.esTransferencia || this.esFotoEfectivo ? 'unico' : false;
                },

                // Evento «paste» del documento: solo actua con la modal abierta y solo si el portapapeles trae un archivo.
                // El texto pegado en Monto, Referencia u Observaciones sigue su camino normal.
                alPegar(evento) {
                    if (! this.modalAbierta()) {
                        document.removeEventListener('paste', this.alPegar);
                        return;
                    }

                    const cb = evento.clipboardData;

                    if (! cb || this.enviando) {
                        return;
                    }

                    let archivos = Array.from(cb.files || []);
                    if (! archivos.length) {
                        archivos = Array.from(cb.items || []).filter(i => i.kind === 'file').map(i => i.getAsFile()).filter(Boolean);
                    }

                    const enCampo = !! (evento.target && evento.target.closest && evento.target.closest('input:not([type=file]), textarea, select, [contenteditable]'));

                    if (! archivos.length) {
                        // Texto o HTML sin imagen: dentro de un campo es un pegado normal; fuera de uno se avisa. Nunca se baja nada de una URL.
                        if (! enCampo) this.error = this.textos.modal['pegar-sin-imagen'];
                        return;
                    }

                    // Si trae texto ademas de la imagen y se esta escribiendo en un campo, gana el texto.
                    if (enCampo && cb.getData('text/plain')) {
                        return;
                    }

                    const destino = this.destinoDelPegado();
                    evento.preventDefault();

                    if (destino === false) {
                        this.error = this.textos.modal['pegar-solo-transferencia'];
                    } else if (destino === null) {
                        this.error = this.textos.modal['pegar-elegir-parte'];
                    } else {
                        this.fijarComprobante(destino, this.nombrar(archivos[0]));
                    }
                },

                // Boton «Pegar imagen»: lectura del portapapeles solo por clic del usuario (navigator.clipboard.read).
                async pegarDesdeBoton(destino) {
                    if (destino !== 'unico') this.destino = destino;

                    try {
                        const items = await navigator.clipboard.read();

                        for (const item of items) {
                            const tipo = item.types.find(t => this.tiposPermitidos.includes(t));

                            if (tipo) {
                                this.fijarComprobante(destino, this.nombrar(new File([await item.getType(tipo)], 'imagen', { type: tipo })));
                                return;
                            }
                        }

                        this.error = this.textos.modal['pegar-sin-imagen'];
                    } catch (e) {
                        this.error = e && e.name === 'NotAllowedError' ? this.textos.modal['pegar-sin-permiso'] : this.textos.modal['pegar-sin-imagen'];
                    }
                },

                // La modal se cerro (X, Cancelar o clic fuera): se sueltan el escuchador y las vistas previas.
                alCambiarModal(e) {
                    if (e && e.isActive === false) {
                        document.removeEventListener('paste', this.alPegar);
                        this.liberarVistas();
                    }
                },

                abrir(pedido = null) {
                    if (this.enviando) {
                        return;
                    }

                    // Abono: el tope es la deuda elegible y la «url» solo sirve para leer el comprobante (se registra en abono.url).
                    this.actual = this.abono
                        ? { saldo: Number(this.abono.deuda) || 0, saldoFormateado: this.abono.deudaFormateada || '', url: this.abono.urlLectura || '', numero: '' }
                        : (pedido
                            ? { saldo: Number(pedido.saldo) || 0, saldoFormateado: pedido.saldoFormateado || '', url: pedido.url || '', numero: String(pedido.numero || '') }
                            : { saldo: this.saldo, saldoFormateado: this.saldoFormateado, url: this.url, numero: this.numero });
                    this.liberarVistas();
                    this.lecturas = {};
                    this.destino = null;
                    document.removeEventListener('paste', this.alPegar);
                    document.addEventListener('paste', this.alPegar);
                    this.partes = [{ plataforma: '', monto: '', referencia: '', hora_pago: '', comprobante: null }, { plataforma: '', monto: '', referencia: '', hora_pago: '', comprobante: null }];
                    this.comprobante = null;
                    this.form = {
                        // Pago total por defecto (mas rapido); se puede editar para un pago parcial.
                        monto: String(this.actual.saldo),
                        medio_cobro: this.medios.length ? this.medios[0].codigo : '',
                        fecha_pago: this.hoy,
                        hora_pago: '',
                        plataforma: '',
                        referencia: '',
                        observacion: '',
                    };
                    this.clave = (window.crypto && crypto.randomUUID) ? crypto.randomUUID() : ('pago-' + Date.now() + '-' + Math.random().toString(36).slice(2, 12));
                    this.error = null;
                    this.editado = false;
                    this.montoAuto = this.form.monto;
                    this.seleccion = this.abono ? Object.fromEntries(this.abono.elegibles.map(p => [p.id, true])) : {};
                    Object.values(this.esperaDuplicado).forEach(t => clearTimeout(t));
                    this.esperaDuplicado = {};
                    this.huellas = {};
                    this.duplicados = {};
                    this.proponer(true);
                    this.$refs.modalPago.open();
                },

                // Solo ayudas de interfaz: el servidor valida de nuevo todo con el saldo recalculado.
                validar() {
                    if (this.hayBloqueo) {
                        return this.textos.modal['dup-no-puedes'];
                    }

                    const base = this.validarPago();

                    if (base || ! this.abono) {
                        return base;
                    }

                    if (this.abono.elegibles.some(p => this.centavos(this.lineas[p.id]) > this.centavos(p.saldo))) {
                        return this.textos.abono['linea-mayor'];
                    }

                    return this.cuadra ? null : this.textos.abono['no-cuadra'];
                },

                validarPago() {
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

                            if (! String(p.referencia || '').trim() && ! p.hora_pago) {
                                return this.textos.modal['hora-requerida'];
                            }
                        }

                        return this.sumaNumerica() > this.actual.saldo + 0.000001 ? (this.abono ? this.textos.abono['monto-mayor'] : this.textos.modal['combinado-excede']) : null;
                    }

                    if (this.esTransferencia && ! this.form.plataforma) {
                        return this.textos.modal['plataforma-requerida'];
                    }

                    const monto = parseFloat(this.form.monto);

                    if (! /^\d{1,10}(\.\d{1,2})?$/.test(String(this.form.monto).trim()) || monto <= 0) {
                        return this.textos.modal.error;
                    }

                    if (monto > this.actual.saldo) {
                        return this.abono ? this.textos.abono['monto-mayor'] : this.textos.modal['monto-mayor'];
                    }

                    if (this.esTransferencia && ! String(this.form.referencia || '').trim() && ! this.comprobante) {
                        return this.textos.modal['evidencia-requerida'];
                    }
                    if (this.horaRequerida && ! this.form.hora_pago) {
                        return this.textos.modal['hora-requerida'];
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

                    // Una lectura en curso no bloquea: se cancela y se registra con lo que la persona dejo en el formulario.
                    Object.keys(this.cancelarLectura).forEach(destino => {
                        if (this.cancelarLectura[destino]) {
                            this.cancelarLectura[destino].abort();
                            this.cancelarLectura[destino] = null;
                        }

                        if (this.lecturas[destino] && this.lecturas[destino].cargando) {
                            this.lecturas = { ...this.lecturas, [destino]: { ...this.lecturas[destino], cargando: false } };
                        }
                    });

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
                    if ((this.esTransferencia || this.esFotoEfectivo) && this.comprobante) datos.append('comprobante', this.comprobante);

                    // Abono: la distribucion entre pedidos (solo las lineas con monto) y la ruta del abono del cliente.
                    if (this.abono) {
                        this.abono.elegibles.filter(p => this.centavos(this.lineas[p.id]) > 0).forEach((p, i) => {
                            datos.append('distribucion[' + i + '][pedido_id]', p.id);
                            datos.append('distribucion[' + i + '][monto]', (this.centavos(this.lineas[p.id]) / 100).toFixed(2));
                        });
                    }

                    this.$axios.post(this.abono ? this.abono.url : this.actual.url, datos)
                        .then(respuesta => {
                            const r = respuesta.data;
                            const aviso = r.aviso_confirmacion;

                            this.$emitter.emit('add-flash', {
                                type: aviso ? 'warning' : 'success',
                                message: r.duplicado ? this.textos.modal.duplicado
                                    : (aviso ? this.textos.modal['auto-no-confirmado'].replace(':motivo', aviso)
                                    : ((r.confirmado || r.estado === 'confirmado') ? this.textos.modal['exito-confirmado']
                                    : (r.combinado ? this.textos.modal['exito-combinado'] : this.textos.modal.exito))),
                            });

                            // Las cifras salen del servidor: se recarga en vez de recalcular aqui (con aviso, se deja leer antes).
                            // Un abono de un solo pago vuelve a Cartera con su resumen («Abono registrado»).
                            const destino = this.abono && ! r.combinado && r.pago_id ? this.abono.urlCartera + '&abono=' + r.pago_id : null;
                            setTimeout(() => (destino ? window.location.assign(destino) : window.location.reload()), aviso ? 4000 : 0);
                        })
                        .catch(e => {
                            const datos = (e.response && e.response.data) || {};
                            const primero = datos.errors ? Object.values(datos.errors)[0][0] : null;

                            // El servidor encontro el pago (aunque la vista previa no lo hubiera visto): se muestra con sus enlaces y
                            // el boton queda bloqueado. En el combinado se marca la primera transferencia (el mensaje dice cual pago es).
                            if (datos.codigo === 'pago_duplicado' && datos.detalles) {
                                const destino = this.esCombinado ? 0 : 'unico';
                                this.duplicados = { ...this.duplicados, [destino]: { duplicado: true, nivel: datos.detalles.nivel, regla: datos.detalles.regla, bloquea: true,
                                    mensaje: datos.mensaje, coincidencias: datos.detalles.coincidencias || [], cargando: false, turno: ((this.duplicados[destino] || {}).turno || 0) + 1 } };
                            }

                            this.error = datos.mensaje || primero || this.textos.modal.error;
                            this.enviando = false;
                        });
                },
            },
        });
    </script>
@endPushOnce
