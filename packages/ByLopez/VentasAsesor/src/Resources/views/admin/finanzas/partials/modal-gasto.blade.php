{{--
    Doc. 38 — ventana «Registrar gasto». Con `$fijo` registra el gasto fijo de ese mes (categoría y nombre vienen de la plantilla);
    sin `$fijo`, un gasto, pérdida o compra cualquiera. Si el servidor rechaza los datos, la ventana se vuelve a abrir con lo
    escrito y el error arriba (campo oculto `_modal`).

    Parámetros: $id, $mes, $fijo (?FinGastoFijo), $categorias (sin fijo), $boton, $botonClase?, $categoriaInicial?, $titulo?,
    $etiquetaSoporte? (texto del campo del comprobante; en una pérdida suele ser una foto del daño, no una factura)
--}}
@php
    use ByLopez\VentasAsesor\Support\Finanzas\CatalogoFinanzas;
    use ByLopez\VentasAsesor\Support\Finanzas\MesFinanzas;
    use ByLopez\VentasAsesor\Support\Tableros\FormatoTablero as F;

    $fijo ??= null;
    $abrir = old('_modal') === $id;
    $v = fn (string $campo, $defecto = null) => $abrir ? old($campo, $defecto) : $defecto;
    $hoy = now(MesFinanzas::ZONA)->toDateString();
    // Gasto del mes en curso o de uno pasado: lo normal es que se registre al pagarlo. Tras un error, lo que se envió (una casilla
    // sin marcar no viaja en el formulario, por eso no sirve `old()` con valor por defecto).
    $pagado = $abrir ? (bool) old('pagado') : ($pagadoPorDefecto ?? ! $mes->esFuturo());
@endphp

