{{--
    Doc. 38 — campo «comprobante» de Finanzas con LECTURA ASISTIDA y REGISTRO GLOBAL (las mismas piezas que Cartera, Comisiones y
    Corte: lector local del servidor + ComprobanteFinancieroService). Se adjunta, se pega (Ctrl/Cmd+V o «Pegar imagen») o se toma
    la foto; al elegirlo se lee en el servidor y se proponen valor, fecha, cómo se pagó y referencia (todo editable, con marca verde
    o ámbar). Si el archivo ya respalda otro movimiento de dinero se avisa y no deja guardar; al guardar, el servidor decide otra vez.
    El archivo viaja en el campo `soporte` de siempre, con el formulario. Sin JavaScript, el campo funciona como un archivo normal.

    Parámetros: $id (de la ventana), $ambito (ComprobanteFinancieroService::FIN_*), $etiqueta, $valorFijo? (valor que no se cambia:
    «Marcar pagado» solo lo compara con el comprobante).
--}}
@php
    $maximo = app(\ByLopez\VentasAsesor\Services\Finanzas\SoporteFinanzasService::class)->maximoBytes();
@endphp

<div class="fz-campo fz-lector" data-fz-lector data-url="{{ route('admin.ventas_asesor.finanzas.comprobante.leer') }}" data-ambito="{{ $ambito }}" data-max="{{ $maximo }}"
     @isset($valorFijo) data-valor-fijo="{{ (float) $valorFijo }}" @endisset>
    <span class="fz-etiqueta">{{ $etiqueta }}</span>
    <div class="fz-lector-acciones">
        <label class="fz-btn fz-lector-adjuntar">
            📎 Adjuntar foto o PDF
            <input type="file" id="{{ $id }}-soporte" name="soporte" accept="image/jpeg,image/png,image/webp,application/pdf" data-fz-lector-archivo aria-label="{{ $etiqueta }}">
        </label>
        <button type="button" class="fz-btn" data-fz-lector-pegar>📋 Pegar imagen</button>
    </div>
    <div class="fz-lector-archivo" data-fz-lector-vista hidden></div>
    <div class="fz-lector-estado" data-fz-lector-estado role="status" aria-live="polite"></div>
    <p class="fz-ayuda">Foto o PDF, hasta {{ round($maximo / 1048576) }} MB. Al adjuntarlo se leen solos el valor, la fecha, cómo se pagó y la referencia: revísalos antes de guardar.<span class="fz-lector-ctrlv"> También puedes pegarlo con Ctrl+V.</span></p>
</div>

