{{--
    POSVENTA · asistente de 4 pasos y detalle, en un solo drawer. Capa de presentacion: cada guardado llama al servicio de dominio (el
    servidor vuelve a validar permisos, plazo, cantidades, stock e idempotencia). Los botones de la pagina son `data-pv-nueva` y
    `data-pv-ver="ID"`; sin JavaScript la pagina sigue mostrando el historial.
--}}
<v-posventa
    url-clientes="{{ route('admin.logistica.posventa.clientes') }}"
    url-devolvibles="{{ route('admin.logistica.posventa.devolvibles', ['cliente' => '__ID__']) }}"
    url-variantes="{{ route('admin.logistica.posventa.variantes', ['cliente' => '__ID__']) }}"
    url-previsualizar="{{ route('admin.logistica.posventa.previsualizar') }}"
    url-guardar="{{ route('admin.logistica.posventa.guardar') }}"
    url-detalle="{{ route('admin.logistica.posventa.detalle', ['posventa' => '__ID__']) }}"
    url-recibir="{{ route('admin.logistica.posventa.recibir', ['posventa' => '__ID__']) }}"
    url-completar="{{ route('admin.logistica.posventa.completar', ['posventa' => '__ID__']) }}"
    url-aprobar="{{ route('admin.logistica.posventa.aprobar', ['posventa' => '__ID__']) }}"
    url-rechazar="{{ route('admin.logistica.posventa.rechazar', ['posventa' => '__ID__']) }}"
    url-anular="{{ route('admin.logistica.posventa.anular', ['posventa' => '__ID__']) }}"
    url-fiscal="{{ route('admin.logistica.posventa.fiscal', ['posventa' => '__ID__']) }}"
    :textos='@json(trans("logistica::posventa"))'
    :permisos='@json($permisos)'
    :defectos='@json($motivosDefecto)'
    :medios='@json($medios)'
    :plazo="{{ (int) $plazo }}"
></v-posventa>