<x-admin::modal :is-active="$abrir" panel-class="fz-panel">
    <x-slot:toggle>
        <button type="button" class="fz-btn {{ $botonClase ?? '' }}" data-abrir="{{ $id }}">{{ $boton }}</button>
    </x-slot>

    <x-slot:header>
        <p class="fz-titulo-modal text-lg font-bold text-gray-800 dark:text-white">{{ $titulo ?? ($fijo ? 'Registrar «'.$fijo->nombre.'»' : 'Registrar gasto') }}</p>
    </x-slot>

    <x-slot:content>
        <form method="POST" action="{{ route('admin.ventas_asesor.finanzas.gastos.store') }}" enctype="multipart/form-data" id="form-{{ $id }}" class="fz-form" data-form="{{ $id }}">
            @csrf
            <input type="hidden" name="_modal" value="{{ $id }}">
            <input type="hidden" name="clave" value="{{ $v('clave', (string) \Illuminate\Support\Str::uuid()) }}">
            <input type="hidden" name="periodo" value="{{ $mes->clave }}">

            @if ($abrir && session('error'))
                <p class="fz-aviso error" role="alert">{{ session('error') }}</p>
            @endif

            @if ($fijo)
                <input type="hidden" name="gasto_fijo_id" value="{{ $fijo->id }}">
                <div class="fz-caja-info">
                    <b>{{ $fijo->nombre }}</b> · {{ $fijo->categoria->nombre }} · {{ $mes->etiqueta() }}.<br>
                    Valor de referencia: {{ F::dinero($fijo->valor_estimado) }}. Escribe el valor real de la factura de este mes.
                </div>
            @else
                <div class="fz-campo">
                    <label for="{{ $id }}-categoria">¿Qué es? *</label>
                    <select id="{{ $id }}-categoria" name="categoria_id" required>
                        <option value="">Elige la categoría…</option>
                        @foreach ($categorias->groupBy('tipo') as $tipo => $lista)
                            <optgroup label="{{ CatalogoFinanzas::etiquetaTipo($tipo) }}">
                                @foreach ($lista as $c)
                                    <option value="{{ $c->id }}" @selected((string) $v('categoria_id', $categoriaInicial ?? '') === (string) $c->id)>{{ $c->nombre }}</option>
                                @endforeach
                            </optgroup>
                        @endforeach
                    </select>
                    <p class="fz-ayuda">Las compras de tela, talleres o mercancía, las inversiones y los retiros del dueño salen de la caja, pero no restan de la utilidad: la camiseta ya trae su costo.</p>
                </div>

                <div class="fz-campo">
                    <label for="{{ $id }}-descripcion">Descripción *</label>
                    <input type="text" id="{{ $id }}-descripcion" name="descripcion" required minlength="3" maxlength="200" value="{{ $v('descripcion') }}" placeholder="Ej.: pauta en Instagram, robo de 3 camisetas en bodega">
                </div>
            @endif

            {{-- Primero el comprobante: al leerlo se llenan solos el valor, a quién, la fecha, cómo se pagó y la referencia. --}}
            @include('ventasasesor::admin.finanzas.partials.lector-comprobante', [
                'id' => $id, 'ambito' => \ByLopez\VentasAsesor\Services\Comprobantes\ComprobanteFinancieroService::FIN_GASTO,
                'etiqueta' => $etiquetaSoporte ?? 'Factura o comprobante (opcional)',
            ])

            <div class="fz-2">
                <div class="fz-campo">
                    <label for="{{ $id }}-valor">Valor *</label>
                    <input data-moneda id="{{ $id }}-valor" name="valor" required value="{{ $v('valor', $fijo ? $fijo->valor_estimado : '') }}" placeholder="$ 0">
                </div>
                <div class="fz-campo">
                    <label for="{{ $id }}-proveedor">Proveedor o a quién</label>
                    <input type="text" id="{{ $id }}-proveedor" name="proveedor" maxlength="120" value="{{ $v('proveedor', $fijo?->proveedor) }}">
                </div>
            </div>

            <label class="fz-check"><input type="checkbox" name="pagado" value="1" @checked($pagado)> Ya está pagado (salió plata de la caja)</label>
            @unless ($fijo)
                <p class="fz-ayuda" style="margin-top:-6px">Una pérdida (robo, daño, dinero no recuperado) no se paga: déjala sin marcar y resta de la utilidad del mes. Márcala solo si salió plata, como una multa.</p>
            @endunless

            <div data-si="pagado">
                <div class="fz-grupo-pago">
                    <div class="fz-3">
                        <div class="fz-campo">
                            <label for="{{ $id }}-fecha">Fecha de pago</label>
                            <input type="date" id="{{ $id }}-fecha" name="fecha_pago" max="{{ $hoy }}" value="{{ $v('fecha_pago', $hoy) }}">
                        </div>
                        <div class="fz-campo">
                            <label for="{{ $id }}-medio">¿Cómo se pagó?</label>
                            <select id="{{ $id }}-medio" name="medio">
                                <option value="">Elige…</option>
                                @foreach (CatalogoFinanzas::MEDIOS as $clave => $texto)
                                    <option value="{{ $clave }}" @selected($v('medio') === $clave)>{{ $texto }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="fz-campo">
                            <label for="{{ $id }}-referencia">Referencia</label>
                            <input type="text" id="{{ $id }}-referencia" name="referencia" maxlength="120" value="{{ $v('referencia') }}" placeholder="N.º de transacción">
                        </div>
                    </div>
                    <p class="fz-ayuda">Sin marcar «Ya está pagado», queda como pendiente de pago: cuenta en la utilidad del mes, pero no ha salido de la caja.</p>
                </div>
            </div>

            <div class="fz-campo">
                <label for="{{ $id }}-nota">Nota (opcional)</label>
                <textarea id="{{ $id }}-nota" name="nota" maxlength="500" rows="2">{{ $v('nota') }}</textarea>
            </div>
        </form>
    </x-slot>

    <x-slot:footer>
        <button type="submit" form="form-{{ $id }}" class="primary-button">Guardar gasto</button>
    </x-slot>
</x-admin::modal>