@pushOnce('scripts', 'fz-lector-comprobante')
    <script>
        (function () {
            'use strict';

            var TIPOS = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];
            var IMAGENES = ['image/jpeg', 'image/png', 'image/webp'];
            var estados = new WeakMap();

            // «Pegar imagen» solo donde el navegador lo permite (https + portapapeles); en el resto: Ctrl+V o «Adjuntar».
            if (navigator.clipboard && typeof navigator.clipboard.read === 'function' && window.isSecureContext) {
                document.documentElement.classList.add('fz-puede-pegar');
            }

            function estado(c) {
                var s = estados.get(c);

                if (!s) {
                    s = { turno: 0, control: null, archivo: null, vista: null };
                    estados.set(c, s);
                }

                return s;
            }

            function esc(t) { var d = document.createElement('div'); d.textContent = t == null ? '' : String(t); return d.innerHTML; }
            function dinero(v) { return window.ByLopezMoneda ? window.ByLopezMoneda.precio(v) : '$ ' + Number(v).toLocaleString('es-CO'); }
            function fechaCorta(f) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(f || ''); return m ? m[3] + '/' + m[2] + '/' + m[1] : String(f || ''); }
            function tamano(b) { return b >= 1048576 ? (b / 1048576).toFixed(1) + ' MB' : Math.max(1, Math.round(b / 1024)) + ' KB'; }
            function formulario(c) { return c.closest('form'); }
            function campo(form, nombre) { return form ? form.querySelector('[name="' + nombre + '"]') : null; }
            function entrada(c) { return c.querySelector('[data-fz-lector-archivo]'); }
            function pintar(c, html) { c.querySelector('[data-fz-lector-estado]').innerHTML = html; }
            function enlace(url) { return url ? ' <a class="fz-lector-ver" href="' + esc(url) + '" target="_blank" rel="noopener">Ver</a>' : ''; }

            // Botones que envian ESTE formulario (el del pie de la ventana usa el atributo form="...").
            function botones(form) {
                var lista = [].slice.call(form.querySelectorAll('button[type=submit]'));

                return form.id ? lista.concat([].slice.call(document.querySelectorAll('button[form="' + form.id + '"]'))) : lista;
            }

            function bloquear(c, si) {
                var form = formulario(c);

                if (si) { c.setAttribute('data-bloqueado', '1'); } else { c.removeAttribute('data-bloqueado'); }
                if (form) { botones(form).forEach(function (b) { b.disabled = !!si; b.title = si ? 'Quita el comprobante ya utilizado para poder guardar.' : ''; }); }
            }

            // Marca de un campo: 'ok' = se lleno con el comprobante; 'revisar' = no se leyo o no coincide. Desaparece al editarlo.
            function quitarMarca(cont) {
                cont.classList.remove('fz-leido', 'fz-revisar');
                [].slice.call(cont.children).forEach(function (n) { if (n.classList.contains('fz-lector-nota')) { n.remove(); } });
            }

            function marcar(form, nombre, tipo, nota) {
                var input = campo(form, nombre);
                var cont = input ? input.closest('.fz-campo') : null;

                if (!cont) { return; }
                quitarMarca(cont);
                cont.classList.add(tipo === 'ok' ? 'fz-leido' : 'fz-revisar');

                var n = document.createElement('span');
                n.className = 'fz-lector-nota';
                n.textContent = nota;
                cont.appendChild(n);
            }

            function limpiarMarcas(form) { if (form) { [].slice.call(form.querySelectorAll('.fz-leido, .fz-revisar')).forEach(quitarMarca); } }

            function mostrarArchivo(c, archivo) {
                var s = estado(c);
                var vista = c.querySelector('[data-fz-lector-vista]');

                if (s.vista) { URL.revokeObjectURL(s.vista); s.vista = null; }
                if (!archivo) { vista.hidden = true; vista.innerHTML = ''; return; }

                var miniatura = '<span class="fz-lector-pdf">PDF</span>';

                if (IMAGENES.indexOf(archivo.type) >= 0) {
                    s.vista = URL.createObjectURL(archivo);
                    miniatura = '<img src="' + s.vista + '" alt="">';
                }

                vista.innerHTML = miniatura + '<span class="fz-lector-nombre">' + esc(archivo.name) + ' · ' + tamano(archivo.size) + '</span>'
                    + '<button type="button" class="fz-lector-quitar" data-fz-lector-quitar>Quitar</button>';
                vista.hidden = false;
            }

            function quitar(c) {
                var s = estado(c);
                var input = entrada(c);

                s.turno++;
                if (s.control) { s.control.abort(); s.control = null; }
                s.archivo = null;
                if (input) { input.value = ''; }
                mostrarArchivo(c, null);
                pintar(c, '');
                limpiarMarcas(formulario(c));
                bloquear(c, false);
            }

            // Nombre legible para una imagen pegada (el portapapeles la entrega como «image.png»).
            function nombrar(archivo) {
                var d = new Date();
                var p = function (n) { return String(n).padStart(2, '0'); };
                var ext = { 'image/jpeg': 'jpg', 'image/png': 'png', 'image/webp': 'webp' }[archivo.type] || 'png';

                return new File([archivo], 'comprobante-' + d.getFullYear() + p(d.getMonth() + 1) + p(d.getDate()) + '-' + p(d.getHours()) + p(d.getMinutes()) + p(d.getSeconds()) + '.' + ext, { type: archivo.type });
            }

            // Deja el archivo en el campo `soporte` (el que viaja al guardar) y lo lee.
            function poner(c, archivo) {
                try {
                    var dt = new DataTransfer();
                    dt.items.add(archivo);
                    entrada(c).files = dt.files;
                } catch (e) {
                    pintar(c, '<p class="fz-lector-adv">Este navegador no deja pegar aquí: usa «Adjuntar foto o PDF».</p>');
                    return;
                }

                procesar(c, archivo);
            }

            // sha256 del archivo ORIGINAL (el que se guarda). Sin Web Crypto (sitio sin https) es null y se envia el original.
            async function huella(archivo) {
                try {
                    if (!(window.crypto && crypto.subtle)) { return null; }
                    var resumen = await crypto.subtle.digest('SHA-256', await archivo.arrayBuffer());

                    return Array.from(new Uint8Array(resumen)).map(function (b) { return b.toString(16).padStart(2, '0'); }).join('');
                } catch (e) {
                    return null;
                }
            }

            // Copia liviana SOLO para leer (lado mayor 2200 px, JPEG 0.95) de una foto pesada y grande. Si no hay que reducirla se
            // lee el original: recomprimir un pantallazo puede borrar un digito (misma regla que Cartera).
            async function copiaParaLeer(archivo) {
                if (IMAGENES.indexOf(archivo.type) < 0 || archivo.size <= 400 * 1024) { return archivo; }

                var url = URL.createObjectURL(archivo);

                try {
                    var imagen = await new Promise(function (ok, mal) { var i = new Image(); i.onload = function () { ok(i); }; i.onerror = mal; i.src = url; });
                    var escala = Math.min(1, 2200 / Math.max(imagen.naturalWidth, imagen.naturalHeight));

                    if (escala >= 1) { return archivo; }

                    var lienzo = document.createElement('canvas');
                    lienzo.width = Math.max(1, Math.round(imagen.naturalWidth * escala));
                    lienzo.height = Math.max(1, Math.round(imagen.naturalHeight * escala));
                    var ctx = lienzo.getContext('2d');
                    ctx.fillStyle = '#ffffff';
                    ctx.fillRect(0, 0, lienzo.width, lienzo.height);
                    ctx.drawImage(imagen, 0, 0, lienzo.width, lienzo.height);
                    var blob = await new Promise(function (ok) { lienzo.toBlob(ok, 'image/jpeg', 0.95); });

                    return blob && blob.size > 0 && blob.size < archivo.size ? new File([blob], 'comprobante-lectura.jpg', { type: 'image/jpeg' }) : archivo;
                } catch (e) {
                    return archivo;
                } finally {
                    URL.revokeObjectURL(url);
                }
            }

            async function procesar(c, archivo) {
                var s = estado(c);
                var form = formulario(c);

                s.turno++;
                var turno = s.turno;

                if (s.control) { s.control.abort(); s.control = null; }
                limpiarMarcas(form);
                bloquear(c, false);
                pintar(c, '');

                if (!archivo) { quitar(c); return; }

                if (TIPOS.indexOf(archivo.type) < 0 || archivo.size > Number(c.getAttribute('data-max') || 8388608)) {
                    quitar(c);
                    pintar(c, '<p class="fz-lector-adv">' + (TIPOS.indexOf(archivo.type) < 0
                        ? 'El comprobante debe ser una foto (JPG, PNG, WEBP) o un PDF.'
                        : 'El comprobante pesa más de ' + Math.round(Number(c.getAttribute('data-max')) / 1048576) + ' MB.') + '</p>');
                    return;
                }

                s.archivo = archivo;
                mostrarArchivo(c, archivo);
                pintar(c, '<p class="fz-lector-leyendo">⏳ Leyendo el comprobante…</p>');

                var sha = await huella(archivo);
                var copia = sha ? await copiaParaLeer(archivo) : archivo;

                if (turno !== s.turno) { return; }

                var datos = new FormData();
                datos.append('comprobante', copia, copia.name || 'comprobante');
                datos.append('ambito', c.getAttribute('data-ambito') || '');
                if (sha) { datos.append('huella', sha); }

                var token = ((form && form.querySelector('input[name=_token]')) || {}).value || ((document.querySelector('meta[name=csrf-token]')) || {}).content || '';
                var control = new AbortController();
                var espera = setTimeout(function () { control.abort(); }, 90000);
                var respuesta = null;
                var fallo = null;

                s.control = control;

                try {
                    var r = await fetch(c.getAttribute('data-url'), {
                        method: 'POST', body: datos, credentials: 'same-origin', signal: control.signal,
                        headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': token },
                    });
                    var j = await r.json().catch(function () { return {}; });

                    if (r.ok) { respuesta = j; } else { fallo = j.mensaje || 'No se pudo leer el comprobante. Completa los datos mirando la imagen.'; }
                } catch (e) {
                    fallo = 'No se pudo leer el comprobante (sin conexión o tardó demasiado). Completa los datos mirando la imagen o vuelve a intentarlo.';
                } finally {
                    clearTimeout(espera);
                }

                // Se quito, se cambio o se volvio a leer mientras tanto: esta lectura ya no corresponde.
                if (turno !== s.turno) { return; }

                s.control = null;
                aplicar(c, respuesta, fallo);
            }

            function aplicar(c, r, fallo) {
                var form = formulario(c);
                var partes = [];
                var hechos = [];
                var avisos = [];
                var nota = function (clase, html) { avisos.push('<p class="' + clase + '">' + html + '</p>'); };
                var g = (r && r.comprobante_global) || {};
                var l = r && r.estado === 'leida' ? r.lectura : null;
                var fijo = c.getAttribute('data-valor-fijo');

                // 1) Registro global: un comprobante que ya respalda otro movimiento no se puede guardar (el servidor tambien lo bloquea).
                //    Sus datos tampoco se proponen: son de OTRO pago y quedarian en el formulario al quitar el archivo.
                if (g.bloquea) {
                    bloquear(c, true);

                    var detalle = (g.coincidencias || []).map(function (x) {
                        if (!x.visible) { return esc(x.mensaje || ''); }

                        return [x.tipo, x.etiqueta, x.fecha, x.monto != null ? dinero(x.monto) : null, x.estado].filter(Boolean).map(esc).join(' · ') + enlace(x.url);
                    }).join('<br>');

                    pintar(c, '<div class="fz-aviso error" data-fz-lector-global><span class="fz-aviso-icono">🔴</span><span><b>Comprobante ya utilizado</b><br>'
                        + esc(g.mensaje || '') + (detalle ? '<br>' + detalle : '') + '<br>Quita este archivo y adjunta el comprobante correcto, o guarda sin comprobante.</span></div>');

                    return;
                }

                // 2) Lo leido pasa al formulario. Todo queda editable.
                if (l) {
                    var valor = campo(form, 'valor');

                    if (fijo !== null) {
                        if (l.valor) {
                            nota(Math.abs(parseFloat(l.valor) - parseFloat(fijo)) < 0.5 ? 'fz-lector-ok' : 'fz-lector-adv', Math.abs(parseFloat(l.valor) - parseFloat(fijo)) < 0.5
                                ? '✓ El valor del comprobante (' + esc(dinero(l.valor)) + ') coincide con el gasto.'
                                : '⚠ El comprobante dice ' + esc(dinero(l.valor)) + ' y el gasto es de ' + esc(dinero(fijo)) + '. Si el valor real fue otro, anula el gasto y regístralo de nuevo.');
                        }
                    } else if (valor) {
                        if (l.valor && parseFloat(l.valor) > 0) {
                            valor.value = l.valor;
                            marcar(form, 'valor', 'ok', '✓ Leído del comprobante');
                            hechos.push('valor');
                        } else {
                            marcar(form, 'valor', 'revisar', 'No se leyó: escríbelo mirando el comprobante');
                        }
                    }

                    var fecha = campo(form, 'fecha_pago');

                    if (fecha) {
                        var max = fecha.getAttribute('max');

                        if (l.fecha && /^\d{4}-\d{2}-\d{2}$/.test(l.fecha) && (!max || l.fecha <= max)) {
                            fecha.value = l.fecha;
                            marcar(form, 'fecha_pago', 'ok', '✓ Leída del comprobante');
                            hechos.push('fecha');
                        } else {
                            marcar(form, 'fecha_pago', 'revisar', l.fecha ? 'El comprobante dice ' + fechaCorta(l.fecha) + ': revísala' : 'No se leyó: revísala');
                        }
                    }

                    var medio = campo(form, 'medio');

                    if (medio) {
                        var opcion = [].slice.call(medio.options || []).filter(function (o) { return l.medio && o.value === l.medio; })[0];

                        if (opcion) {
                            medio.value = l.medio;
                            marcar(form, 'medio', 'ok', '✓ Leído: ' + (l.medio_leido || opcion.textContent));
                            hechos.push('cómo se pagó');
                        } else {
                            marcar(form, 'medio', 'revisar', l.medio_leido ? 'Se leyó «' + l.medio_leido + '»: elige cómo se pagó' : 'No se leyó: elige cómo se pagó');
                        }
                    }

                    var ref = campo(form, 'referencia');

                    if (ref) {
                        var leida = String(l.referencia || '').slice(0, 120);
                        var escrita = ref.value.trim();

                        if (leida && !escrita) {
                            ref.value = leida;
                            marcar(form, 'referencia', 'ok', '✓ Leída del comprobante');
                            hechos.push('referencia');
                        } else if (leida) {
                            marcar(form, 'referencia', escrita === leida ? 'ok' : 'revisar', escrita === leida ? '✓ Coincide con el comprobante' : 'El comprobante dice «' + leida + '»');
                        } else {
                            marcar(form, 'referencia', 'revisar', 'No se leyó: escríbela si la ves en el comprobante');
                        }
                    }

                    // A quien se le pago: en un gasto llena «Proveedor o a quién» (si esta vacio); en un pago a asesora solo se muestra.
                    var proveedor = campo(form, 'proveedor');

                    if (l.destinatario && proveedor && !proveedor.value.trim()) {
                        proveedor.value = String(l.destinatario).slice(0, 120);
                        marcar(form, 'proveedor', 'ok', '✓ Leído del comprobante');
                        hechos.push('a quién');
                    } else if (l.destinatario && !proveedor) {
                        nota('fz-lector-msj', 'Destinatario en el comprobante: <b>' + esc(l.destinatario) + '</b>. Confirma que es la persona correcta.');
                    }

                    var pagado = form ? form.querySelector('input[type=checkbox][name=pagado]') : null;

                    if (pagado && !pagado.checked && (l.referencia || l.medio)) {
                        nota('fz-lector-adv', '⚠ Parece un comprobante de pago: si ya se pagó, marca «Ya está pagado».');
                    }

                    if ((l.advertencias || []).length) {
                        nota('fz-lector-adv', '⚠ Revisa: ' + l.advertencias.map(esc).join('; ') + '.');
                    }

                    partes.push(hechos.length
                        ? '<p class="fz-lector-ok">✓ Se completó desde el comprobante: ' + esc(hechos.join(', ')) + '. Revísalo antes de guardar.</p>'
                        : (fijo !== null ? '' : '<p class="fz-lector-msj">No se pudo completar ningún dato: escríbelos mirando el comprobante.</p>'));
                }

                if (fallo || (r && r.mensaje)) { nota('fz-lector-msj', esc(fallo || r.mensaje)); }

                // 3) La misma referencia ya esta en otro pago de ByLopez (el mismo pago con otro pantallazo): solo avisa.
                var repetidas = (r && r.referencia_repetida) || [];

                if (repetidas.length) {
                    avisos.push('<div class="fz-aviso alerta"><span class="fz-aviso-icono">⚠️</span><span><b>Esa referencia ya está registrada</b><br>'
                        + repetidas.map(function (x) { return esc(x.tipo + ': ' + x.texto) + enlace(x.url); }).join('<br>')
                        + '<br>Si es el mismo pago, no lo registres otra vez.</span></div>');
                }

                var releer = !r || ['leida', 'sin_datos', 'error'].indexOf(r.estado) >= 0;

                pintar(c, partes.concat(avisos).join('') + (releer ? '<button type="button" class="fz-lector-releer" data-fz-lector-releer>↻ Leer de nuevo</button>' : ''));
            }

            async function pegarDesdeBoton(c) {
                var sinImagen = 'No hay una imagen copiada. Copia el pantallazo del comprobante y vuelve a intentarlo.';

                try {
                    var items = await navigator.clipboard.read();

                    for (var i = 0; i < items.length; i++) {
                        var tipo = items[i].types.filter(function (t) { return IMAGENES.indexOf(t) >= 0; })[0];

                        if (tipo) {
                            poner(c, nombrar(new File([await items[i].getType(tipo)], 'imagen', { type: tipo })));
                            return;
                        }
                    }

                    pintar(c, '<p class="fz-lector-adv">' + sinImagen + '</p>');
                } catch (e) {
                    pintar(c, '<p class="fz-lector-adv">' + (e && e.name === 'NotAllowedError' ? 'El navegador no dio permiso para leer lo copiado. Usa Ctrl+V o «Adjuntar foto o PDF».' : sinImagen) + '</p>');
                }
            }

            // La ventana abierta con comprobante (las cerradas no se ven o no existen).
            function lectorAbierto() {
                var lista = [].slice.call(document.querySelectorAll('[data-fz-lector]')).filter(function (el) { return el.getClientRects().length > 0; });

                return lista.length ? lista[lista.length - 1] : null;
            }

            // Delegacion en el documento: Bagisto monta y vuelve a crear el contenido de las ventanas.
            document.addEventListener('change', function (e) {
                var t = e.target;

                if (t && t.matches && t.matches('[data-fz-lector-archivo]')) {
                    var f = t.files && t.files[0];
                    var c = t.closest('[data-fz-lector]');

                    if (f) { procesar(c, f); } else { quitar(c); }
                }
            });

            document.addEventListener('click', function (e) {
                var t = e.target && e.target.closest ? e.target.closest('[data-fz-lector-quitar], [data-fz-lector-releer], [data-fz-lector-pegar]') : null;
                var c = t ? t.closest('[data-fz-lector]') : null;

                if (!c) { return; }
                e.preventDefault();

                if (t.hasAttribute('data-fz-lector-quitar')) {
                    quitar(c);
                } else if (t.hasAttribute('data-fz-lector-releer')) {
                    if (estado(c).archivo) { procesar(c, estado(c).archivo); }
                } else {
                    pegarDesdeBoton(c);
                }
            });

            // Ctrl/Cmd+V con la ventana abierta: solo si lo copiado trae una imagen. El texto pegado en un campo sigue su camino.
            document.addEventListener('paste', function (e) {
                var c = lectorAbierto();
                var cb = e.clipboardData;

                if (!c || !cb) { return; }

                var archivos = [].slice.call(cb.files || []);

                if (!archivos.length) {
                    archivos = [].slice.call(cb.items || []).filter(function (i) { return i.kind === 'file'; }).map(function (i) { return i.getAsFile(); }).filter(Boolean);
                }

                var enCampo = e.target && e.target.closest && e.target.closest('input:not([type=file]), textarea, select, [contenteditable]');

                if (!archivos.length || (enCampo && cb.getData('text/plain'))) { return; }

                e.preventDefault();
                poner(c, IMAGENES.indexOf(archivos[0].type) >= 0 ? nombrar(archivos[0]) : archivos[0]);
            });

            // Editar a mano un campo marcado quita su marca (ya se reviso). Solo eventos de la persona, no los del propio lector.
            ['input', 'change'].forEach(function (tipo) {
                document.addEventListener(tipo, function (e) {
                    var cont = e.isTrusted && e.target && e.target.closest ? e.target.closest('.fz-leido, .fz-revisar') : null;

                    if (cont) { quitarMarca(cont); }
                });
            });

            // Doble seguridad: un formulario con un comprobante ya utilizado no se envia (el servidor tambien lo rechaza).
            document.addEventListener('submit', function (e) {
                if (e.target && e.target.querySelector && e.target.querySelector('[data-fz-lector][data-bloqueado]')) { e.preventDefault(); }
            }, true);
        })();
    </script>
@endPushOnce