@pushOnce('scripts')
    <script type="text/x-template" id="v-posventa-template">
        <div>
            <x-admin::drawer ref="drawer" width="760px" @close="alCerrar">
                <x-slot:header>
                    <p class="text-lg font-bold text-gray-900 dark:text-white" data-pv="titulo">@{{ modo === 'ver' ? (detalle ? 'Posventa #' + detalle.id : textos.acc.cargando) : textos.nueva }}</p>
                </x-slot:header>

                <x-slot:content>
                    <div class="pv-pila" data-pv="contenido">
                        {{-- ============================ RESULTADO ============================ --}}
                        <template v-if="resultado">
                            <div class="pv-aviso info" data-pv="resultado">@{{ resultado.mensaje }}</div>
                            <div class="pv-sec">
                                <div class="pv-kv"><span>#@{{ resultado.posventa.id }} · @{{ textos.tipo[resultado.posventa.tipo] }}</span><b>@{{ textos.estado[resultado.posventa.estado] }}</b></div>
                                <template v-if="resultado.cambio">
                                    <div class="pv-kv"><span>@{{ textos.p4.valor_nuevas }}</span><b>@{{ mon(resultado.cambio.total_cambio) }}</b></div>
                                    <div class="pv-kv"><span>@{{ textos.p4.credito_aplicado }}</span><b>@{{ mon(resultado.cambio.credito_aplicado) }}</b></div>
                                    <div class="pv-kv"><span>@{{ textos.p4.saldo_pendiente }}</span><b>@{{ mon(resultado.cambio.saldo_pendiente) }}</b></div>
                                </template>
                            </div>
                            <div class="pv-barra"><button type="button" class="lg-btn" @click="nueva">@{{ textos.nueva }}</button><button type="button" class="lg-btn lg-btn--ok" @click="cerrarYRecargar">@{{ textos.acc.cerrar }}</button></div>
                        </template>

                        {{-- ============================ ASISTENTE ============================ --}}
                        <template v-else-if="modo === 'nueva'">
                            <nav class="pv-pasos" data-pv="pasos">
                                <button v-for="(n, i) in pasos" :key="n" type="button" :class="{ activo: n === paso, hecho: n !== paso && completo(n) && pasos.indexOf(paso) > i }" :aria-current="n === paso ? 'step' : null" @click="irA(n)" :data-paso="n">@{{ i + 1 }}. @{{ textos.paso[n] }}</button>
                            </nav>
                            <p v-if="aviso" class="pv-aviso" data-pv="falta">@{{ aviso }}</p>

                            {{-- ---- PASO 1: cliente y prenda ---- --}}
                            <section v-if="paso === 1" class="pv-pila" data-pv="paso-1">
                                <div v-if="! cliente" class="pv-sec">
                                    <input type="search" class="lg-input" style="min-height: 46px; font-size: 15px" v-model="q" :placeholder="textos.p1.buscar" @input="buscarClientes" data-pv="buscar-cliente" autocomplete="off">
                                    <p v-if="buscando" class="lg-sub mt-2">@{{ textos.acc.cargando }}</p>
                                    <p v-else-if="q.length >= 2 && ! clientes.length" class="lg-sub mt-2">@{{ textos.p1.sin_clientes }}</p>
                                    <button v-for="c in clientes" :key="c.id" type="button" class="pv-fila" style="width: 100%; text-align: left; background: none; border-left: 0; border-right: 0; border-bottom: 0; cursor: pointer" @click="elegirCliente(c)" :data-cliente="c.id">
                                        <span class="pv-cuerpo"><span class="pv-nombre">@{{ c.nombre }}</span><span class="pv-meta" style="display: block">@{{ c.telefono || '—' }} · @{{ c.email || '' }}</span></span>
                                    </button>
                                </div>

                                <template v-else>
                                    <div class="pv-sec">
                                        <div class="flex items-center justify-between gap-2"><div><span class="pv-nombre">@{{ cliente.nombre }}</span><span class="pv-meta" style="display: block">@{{ cliente.telefono }}</span></div><button type="button" class="lg-btn" @click="cambiarCliente">@{{ textos.p1.cambiar_cliente }}</button></div>
                                    </div>

                                    <div class="pv-sec">
                                        <h4>@{{ textos.p1.prendas }}</h4>
                                        <input type="search" class="lg-input" v-model="filtro" :placeholder="textos.p1.filtrar" @input="cargarDevolvibles" autocomplete="off">
                                        <p v-if="cargandoLineas" class="lg-sub mt-2">@{{ textos.acc.cargando }}</p>
                                        <p v-else-if="! lineas.length" class="lg-sub mt-2" data-pv="sin-lineas">@{{ textos.p1.sin_lineas }}</p>

                                        <div v-for="(l, i) in lineas" :key="l.order_item_id" class="pv-fila" :class="{ sel: seleccion[l.order_item_id] }" :data-linea="l.order_item_id">
                                            <input type="checkbox" class="pv-check" :checked="!! seleccion[l.order_item_id]" @change="alternar(l)" :aria-label="l.nombre">
                                            <div class="pv-cuerpo">
                                                <p class="pv-nombre">@{{ l.nombre }}</p>
                                                <p class="pv-meta">@{{ l.sku }} · @{{ l.pedido }} · @{{ textos.p1.entregado_el }} @{{ l.fecha_entrega }}</p>
                                                <p class="pv-meta">
                                                    <span class="lg-pill" :class="l.dentro_de_plazo ? 'lg-pill--verde' : 'lg-pill--amarillo'">@{{ l.dentro_de_plazo ? textos.p1.dentro_plazo : textos.p1.fuera_plazo }}</span>
                                                    · @{{ textos.p1.precio_hist }} @{{ mon(l.valor_unitario) }} · <b>@{{ l.devolvible }}</b> @{{ textos.p1.devolvible }}
                                                    <span v-if="i === 0 && lineas.length > 1" class="lg-pill lg-pill--azul">@{{ textos.p1.sugerido }}</span>
                                                </p>
                                            </div>
                                            <div v-if="seleccion[l.order_item_id]" class="pv-paso">
                                                <button type="button" @click="cambiarCantidad(l, -1)" :disabled="seleccion[l.order_item_id] <= 1">−</button>
                                                <input type="number" inputmode="numeric" min="1" :max="l.devolvible" :value="seleccion[l.order_item_id]" @change="fijarCantidad(l, $event.target.value)">
                                                <button type="button" @click="cambiarCantidad(l, 1)" :disabled="seleccion[l.order_item_id] >= l.devolvible">+</button>
                                            </div>
                                        </div>
                                    </div>
                                </template>
                            </section>

                            {{-- ---- PASO 2: que hace ---- --}}
                            <section v-else-if="paso === 2" class="pv-pila" data-pv="paso-2">
                                <div class="pv-sec">
                                    <h4>@{{ textos.p2.que_hace }}</h4>
                                    <div class="pv-opciones">
                                        <button type="button" class="pv-opcion" :class="{ on: tipo === 'devolucion' }" @click="fijarTipo('devolucion')" data-tipo="devolucion">@{{ textos.p2.devolver }}</button>
                                        <button type="button" class="pv-opcion" :class="{ on: tipo === 'cambio' }" @click="fijarTipo('cambio')" data-tipo="cambio">@{{ textos.p2.cambiar }}</button>
                                    </div>
                                </div>

                                <div class="pv-sec">
                                    <label class="lg-caption" for="pv-cat">@{{ textos.p2.categoria }}</label>
                                    <select id="pv-cat" class="lg-input" style="min-height: 44px" v-model="categoria">
                                        <option v-for="c in categoriasDisponibles" :key="c" :value="c">@{{ textos.categoria[c] }}</option>
                                    </select>
                                    <p v-if="fueraDePlazoLocal && categoriaSujeta" class="pv-aviso mt-2">@{{ textos.p1.fuera_plazo }} · @{{ textos.p4.requiere_aprobacion }}</p>

                                    <label class="lg-caption mt-3" style="display: block" for="pv-motivo">@{{ textos.p2.motivo }}</label>
                                    <textarea id="pv-motivo" class="pv-area" v-model="motivo" maxlength="500" :placeholder="textos.p2.motivo_ph" data-pv="motivo"></textarea>
                                </div>

                                <div class="pv-sec">
                                    <h4>@{{ textos.p2.canal }}</h4>
                                    <div class="pv-opciones">
                                        <button type="button" class="pv-opcion" :class="{ on: canal === 'mostrador' }" @click="canal = 'mostrador'" data-canal="mostrador">@{{ textos.p2.mostrador }}</button>
                                        <button type="button" class="pv-opcion" :class="{ on: canal === 'envio' }" @click="canal = 'envio'" data-canal="envio">@{{ textos.p2.envio }}</button>
                                    </div>
                                    <p v-if="canal === 'envio'" class="lg-sub mt-2">@{{ textos.p2.envio_nota }}</p>
                                </div>

                                <div v-if="canal === 'mostrador'" class="pv-sec">
                                    <h4>@{{ textos.p2.estado_fisico }}</h4>
                                    <div v-for="s in seleccionadas" :key="s.l.order_item_id" class="pv-fila">
                                        <div class="pv-cuerpo">
                                            <p class="pv-nombre">@{{ s.l.nombre }} · @{{ s.cantidad }} u.</p>
                                            <div class="pv-dos mt-2">
                                                <div><label class="lg-caption">@{{ textos.p2.defectuosa }}</label>
                                                    <div class="pv-paso"><button type="button" @click="cambiarNovedad(s, -1)" :disabled="(fisico[s.l.order_item_id].novedad || 0) <= 0">−</button><input type="number" readonly :value="fisico[s.l.order_item_id].novedad || 0"><button type="button" @click="cambiarNovedad(s, 1)" :disabled="(fisico[s.l.order_item_id].novedad || 0) >= s.cantidad">+</button></div>
                                                </div>
                                                <div v-if="(fisico[s.l.order_item_id].novedad || 0) > 0">
                                                    <label class="lg-caption">@{{ textos.p2.motivo_defecto }}</label>
                                                    <select class="lg-input" style="min-height: 44px" v-model="fisico[s.l.order_item_id].motivo_codigo"><option value="">—</option><option v-for="d in defectos" :key="d.codigo" :value="d.codigo">@{{ d.nombre }}</option></select>
                                                </div>
                                            </div>
                                            <p class="pv-meta mt-1">@{{ textos.p2.apta }}: @{{ s.cantidad - (fisico[s.l.order_item_id].novedad || 0) }} · @{{ textos.p2.defectuosa }}: @{{ fisico[s.l.order_item_id].novedad || 0 }}</p>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            {{-- ---- PASO 3: prenda nueva (solo cambio) ---- --}}
                            <section v-else-if="paso === 3" class="pv-pila" data-pv="paso-3">
                                <div class="pv-progreso" :class="{ listo: unidadesNuevas === unidades }" data-pv="progreso">
                                    <span>@{{ textos.p3.progreso.replace(':n', unidadesNuevas).replace(':total', unidades) }}</span>
                                    <b>@{{ unidadesNuevas === unidades ? textos.p3.completo : (unidadesNuevas < unidades ? textos.p3.faltan.replace(':n', unidades - unidadesNuevas) : textos.p3.sobran.replace(':n', unidadesNuevas - unidades)) }}</b>
                                </div>

                                <article v-for="sel in seleccionadas" :key="sel.l.order_item_id" class="pv-cambio" :data-cambio="sel.l.order_item_id">
                                    <header class="pv-cambio-cab">
                                        <span class="pv-punto" :style="{ background: tono(sel.l.nombre) }"></span>
                                        <div class="pv-cuerpo">
                                            <p class="pv-cambio-etq">@{{ textos.p3.devuelve }} @{{ sel.cantidad }}</p>
                                            <p class="pv-item-nombre">@{{ sel.l.nombre }}</p>
                                        </div>
                                    </header>

                                    <div v-if="elegidas(sel.l.order_item_id).length" class="pv-lleva">
                                        <p class="pv-cambio-etq">@{{ textos.p3.se_lleva }}</p>
                                        <div v-for="x in elegidas(sel.l.order_item_id)" :key="x.v.product_id" class="pv-lleva-fila" :data-elegida="x.v.product_id">
                                            <span class="pv-punto" :style="{ background: tono(x.v.nombre) }"></span>
                                            <p class="pv-cuerpo pv-item-nombre">@{{ x.v.nombre }}</p>
                                            <div class="pv-paso">
                                                <button type="button" @click="mover(sel.l.order_item_id, x.v, -1)" :aria-label="textos.p3.quitar">−</button>
                                                <input type="number" readonly :value="x.cantidad">
                                                <button type="button" @click="mover(sel.l.order_item_id, x.v, 1)" :disabled="libre(x.v) < 1">+</button>
                                            </div>
                                        </div>
                                    </div>

                                    <template v-if="opcionesLinea[sel.l.product_id]">
                                        <template v-if="opcionesLinea[sel.l.product_id].colores.length">
                                            <p class="pv-pregunta">@{{ textos.p3.que_color }}</p>
                                            <div class="pv-colores">
                                                <button v-for="c in opcionesLinea[sel.l.product_id].colores" :key="c.padre_id" type="button" class="pv-color" :class="{ on: colorElegido[sel.l.order_item_id] === c.padre_id }" :disabled="c.stock < 1" @click="elegirColor(sel.l.order_item_id, c.padre_id)" :data-color="c.padre_id">
                                                    <span class="pv-punto" :style="{ background: tono(c.color) }"></span>@{{ c.color }}<small v-if="c.actual">@{{ textos.p3.mismo }}</small>
                                                </button>
                                            </div>
                                        </template>
                                        <p v-else class="lg-sub mt-2">@{{ textos.p3.sin_colores }}</p>

                                        <template v-if="colorElegido[sel.l.order_item_id]">
                                            <p class="pv-pregunta">@{{ textos.p3.que_talla }}</p>
                                            <p v-if="! tallasPorColor[colorElegido[sel.l.order_item_id]]" class="lg-sub">@{{ textos.acc.cargando }}</p>
                                            <div v-else class="pv-tallas">
                                                <button v-for="v in tallasPorColor[colorElegido[sel.l.order_item_id]]" :key="v.product_id" type="button" class="pv-talla" :class="{ on: (asignado[sel.l.order_item_id] || {})[v.product_id], misma: talla(v) === opcionesLinea[sel.l.product_id].talla }" :disabled="libre(v) < 1" @click="agregar(sel.l.order_item_id, v, sel.cantidad)" :data-variante="v.product_id">
                                                    <b>@{{ talla(v) }}</b>
                                                    <small>@{{ v.stock_vendible > 0 ? textos.p3.hay.replace(':n', v.stock_vendible) : textos.p3.sin_stock }}</small>
                                                </button>
                                            </div>
                                            <p v-if="tallasPorColor[colorElegido[sel.l.order_item_id]] && tallasPorColor[colorElegido[sel.l.order_item_id]].length" class="pv-meta mt-2">@{{ textos.p3.precio }}: <b>@{{ mon(tallasPorColor[colorElegido[sel.l.order_item_id]][0].precio_unitario) }}</b></p>
                                            <button v-if="seleccionadas.some(o => ! elegidas(o.l.order_item_id).length) && seleccionadas.length > 1" type="button" class="lg-btn mt-2" style="min-height: 40px" @click="colorParaTodas(sel.l.order_item_id)" data-pv="color-todas">@{{ textos.p3.todas }}</button>
                                        </template>
                                    </template>
                                    <p v-else class="lg-sub mt-2">@{{ textos.acc.cargando }}</p>
                                </article>

                                <details class="pv-sec pv-detalle-otra">
                                    <summary>@{{ textos.p3.otra_prenda }}</summary>
                                    <input type="search" class="lg-input mt-2" style="min-height: 44px" v-model="busqueda" :placeholder="textos.p3.buscar" @input="buscarVariantes" data-pv="buscar-variante" autocomplete="off">
                                    <p v-if="cargandoVar" class="lg-sub mt-2">@{{ textos.acc.cargando }}</p>
                                    <p v-else-if="busqueda.trim().length >= 2 && ! variantes.length" class="lg-sub mt-2">@{{ textos.p3.sin_resultados }}</p>
                                    <div v-for="v in variantes" :key="v.product_id" class="pv-lleva-fila">
                                        <span class="pv-punto" :style="{ background: tono(v.nombre) }"></span>
                                        <p class="pv-cuerpo pv-item-nombre">@{{ v.nombre }}<span class="pv-meta" style="display: block">@{{ mon(v.precio_unitario) }} · @{{ textos.p3.hay.replace(':n', v.stock_vendible) }}</span></p>
                                        <button type="button" class="lg-btn lg-btn--ok" style="min-height: 40px" :disabled="libre(v) < 1" @click="agregar('extra', v, 1)">@{{ textos.p3.agregar }}</button>
                                    </div>
                                </details>

                                <div v-if="elegidas('extra').length" class="pv-cambio">
                                    <p class="pv-cambio-etq">@{{ textos.p3.otras_elegidas }}</p>
                                    <div v-for="x in elegidas('extra')" :key="x.v.product_id" class="pv-lleva-fila">
                                        <span class="pv-punto" :style="{ background: tono(x.v.nombre) }"></span>
                                        <p class="pv-cuerpo pv-item-nombre">@{{ x.v.nombre }}</p>
                                        <div class="pv-paso">
                                            <button type="button" @click="mover('extra', x.v, -1)">−</button>
                                            <input type="number" readonly :value="x.cantidad">
                                            <button type="button" @click="mover('extra', x.v, 1)" :disabled="libre(x.v) < 1">+</button>
                                        </div>
                                    </div>
                                </div>
                            </section>

                            {{-- ---- PASO 4: confirmar ---- --}}
                            <section v-else-if="paso === 4" class="pv-pila" data-pv="paso-4">
                                <p v-if="calculando" class="lg-sub">@{{ textos.p4.calculando }}</p>
                                <div v-if="errorPrev" class="pv-aviso error" data-pv="error-previsualizar">@{{ errorPrev }}</div>

                                <template v-if="vista && ! calculando">
                                    {{-- 1. La respuesta primero: ¿se cobra, no se cobra o queda a favor? --}}
                                    <div class="pv-veredicto" :class="veredicto.clase" data-pv="veredicto">
                                        <div class="pv-veredicto-icono" aria-hidden="true">@{{ veredicto.icono }}</div>
                                        <div style="min-width: 0">
                                            <p class="pv-veredicto-titulo">@{{ veredicto.titulo }}</p>
                                            <p class="pv-veredicto-sub">@{{ veredicto.sub }}</p>
                                        </div>
                                        <p v-if="veredicto.monto !== null" class="pv-veredicto-monto" data-pv="veredicto-monto">@{{ mon(veredicto.monto) }}</p>
                                    </div>

                                    {{-- 2. Qué devuelve y qué se lleva --}}
                                    <div class="pv-swap" :class="{ solo: ! vista.inventario.sale.length }" data-pv="inventario">
                                        <div class="pv-swap-col entra">
                                            <p class="pv-swap-titulo"><span aria-hidden="true">↩</span> @{{ textos.p4.devuelve }}<small>@{{ textos.p4.devuelve_sub }}</small></p>
                                            <div v-for="e in vista.inventario.entra" :key="'e' + e.order_item_id" class="pv-item">
                                                <span class="pv-qty">@{{ e.cantidad }}</span>
                                                <div class="pv-cuerpo">
                                                    <p class="pv-item-nombre">@{{ e.nombre || e.sku }}</p>
                                                    <p class="pv-meta">@{{ e.sku }} · @{{ textos.p4.del_pedido.replace(':p', e.pedido) }}</p>
                                                </div>
                                                <b class="pv-num">@{{ mon(e.valor) }}</b>
                                            </div>
                                            <div class="pv-swap-total"><span>@{{ textos.p4.total }}</span><b>@{{ mon(vista.financiero.valor_historico_devuelto) }}</b></div>
                                        </div>

                                        <template v-if="vista.inventario.sale.length">
                                            <div class="pv-swap-flecha" aria-hidden="true">⇄</div>
                                            <div class="pv-swap-col sale">
                                                <p class="pv-swap-titulo"><span aria-hidden="true">↪</span> @{{ textos.p4.se_lleva }}<small>@{{ textos.p4.se_lleva_sub }}</small></p>
                                                <div v-for="x in vista.inventario.sale" :key="'s' + x.product_id" class="pv-item">
                                                    <span class="pv-qty">@{{ x.cantidad }}</span>
                                                    <div class="pv-cuerpo">
                                                        <p class="pv-item-nombre">@{{ x.nombre || x.sku }}</p>
                                                        <p class="pv-meta">@{{ x.sku }} · <span :class="x.stock_suficiente ? 'pv-ok' : 'pv-mal'">@{{ textos.p4.disponibles.replace(':n', x.stock_vendible) }}</span></p>
                                                    </div>
                                                    <b class="pv-num">@{{ mon(x.valor) }}</b>
                                                </div>
                                                <div class="pv-swap-total"><span>@{{ textos.p4.total }}</span><b>@{{ mon(vista.financiero.valor_prendas_nuevas) }}</b></div>
                                            </div>
                                        </template>
                                    </div>

                                    {{-- 3. Cuentas claras (como un recibo) --}}
                                    <div class="pv-sec" data-pv="financiero">
                                        <h4>@{{ textos.p4.cuentas }}</h4>
                                        {{-- Cambio con pedido de origen SIN pagar (o pagado en parte): lo devuelto no es saldo a favor,
                                             baja la deuda de ese pedido. Se muestra la DIFERENCIA neta (lo que de verdad debe de mas), no el
                                             pedido nuevo completo. Solo presentacion: los montos salen de la vista previa del servidor. --}}
                                        <template v-if="tipo === 'cambio' && descuentoDeuda > 0">
                                            <div class="pv-recibo"><span>@{{ textos.p4.vale_nuevo }}</span><b>@{{ mon(vista.financiero.valor_prendas_nuevas) }}</b></div>
                                            <div v-if="vista.financiero.credito_aplicable > 0" class="pv-recibo menos"><span>@{{ textos.p4.se_usa_credito }}</span><b>− @{{ mon(vista.financiero.credito_aplicable) }}</b></div>
                                            <div v-for="o in origenesQueBajan" :key="'d' + o.order_id" class="pv-recibo menos" data-pv="descuento-deuda"><span>@{{ textos.p4.se_descuenta_deuda.replace(':p', o.pedido) }}</span><b>− @{{ mon(o.saldo_antes - o.saldo_despues) }}</b></div>
                                            <div v-if="vista.financiero.flete_adicional > 0" class="pv-recibo"><span>@{{ textos.p4.flete }}</span><b>+ @{{ mon(vista.financiero.flete_adicional) }}</b></div>
                                            <div class="pv-recibo total"><span>@{{ diferenciaNeta >= 0 ? textos.p4.diferencia_cambio : textos.p4.deuda_total_baja }}</span><b data-pv="diferencia-neta">@{{ mon(Math.abs(diferenciaNeta)) }}</b></div>
                                            <p class="pv-nota" data-pv="explicacion-deuda">
                                                <template v-for="o in origenesQueBajan" :key="'n' + o.order_id">@{{ textos.p4.pedido_baja.replace(':p', o.pedido).replace(':antes', mon(o.saldo_antes)).replace(':despues', mon(o.saldo_despues)) }} · </template>@{{ textos.p4.cambio_suma.replace(':monto', mon(vista.financiero.saldo_pendiente_cambio)) }} · <b>@{{ diferenciaNeta >= 0 ? textos.p4.en_total_debe_mas.replace(':monto', mon(diferenciaNeta)) : textos.p4.en_total_debe_menos.replace(':monto', mon(-diferenciaNeta)) }}</b>
                                            </p>
                                        </template>
                                        <template v-else-if="tipo === 'cambio'">
                                            <div class="pv-recibo"><span>@{{ textos.p4.vale_nuevo }}</span><b>@{{ mon(vista.financiero.valor_prendas_nuevas) }}</b></div>
                                            <div class="pv-recibo menos"><span>@{{ textos.p4.se_usa_credito }}</span><b>− @{{ mon(vista.financiero.credito_aplicable) }}</b></div>
                                            <div v-if="vista.financiero.flete_adicional > 0" class="pv-recibo"><span>@{{ textos.p4.flete }}</span><b>+ @{{ mon(vista.financiero.flete_adicional) }}</b></div>
                                            <div class="pv-recibo total"><span>@{{ textos.p4.cobrar_ahora }}</span><b data-pv="saldo-cambio">@{{ mon(vista.financiero.saldo_pendiente_cambio) }}</b></div>
                                        </template>
                                        <template v-else>
                                            <div class="pv-recibo"><span>@{{ textos.p4.vale_devuelto }}</span><b>@{{ mon(vista.financiero.valor_historico_devuelto) }}</b></div>
                                            <div v-for="o in vista.financiero.pedidos_origen" :key="'r' + o.order_id" class="pv-recibo"><span>@{{ textos.p4.debia.replace(':p', o.pedido) }}</span><b>@{{ mon(o.saldo_antes) }} → @{{ mon(o.saldo_despues) }}</b></div>
                                            <div class="pv-recibo total"><span>@{{ textos.p4.credito_real }}</span><b data-pv="credito-real">@{{ mon(vista.financiero.credito_real_generado) }}</b></div>
                                        </template>

                                        <details class="pv-detalle">
                                            <summary>@{{ textos.p4.ver_detalle }}</summary>
                                            <div class="pv-kv"><span>@{{ textos.p4.valor_devuelto }}</span><b>@{{ mon(vista.financiero.valor_historico_devuelto) }}</b></div>
                                            <template v-for="o in vista.financiero.pedidos_origen" :key="o.order_id">
                                                <div class="pv-kv"><span>@{{ textos.p4.pagos }} · @{{ o.pedido }}</span><b>@{{ mon(o.pagos_confirmados) }}</b></div>
                                                <div class="pv-kv"><span>@{{ textos.p4.saldo_antes }}</span><b>@{{ mon(o.saldo_antes) }}</b></div>
                                                <div class="pv-kv"><span>@{{ textos.p4.saldo_despues }}</span><b>@{{ mon(o.saldo_despues) }}</b></div>
                                            </template>
                                            <div class="pv-kv"><span>@{{ textos.p4.credito_real }}</span><b>@{{ mon(vista.financiero.credito_real_generado) }}</b></div>
                                            <template v-if="tipo === 'cambio'">
                                                <div class="pv-kv"><span>@{{ textos.p4.diferencia }}</span><b>@{{ mon(vista.financiero.diferencia_comercial) }}</b></div>
                                                <p class="pv-meta">@{{ textos.p4.diferencia_ayuda }}</p>
                                                <div v-if="vista.financiero.credito_sobrante > 0" class="pv-kv"><span>@{{ textos.p4.credito_sobrante }}</span><b>@{{ mon(vista.financiero.credito_sobrante) }}</b></div>
                                            </template>
                                        </details>
                                    </div>

                                    <div v-for="a in vista.advertencias" :key="a.codigo + (a.sku || '')" class="pv-aviso" :class="{ info: a.codigo === 'deuda_otros_pedidos' }" :data-aviso="a.codigo"><b v-if="a.codigo === 'deuda_otros_pedidos'">ⓘ </b>@{{ a.codigo === 'deuda_otros_pedidos' ? textos.p4.deuda_otros_monto.replace(':monto', mon(a.monto)) : a.detalle }}</div>

                                    <label v-if="hayConteo" class="flex items-start gap-2 text-sm" data-pv="confirmar-conteo"><input type="checkbox" class="pv-check" v-model="confirmarConteo"> @{{ textos.p4.conteo }}</label>

                                    <div v-if="vista.requiere_aprobacion" class="pv-aviso" data-pv="requiere-aprobacion">@{{ textos.p4.requiere_aprobacion }}</div>

                                    <div v-if="! vista.requiere_aprobacion && canal === 'mostrador'" class="pv-sec pv-opciones-final">
                                        <h4>@{{ textos.p4.que_hacemos }}</h4>
                                        <label class="flex items-start gap-2 text-sm"><input type="checkbox" class="pv-check" v-model="recibirAhora" data-pv="recibir-ahora"> @{{ textos.p4.recibir_ahora }}</label>
                                        <template v-if="tipo === 'cambio' && recibirAhora">
                                            <p class="lg-sub mt-2">@{{ textos.p4.cambio_requiere_permisos }}</p>
                                            <template v-if="montoCobro > 0">
                                                <label class="flex items-start gap-2 text-sm mt-2"><input type="checkbox" class="pv-check" v-model="cobrar" data-pv="cobrar-ahora"> @{{ descuentoDeuda > 0 ? textos.p4.cobro_diferencia : textos.p4.cobro_ahora }} (@{{ mon(montoCobro) }})</label>
                                                <div v-if="cobrar" class="mt-2"><label class="lg-caption">@{{ textos.p4.medio }}</label>
                                                    <select class="lg-input" style="min-height: 44px" v-model="medio" data-pv="medio"><option v-for="m in medios" :key="m.codigo" :value="m.codigo">@{{ m.etiqueta }}</option></select></div>
                                            </template>
                                            <label v-if="puedeEntregarAhora" class="flex items-start gap-2 text-sm mt-2"><input type="checkbox" class="pv-check" v-model="entregarAhora" data-pv="entregar-ahora"> @{{ textos.p4.entregar }}</label>
                                            <p v-else-if="descuentoDeuda > 0 && vista.financiero.saldo_pendiente_cambio > 0" class="pv-meta mt-2" data-pv="entrega-despachos">@{{ textos.p4.entrega_por_despachos }}</p>
                                        </template>
                                    </div>
                                </template>

                                <div v-if="error" class="pv-aviso error" data-pv="error">@{{ error }}</div>
                            </section>

                            <div class="pv-barra" data-pv="barra">
                                <button type="button" class="lg-btn" @click="atras" :disabled="paso === 1 || enviando">@{{ textos.paso.atras }}</button>
                                <button v-if="paso < 4" type="button" class="lg-btn lg-btn--ok" @click="siguiente" :disabled="! puedeSeguir" data-pv="siguiente">@{{ textos.paso.siguiente }}</button>
                                <button v-else type="button" class="lg-btn lg-btn--ok" @click="confirmar" :disabled="! puedeConfirmar || enviando" data-pv="confirmar">@{{ textoConfirmar }}</button>
                            </div>
                        </template>

                        {{-- ============================ DETALLE ============================ --}}
                        <template v-else-if="modo === 'ver'">
                            <p v-if="! detalle && ! error" class="lg-sub">@{{ textos.acc.cargando }}</p>
                            <div v-if="error" class="pv-aviso error" data-pv="error">@{{ error }}</div>

                            <template v-if="detalle">
                                <div class="flex flex-wrap gap-2" data-pv="estados">
                                    <span class="lg-pill lg-pill--punto lg-pill--azul">@{{ textos.estado[detalle.estado] }}</span>
                                    <span class="lg-pill lg-pill--gris">@{{ textos.tipo[detalle.tipo] }} · @{{ textos.categoria[detalle.categoria] }}</span>
                                    <span v-if="detalle.revision_fiscal === 'pendiente_revision'" class="lg-pill lg-pill--amarillo">@{{ textos.fiscal.pendiente_revision }}</span>
                                </div>

                                <div class="pv-sec">
                                    <div class="pv-kv"><span>@{{ textos.det.cliente }}</span><b>@{{ detalle.cliente.nombre }}</b></div>
                                    <div class="pv-kv"><span>@{{ textos.det.motivo }}</span><b style="max-width: 60%">@{{ detalle.motivo }}</b></div>
                                    <div v-if="detalle.pedido_cambio" class="pv-kv"><span>@{{ textos.det.pedido_cambio }}</span><b>@{{ detalle.pedido_cambio }}</b></div>
                                </div>

                                <div class="pv-sec">
                                    <h4>@{{ textos.det.lineas }}</h4>
                                    <table class="pv-tabla-mini"><thead><tr><th>SKU</th><th>Pedido</th><th class="der">Cant.</th><th class="der">@{{ textos.det.recibidas }}</th><th class="der">$</th></tr></thead>
                                        <tbody><tr v-for="l in detalle.lineas" :key="l.id"><td>@{{ l.sku }}</td><td>@{{ l.pedido }}</td><td class="der">@{{ l.cantidad }}</td><td class="der">@{{ l.recibidas === null ? '—' : l.aptas + ' ' + textos.det.aptas + ' / ' + l.novedad + ' ' + textos.det.novedad }}</td><td class="der">@{{ mon(l.valor_devuelto === null ? l.valor_unitario * l.cantidad : l.valor_devuelto) }}</td></tr></tbody></table>
                                </div>

                                <div v-if="detalle.salidas.length" class="pv-sec">
                                    <h4>@{{ textos.det.salidas }}</h4>
                                    <div v-for="s in detalle.salidas" :key="s.product_id" class="pv-kv"><span>@{{ s.cantidad }} × @{{ s.sku }}</span><b>@{{ mon(s.precio_unitario * s.cantidad) }}</b></div>
                                </div>

                                <div v-if="detalle.financiero && detalle.financiero.cambio" class="pv-sec" data-pv="resumen-cambio">
                                    <div class="pv-kv"><span>@{{ textos.det.cuenta_devuelve }} (@{{ detalle.lineas.reduce((a, l) => a + (l.recibidas === null ? l.cantidad : l.recibidas), 0) }} u.)</span><b>@{{ mon(detalle.financiero.valor_devuelto) }}</b></div>
                                    <div class="pv-kv"><span>@{{ textos.det.cuenta_se_lleva }} (@{{ detalle.salidas.reduce((a, s) => a + s.cantidad, 0) }} u.)</span><b>@{{ mon(detalle.financiero.cambio.total_cambio) }}</b></div>
                                    <div class="pv-kv"><span>@{{ textos.det.cuenta_diferencia }}</span><b>@{{ mon(detalle.financiero.cambio.diferencia_comercial) }}</b></div>
                                    <div class="pv-kv"><span>@{{ textos.det.credito_aplicado }}</span><b>@{{ mon(detalle.financiero.cambio.credito_aplicado) }}</b></div>
                                    <div class="pv-kv"><span>@{{ textos.det.saldo_cambio }}</span><b>@{{ mon(detalle.financiero.cambio.saldo_pendiente) }}</b></div>
                                    <p v-if="detalle.financiero.cambio.credito_aplicado == 0 && detalle.financiero.valor_devuelto > 0" class="pv-meta mt-1">@{{ textos.det.cuenta_nota }}</p>
                                </div>

                                <div v-if="detalle.nota_fiscal" class="pv-aviso">@{{ textos.det.fiscal_nota }}: @{{ detalle.nota_fiscal }}</div>

                                <div class="pv-sec"><h4>@{{ textos.det.historial }}</h4>
                                    <div v-for="(e, i) in detalle.eventos" :key="i" class="pv-kv"><span>@{{ e.tipo }} <span class="pv-meta">· @{{ e.actor }}</span></span><b>@{{ e.en }}</b></div></div>

                                {{-- Acciones segun estado y permisos (el servidor las vuelve a validar). --}}
                                <div v-if="accion" class="pv-sec" data-pv="panel-accion">
                                    <h4>@{{ textos.acc[accion] }}</h4>
                                    <template v-if="accion === 'recibir'">
                                        <p class="lg-sub mb-2">@{{ textos.p2.recibir_nota }}</p>
                                        <div v-for="l in detalle.lineas" :key="l.id" class="pv-fila">
                                            <div class="pv-cuerpo">
                                                <p class="pv-nombre">@{{ l.sku }} · @{{ l.cantidad }} u.</p>
                                                <div class="pv-dos mt-2">
                                                    <div><label class="lg-caption">@{{ textos.p2.defectuosa }}</label>
                                                        <div class="pv-paso"><button type="button" @click="cambiarDanadas(l, -1)" :disabled="(danadas[l.id] || {}).n <= 0">−</button><input type="number" readonly :value="(danadas[l.id] || {}).n || 0"><button type="button" @click="cambiarDanadas(l, 1)" :disabled="(danadas[l.id] || {}).n >= l.cantidad">+</button></div>
                                                    </div>
                                                    <div v-if="((danadas[l.id] || {}).n || 0) > 0">
                                                        <label class="lg-caption">@{{ textos.p2.motivo_defecto }}</label>
                                                        <select class="lg-input" style="min-height: 44px" v-model="danadas[l.id].motivo"><option value="">—</option><option v-for="d in defectos" :key="d.codigo" :value="d.codigo">@{{ d.nombre }}</option></select>
                                                    </div>
                                                </div>
                                                <p class="pv-meta mt-1">@{{ textos.p2.apta }}: @{{ l.cantidad - ((danadas[l.id] || {}).n || 0) }} · @{{ textos.p2.defectuosa }}: @{{ (danadas[l.id] || {}).n || 0 }}</p>
                                            </div>
                                        </div>
                                    </template>
                                    <textarea v-if="accion !== 'recibir' && accion !== 'completar'" class="pv-area" v-model="motivoAccion" maxlength="500" :placeholder="textos.acc.motivo" data-pv="motivo-accion"></textarea>
                                    <template v-if="accion === 'completar'">
                                        <div v-if="detalle.financiero && detalle.financiero.pedidos" class="lg-sub mb-2">@{{ textos.p4.cambio_requiere_permisos }}</div>
                                        <label class="lg-caption">@{{ textos.p4.medio }}</label>
                                        <select class="lg-input" style="min-height: 44px" v-model="medio"><option value="">—</option><option v-for="m in medios" :key="m.codigo" :value="m.codigo">@{{ m.etiqueta }}</option></select>
                                        <label class="flex items-start gap-2 text-sm mt-2"><input type="checkbox" class="pv-check" v-model="entregarAhora"> @{{ textos.p4.entregar }}</label>
                                    </template>
                                    <label v-if="hayConteoDetalle" class="flex items-start gap-2 text-sm mt-2"><input type="checkbox" class="pv-check" v-model="confirmarConteo"> @{{ textos.p4.conteo }}</label>
                                    <div class="pv-barra"><button type="button" class="lg-btn" @click="accion = null" :disabled="enviando">@{{ textos.acc.cancelar }}</button><button type="button" class="lg-btn lg-btn--ok" @click="ejecutarAccion" :disabled="enviando" data-pv="ejecutar">@{{ textos.acc.confirmar }}</button></div>
                                </div>

                                <div v-else class="flex flex-wrap gap-2" data-pv="acciones">
                                    <button v-if="permisos.registrar && detalle.estado === 'pendiente_recepcion'" type="button" class="lg-btn lg-btn--ok" style="min-height: 44px" @click="abrirAccion('recibir')" data-accion="recibir">@{{ textos.acc.recibir }}</button>
                                    <button v-if="permisos.registrar && detalle.estado === 'recibida' && detalle.tipo === 'cambio'" type="button" class="lg-btn lg-btn--ok" style="min-height: 44px" @click="abrirAccion('completar')" data-accion="completar">@{{ textos.acc.completar }}</button>
                                    <button v-if="permisos.aprobar && detalle.estado === 'pendiente_aprobacion'" type="button" class="lg-btn lg-btn--ok" style="min-height: 44px" @click="abrirAccion('aprobar')" data-accion="aprobar">@{{ textos.acc.aprobar }}</button>
                                    <button v-if="permisos.aprobar && detalle.estado === 'pendiente_aprobacion'" type="button" class="lg-btn lg-btn--no" style="min-height: 44px" @click="abrirAccion('rechazar')" data-accion="rechazar">@{{ textos.acc.rechazar }}</button>
                                    <button v-if="permisos.aprobar && detalle.revision_fiscal === 'pendiente_revision'" type="button" class="lg-btn lg-btn--aviso" style="min-height: 44px" @click="abrirAccion('fiscal')" data-accion="fiscal">@{{ textos.acc.fiscal }}</button>
                                    <button v-if="permisos.anular && ['pendiente_aprobacion', 'pendiente_recepcion', 'recibida', 'completada'].includes(detalle.estado)" type="button" class="lg-btn lg-btn--no" style="min-height: 44px" @click="abrirAccion('anular')" data-accion="anular">@{{ textos.acc.anular }}</button>
                                </div>
                            </template>
                        </template>
                    </div>
                </x-slot:content>
            </x-admin::drawer>
        </div>
    </script>

    <script type="module">
        app.component('v-posventa', {
            template: '#v-posventa-template',

            props: ['urlClientes', 'urlDevolvibles', 'urlVariantes', 'urlPrevisualizar', 'urlGuardar', 'urlDetalle', 'urlRecibir', 'urlCompletar', 'urlAprobar', 'urlRechazar', 'urlAnular', 'urlFiscal', 'textos', 'permisos', 'defectos', 'medios', 'plazo'],

            data() {
                return {
                    modo: 'nueva', paso: 1, resultado: null, error: null, enviando: false, clave: null,
                    q: '', clientes: [], buscando: false, cliente: null,
                    filtro: '', lineas: [], cargandoLineas: false, seleccion: {}, fisico: {},
                    tipo: 'devolucion', categoria: 'devolucion_comercial', canal: 'mostrador', motivo: '',
                    busqueda: '', variantes: [], cargandoVar: false, salidas: {}, salidasInfo: {}, aviso: null, asignado: {}, colorElegido: {}, opcionesLinea: {}, tallasPorColor: {},
                    vista: null, calculando: false, errorPrev: null,
                    confirmarConteo: false, danadas: {}, recibirAhora: true, cobrar: false, medio: '', entregarAhora: true,
                    detalle: null, accion: null, motivoAccion: '', temporizador: null, temporizadorVar: null,
                };
            },

            computed: {
                pasos() { return this.tipo === 'cambio' ? [1, 2, 3, 4] : [1, 2, 4]; },
                seleccionadas() { return this.lineas.filter(l => this.seleccion[l.order_item_id]).map(l => ({ l, cantidad: this.seleccion[l.order_item_id] })); },
                unidades() { return this.seleccionadas.reduce((t, s) => t + s.cantidad, 0); },
                valorUnitarioDevuelto() { const u = this.unidades; return u ? this.seleccionadas.reduce((t, s) => t + s.l.valor_unitario * s.cantidad, 0) / u : 0; },
                fueraDePlazoLocal() { return this.seleccionadas.some(s => ! s.l.dentro_de_plazo); },
                categoriaSujeta() { return ['devolucion_comercial', 'cambio_comercial'].includes(this.categoria); },
                categoriasDisponibles() {
                    return this.tipo === 'cambio' ? ['cambio_comercial', 'garantia', 'error_despacho'] : ['devolucion_comercial', 'garantia', 'retracto', 'error_despacho'];
                },
                hayConteo() { return !! (this.vista && this.vista.advertencias.some(a => a.codigo === 'conteo_posterior')); },
                hayConteoDetalle() { return this.accion === 'recibir'; },
                unidadesNuevas() { return Object.values(this.salidas).reduce((t, n) => t + n, 0); },
                puedeSeguir() { return this.completo(this.paso); },
                fisicoCompleto() {
                    return this.canal !== 'mostrador' || this.seleccionadas.every(s => ! (this.fisico[s.l.order_item_id] && this.fisico[s.l.order_item_id].novedad > 0) || this.fisico[s.l.order_item_id].motivo_codigo);
                },
                puedeConfirmar() {
                    if (! this.vista || this.calculando || this.errorPrev) return false;
                    if (this.hayConteo && ! this.confirmarConteo) return false;
                    if (this.tipo === 'cambio' && this.vista.inventario.sale.some(s => ! s.stock_suficiente)) return false;
                    return true;
                },
                /** Pedidos de origen cuya deuda baja con la devolucion (la parte de lo devuelto que NO fue pagada). */
                origenesQueBajan() {
                    const f = this.vista ? this.vista.financiero : null;
                    return f ? (f.pedidos_origen || []).filter(o => o.saldo_antes - o.saldo_despues > 0.004) : [];
                },
                /** Cuanto de lo devuelto se descuenta de deuda en vez de quedar a favor. */
                descuentoDeuda() {
                    return Math.round(this.origenesQueBajan.reduce((x, o) => x + (o.saldo_antes - o.saldo_despues), 0) * 100) / 100;
                },
                /** Lo que el cliente queda debiendo DE MAS en total con el cambio (negativo = su deuda total baja). */
                diferenciaNeta() {
                    const f = this.vista ? this.vista.financiero : null;
                    return f ? Math.round((f.saldo_pendiente_cambio - this.descuentoDeuda) * 100) / 100 : 0;
                },
                /** Monto que se ofrece cobrar en el acto: la diferencia neta si lo devuelto bajo deuda; si no, el saldo del cambio. */
                montoCobro() {
                    const f = this.vista ? this.vista.financiero : null;
                    if (! f || f.saldo_pendiente_cambio <= 0) return 0;
                    return this.descuentoDeuda > 0 ? Math.max(0, Math.min(this.diferenciaNeta, f.saldo_pendiente_cambio)) : f.saldo_pendiente_cambio;
                },
                /** El servidor solo entrega en mostrador con el pedido del cambio en 0: con cobro parcial no se ofrece. */
                puedeEntregarAhora() {
                    const f = this.vista ? this.vista.financiero : null;
                    if (! f) return false;
                    return f.saldo_pendiente_cambio <= 0 || (this.cobrar && this.montoCobro >= f.saldo_pendiente_cambio - 0.004);
                },
                veredicto() {
                    const f = this.vista ? this.vista.financiero : null, t = this.textos.p4;
                    if (! f) return { clase: 'neutro', icono: '', titulo: '', sub: '', monto: null };
                    if (this.tipo === 'cambio' && this.descuentoDeuda > 0 && f.saldo_pendiente_cambio > 0) {
                        const n = this.diferenciaNeta;
                        if (n > 0) return { clase: 'cobrar', icono: '$', titulo: t.veredicto_diferencia, sub: t.veredicto_diferencia_sub, monto: n };
                        if (n < 0) return { clase: 'ok', icono: '↓', titulo: t.veredicto_parejo, sub: t.veredicto_deuda_baja_sub.replace(':monto', this.mon(-n)), monto: null };
                        return { clase: 'ok', icono: '✓', titulo: t.veredicto_parejo, sub: t.veredicto_parejo_sub, monto: null };
                    }
                    if (this.tipo === 'cambio') {
                        if (f.saldo_pendiente_cambio > 0) return { clase: 'cobrar', icono: '$', titulo: t.veredicto_cobrar, sub: t.veredicto_cobrar_sub, monto: f.saldo_pendiente_cambio };
                        if (f.credito_sobrante > 0) return { clase: 'favor', icono: '★', titulo: t.veredicto_parejo_favor, sub: t.veredicto_favor_sub, monto: f.credito_sobrante };
                        return { clase: 'ok', icono: '✓', titulo: t.veredicto_parejo, sub: t.veredicto_parejo_sub, monto: null };
                    }
                    if (f.credito_real_generado > 0) return { clase: 'favor', icono: '★', titulo: t.veredicto_favor, sub: t.veredicto_favor_sub, monto: f.credito_real_generado };
                    const antes = f.pedidos_origen.reduce((x, o) => x + o.saldo_antes, 0), despues = f.pedidos_origen.reduce((x, o) => x + o.saldo_despues, 0);
                    if (antes - despues > 0) return { clase: 'ok', icono: '↓', titulo: t.veredicto_descuento, sub: t.veredicto_descuento_sub.replace(':antes', this.mon(antes)).replace(':despues', this.mon(despues)), monto: antes - despues };
                    return { clase: 'ok', icono: '✓', titulo: t.veredicto_sin_efecto, sub: '', monto: null };
                },
                textoConfirmar() {
                    if (this.vista && this.vista.requiere_aprobacion) return this.textos.p4.solo_registrar;
                    if (this.canal === 'envio' || ! this.recibirAhora) return this.textos.p4.solo_registrar;
                    return this.tipo === 'cambio' ? this.textos.p4.confirmar_cambio : this.textos.p4.confirmar_devolucion;
                },
            },

            mounted() {
                document.addEventListener('click', e => {
                    const nueva = e.target.closest('[data-pv-nueva]');
                    const ver = e.target.closest('[data-pv-ver]');
                    if (nueva) { e.preventDefault(); this.abrirNueva(); }
                    if (ver) { e.preventDefault(); this.abrirDetalle(ver.getAttribute('data-pv-ver')); }
                });
            },

            methods: {
                mon(n) { return '$ ' + Math.round(Number(n) || 0).toLocaleString('es-CO'); },
                url(base, id) { return base.replace('__ID__', id); },
                mensaje(e) { return (e.response && e.response.data && e.response.data.mensaje) || this.textos.acc.error || 'Error'; },
                nuevaClave() { return 'pv-' + (window.crypto && crypto.randomUUID ? crypto.randomUUID() : Date.now() + '-' + Math.random().toString(16).slice(2)); },

                // ---------------------------------------------------------------- navegacion del drawer
                abrirNueva() { this.reiniciar(); this.modo = 'nueva'; this.$refs.drawer.open(); },
                nueva() { this.reiniciar(); this.modo = 'nueva'; },
                alCerrar() {},
                cerrarYRecargar() { window.location.reload(); },
                reiniciar() {
                    Object.assign(this.$data, {
                        modo: 'nueva', paso: 1, resultado: null, error: null, enviando: false, clave: this.nuevaClave(), q: '', clientes: [], buscando: false, cliente: null,
                        filtro: '', lineas: [], cargandoLineas: false, seleccion: {}, fisico: {}, tipo: 'devolucion', categoria: 'devolucion_comercial', canal: 'mostrador', motivo: '',
                        busqueda: '', variantes: [], cargandoVar: false, salidas: {}, salidasInfo: {}, aviso: null, asignado: {}, colorElegido: {}, opcionesLinea: {}, tallasPorColor: {}, vista: null, calculando: false, errorPrev: null,
                        confirmarConteo: false, recibirAhora: true, cobrar: false, medio: (this.medios[0] && this.medios[0].codigo) || '', entregarAhora: true,
                        detalle: null, accion: null, motivoAccion: '',
                    });
                },

                // ---------------------------------------------------------------- paso 1
                buscarClientes() {
                    clearTimeout(this.temporizador);
                    if (this.q.trim().length < 2) { this.clientes = []; return; }
                    this.temporizador = setTimeout(() => {
                        this.buscando = true;
                        this.$axios.get(this.urlClientes, { params: { q: this.q } }).then(r => { this.clientes = r.data.clientes; }).catch(e => { this.error = this.mensaje(e); }).finally(() => { this.buscando = false; });
                    }, 250);
                },
                elegirCliente(c) { this.cliente = c; this.clientes = []; this.cargarDevolvibles(); },
                cambiarCliente() { this.cliente = null; this.lineas = []; this.seleccion = {}; this.fisico = {}; this.asignado = {}; this.colorElegido = {}; this.opcionesLinea = {}; this.tallasPorColor = {}; this.salidas = {}; this.aviso = null; },
                cargarDevolvibles() {
                    clearTimeout(this.temporizador);
                    this.temporizador = setTimeout(() => {
                        this.cargandoLineas = true;
                        this.$axios.get(this.url(this.urlDevolvibles, this.cliente.id), { params: { q: this.filtro } })
                            .then(r => { this.lineas = r.data.lineas; })
                            .catch(e => { this.error = this.mensaje(e); })
                            .finally(() => { this.cargandoLineas = false; });
                    }, 200);
                },
                alternar(l) {
                    if (this.seleccion[l.order_item_id]) { delete this.seleccion[l.order_item_id]; delete this.fisico[l.order_item_id]; return; }
                    this.seleccion[l.order_item_id] = 1;
                    this.fisico[l.order_item_id] = { novedad: 0, motivo_codigo: '' };
                },
                cambiarCantidad(l, d) { this.fijarCantidad(l, (this.seleccion[l.order_item_id] || 1) + d); },
                fijarCantidad(l, v) {
                    const n = Math.max(1, Math.min(l.devolvible, parseInt(v, 10) || 1));
                    this.seleccion[l.order_item_id] = n;
                    if (this.fisico[l.order_item_id] && this.fisico[l.order_item_id].novedad > n) this.fisico[l.order_item_id].novedad = n;
                },

                // ---------------------------------------------------------------- paso 2
                fijarTipo(t) { this.tipo = t; this.categoria = t === 'cambio' ? 'cambio_comercial' : 'devolucion_comercial'; },
                cambiarNovedad(s, d) {
                    const f = this.fisico[s.l.order_item_id];
                    f.novedad = Math.max(0, Math.min(s.cantidad, (f.novedad || 0) + d));
                    if (f.novedad === 0) f.motivo_codigo = '';
                },

                // ---------------------------------------------------------------- paso 3
                buscarVariantes() {
                    clearTimeout(this.temporizadorVar);
                    if (this.busqueda.trim().length < 2) { this.variantes = []; return; }
                    this.temporizadorVar = setTimeout(() => this.cargarVariantes({ q: this.busqueda }), 300);
                },
                cargarVariantes(params) {
                    this.cargandoVar = true;
                    this.$axios.get(this.url(this.urlVariantes, this.cliente.id), { params })
                        .then(r => { this.variantes = r.data.variantes; })
                        .catch(e => { this.error = this.mensaje(e); })
                        .finally(() => { this.cargandoVar = false; });
                },

                // Color del punto segun el nombre (el catalogo no guarda muestra de color).
                tono(texto) {
                    const t = String(texto || '').toLowerCase();
                    const mapa = [['blanco', '#ffffff'], ['negro', '#111827'], ['vino', '#7f1d1d'], ['rojo', '#dc2626'], ['terracota', '#c2552d'], ['fucsia', '#db2777'], ['palo de rosa', '#d4a0a0'], ['rosado', '#f9a8d4'], ['curuba', '#fb9a7a'], ['naranja', '#f97316'], ['mostaza', '#d4a017'], ['amarillo pastel', '#fef08a'], ['amarillo', '#facc15'], ['marfil', '#f7f1d8'], ['beige claro', '#e8dcc2'], ['beige', '#c8b08a'], ['kaki', '#a3925f'], ['café', '#6f4e37'], ['gris', '#6b7280'], ['lila', '#c4b5fd'], ['morado', '#7c3aed'], ['azul rey', '#1d4ed8'], ['azul oscuro', '#1e2a5a'], ['azul cielo', '#7dd3fc'], ['azul bebe', '#bfdbfe'], ['turquesa', '#14b8c4'], ['azul', '#2563eb'], ['verde cali', '#22c55e'], ['verde petr', '#0f5e63'], ['verde militar', '#4b5320'], ['verde pistacho', '#a8d08d'], ['verde oliva', '#808000'], ['verde manzana', '#84cc16'], ['verde pastel', '#bbf7d0'], ['verde ne', '#39ff14'], ['verde menta', '#98e2c6'], ['verde botella', '#14532d'], ['verde', '#16a34a']];
                    const hit = mapa.find(m => t.includes(m[0]));
                    return hit ? hit[1] : '#cbd5e1';
                },
                talla(v) {
                    const o = Object.entries(v.opciones || {}).filter(([k]) => k !== 'color').map(([, x]) => x).join(' ');
                    return o || v.sku;
                },
                // Colores de la MISMA linea de cada prenda devuelta (una consulta por prenda distinta).
                prepararCambio() {
                    Object.keys(this.asignado).forEach(k => { if (k !== 'extra' && ! this.seleccion[k]) { delete this.asignado[k]; delete this.colorElegido[k]; } });
                    this.sincronizar();
                    this.seleccionadas.forEach(s => {
                        const id = s.l.product_id;
                        if (this.opcionesLinea[id]) return;
                        this.$axios.get(this.url(this.urlVariantes, this.cliente.id), { params: { colores_de: id } })
                            .then(r => { this.opcionesLinea[id] = { colores: r.data.colores, talla: r.data.talla }; })
                            .catch(e => { this.error = this.mensaje(e); });
                    });
                },
                cargarTallas(padre) {
                    if (this.tallasPorColor[padre]) return Promise.resolve(this.tallasPorColor[padre]);
                    return this.$axios.get(this.url(this.urlVariantes, this.cliente.id), { params: { padre } })
                        .then(r => {
                            const orden = ['XS', 'S', 'M', 'L', 'XL', 'XXL'];
                            const peso = v => { const t = this.talla(v).toUpperCase(), i = orden.indexOf(t); return i >= 0 ? i : 100 + (parseInt(t, 10) || 0); };
                            this.tallasPorColor[padre] = r.data.variantes.slice().sort((a, b) => peso(a) - peso(b));
                            return this.tallasPorColor[padre];
                        })
                        .catch(e => { this.error = this.mensaje(e); return []; });
                },
                elegirColor(linea, padre) { this.colorElegido[linea] = padre; this.cargarTallas(padre); },
                elegidas(linea) { return Object.entries(this.asignado[linea] || {}).map(([id, cantidad]) => ({ v: this.salidasInfo[id], cantidad })); },
                libre(v) { return v.stock_vendible - (this.salidas[v.product_id] || 0); },
                // Primer toque: pone lo que falta por elegir de esa prenda; los siguientes suman de a una.
                agregar(linea, v, devueltas) {
                    const ya = this.elegidas(linea).reduce((t, x) => t + x.cantidad, 0);
                    this.mover(linea, v, Math.max(1, devueltas - ya));
                },
                mover(linea, v, delta) {
                    const fila = this.asignado[linea] || (this.asignado[linea] = {});
                    const n = (fila[v.product_id] || 0) + Math.min(delta, this.libre(v));
                    this.salidasInfo[v.product_id] = v;
                    if (n > 0) fila[v.product_id] = n; else delete fila[v.product_id];
                    this.aviso = null;
                    this.sincronizar();
                },
                sincronizar() {
                    const total = {};
                    Object.values(this.asignado).forEach(fila => Object.entries(fila).forEach(([id, n]) => { total[id] = (total[id] || 0) + n; }));
                    this.salidas = total;
                },
                // Mismo color para las demas prendas devueltas, cada una en SU linea y SU talla (solo las que aun no tienen eleccion).
                colorParaTodas(origen) {
                    const color = Object.values(this.opcionesLinea).flatMap(o => o.colores).find(c => c.padre_id === this.colorElegido[origen]);
                    if (! color) return;
                    this.seleccionadas.forEach(s => {
                        const k = s.l.order_item_id, linea = this.opcionesLinea[s.l.product_id];
                        const destino = linea && linea.colores.find(c => c.color === color.color);
                        if (! destino || this.elegidas(k).length) return;
                        this.colorElegido[k] = destino.padre_id;
                        this.cargarTallas(destino.padre_id).then(tallas => {
                            const v = tallas.find(x => this.talla(x) === linea.talla);
                            if (v && this.libre(v) > 0 && ! this.elegidas(k).length) this.mover(k, v, s.cantidad);
                        });
                    });
                },

                // ---------------------------------------------------------------- navegacion (los pasos de arriba tambien navegan)
                completo(p) {
                    if (p === 1) return this.unidades > 0;
                    if (p === 2) return this.motivo.trim().length >= 3 && this.fisicoCompleto;
                    if (p === 3) return this.unidadesNuevas > 0;
                    return true;
                },
                irA(n) {
                    if (this.enviando) return;
                    this.error = null; this.errorPrev = null;
                    const antes = this.pasos.slice(0, this.pasos.indexOf(n)).find(p => ! this.completo(p));
                    this.aviso = antes === undefined ? null : this.textos.paso.falta[antes];
                    this.paso = antes === undefined ? n : antes;
                    if (this.paso === 3) this.prepararCambio();
                    if (this.paso === 4) { this.prepararCambio(); this.previsualizar(); }
                },
                siguiente() { this.irA(this.pasos[this.pasos.indexOf(this.paso) + 1]); },
                atras() { const i = this.pasos.indexOf(this.paso); if (i > 0) this.irA(this.pasos[i - 1]); },

                // ---------------------------------------------------------------- paso 4
                cuerpo() {
                    const lineas = {};
                    this.seleccionadas.forEach(s => { lineas[s.l.order_item_id] = s.cantidad; });
                    return { customer_id: this.cliente.id, categoria: this.categoria, lineas, salidas: this.tipo === 'cambio' ? { ...this.salidas } : {} };
                },
                previsualizar() {
                    this.calculando = true; this.vista = null; this.errorPrev = null;
                    this.$axios.post(this.urlPrevisualizar, this.cuerpo())
                        .then(r => { this.vista = r.data.vista; this.recibirAhora = ! this.vista.requiere_aprobacion && this.canal === 'mostrador'; })
                        .catch(e => { this.errorPrev = this.mensaje(e); })
                        .finally(() => { this.calculando = false; });
                },
                confirmar() {
                    this.enviando = true; this.error = null;
                    const recepcion = {};
                    this.seleccionadas.forEach(s => { const f = this.fisico[s.l.order_item_id] || {}; recepcion[s.l.order_item_id] = { novedad: f.novedad || 0, aptas: s.cantidad - (f.novedad || 0), motivo_codigo: f.motivo_codigo || null }; });
                    const mostradorAhora = this.canal === 'mostrador' && this.recibirAhora && ! this.vista.requiere_aprobacion;
                    const cuerpo = {
                        ...this.cuerpo(), tipo: this.tipo, canal: this.canal, motivo: this.motivo, idempotency_key: this.clave,
                        recibir_ahora: mostradorAhora, recepcion, confirmar_conteo: this.confirmarConteo,
                        completar_cambio: mostradorAhora && this.tipo === 'cambio', entregar_ahora: this.entregarAhora && this.puedeEntregarAhora,
                    };
                    if (this.cobrar && this.montoCobro > 0) cuerpo.cobro = { medio: this.medio, monto: this.montoCobro };
                    this.$axios.post(this.urlGuardar, cuerpo)
                        .then(r => { this.resultado = r.data; })
                        .catch(e => { this.error = this.mensaje(e); })
                        .finally(() => { this.enviando = false; });
                },

                // ---------------------------------------------------------------- detalle y acciones
                abrirDetalle(id) {
                    this.reiniciar(); this.modo = 'ver'; this.$refs.drawer.open();
                    this.$axios.get(this.url(this.urlDetalle, id)).then(r => { this.detalle = r.data.posventa; }).catch(e => { this.error = this.mensaje(e); });
                },
                abrirAccion(a) {
                    this.accion = a; this.error = null; this.motivoAccion = ''; this.confirmarConteo = false; this.danadas = {};
                    if (a === 'recibir') this.detalle.lineas.forEach(l => { this.danadas[l.id] = { n: 0, motivo: '' }; });
                },
                cambiarDanadas(l, d) {
                    const f = this.danadas[l.id];
                    f.n = Math.max(0, Math.min(l.cantidad, f.n + d));
                    if (f.n === 0) f.motivo = '';
                },
                ejecutarAccion() {
                    const id = this.detalle.id;
                    const mapa = { aprobar: this.urlAprobar, rechazar: this.urlRechazar, anular: this.urlAnular, fiscal: this.urlFiscal, recibir: this.urlRecibir, completar: this.urlCompletar };
                    let cuerpo = { motivo: this.motivoAccion, nota: this.motivoAccion };
                    if (this.accion === 'recibir') {
                        const lineas = {};
                        const sinMotivo = this.detalle.lineas.some(l => this.danadas[l.id].n > 0 && ! this.danadas[l.id].motivo);
                        if (sinMotivo) { this.error = this.textos.p2.motivo_requerido; return; }
                        this.detalle.lineas.forEach(l => { const d = this.danadas[l.id]; lineas[l.id] = { recibidas: l.cantidad, aptas: l.cantidad - d.n, novedad: d.n, motivo_codigo: d.n > 0 ? d.motivo : null }; });
                        // La fecha de recepción la pone el servidor (hora de Colombia): toISOString() es UTC y desde las 7:00 p. m. ya es «mañana».
                        cuerpo = { lineas, idempotency_key: this.nuevaClave(), confirmar_conteo: this.confirmarConteo };
                    }
                    if (this.accion === 'completar') {
                        cuerpo = { entregar_ahora: this.entregarAhora };
                        if (this.medio) cuerpo.cobro = { medio: this.medio };
                    }
                    this.enviando = true; this.error = null;
                    this.$axios.post(this.url(mapa[this.accion], id), cuerpo)
                        .then(r => { this.detalle = r.data.posventa; this.accion = null; })
                        .catch(e => { this.error = this.mensaje(e); })
                        .finally(() => { this.enviando = false; });
                },
            },
        });
    </script>
@endPushOnce
