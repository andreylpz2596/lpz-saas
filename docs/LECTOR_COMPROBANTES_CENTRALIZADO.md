# Lector de comprobantes centralizado: auditoría y diseño (Fase A + diseño de B–F)

Fecha: 2026-11-29 · Rama `feature/lector-comprobantes-comun` (worktree `lpz-lector`, desde `integracion/pruebas-20261126` 39512e7aac) · **Solo diseño: ningún cambio de código, ninguna migración, ningún despliegue.**
Complementa `docs/LECTURA_COMPROBANTES_PAGOS.md` (motor local con Tesseract, 2026-11-02).

> **Estado del trabajo previo (importante):** el pegado con Ctrl/Cmd+V en «Registrar pago» está en pruebas (commit `1cc5f69344`). La **lectura en «Registrar pago»** está terminada y probada en local pero **sin commit** en el worktree `lpz-leer` (rama `feature/leer-comprobante-pago`): espera tu OK de commit/despliegue. Este documento la trata como el primer adaptador existente y no depende de que se despliegue.

---

## 1. Inventario de puntos de carga de soportes (según el código real)

Ingreso = dinero que recibe ByLopez · Egreso = dinero que paga ByLopez.

| # | Módulo / pantalla | Dir. | Servicio / controlador | Almacén del archivo | Permiso | OCR hoy | Pegar imagen | Duplicados hoy | ¿Reutiliza el motor común? |
|---|---|---|---|---|---|---|---|---|---|
| 1 | **Ventas Asesor › Detalle del pedido › Registrar pago** (normal y combinado) | Ingreso (cliente) | `PagosController::store` → `RegistrarPagoService`; lectura: `PagosController::leerComprobante` → `LecturaComprobantePagoService` (sin commit) | Disco `private`, `ventas-asesor/pagos/<hash>.<ext>`; vínculo = `PagoEvento` tipo `evidencia_agregada` (ruta, nombre, mime, **sha256**) | `ventas_asesor.cartera.registrar` + alcance de cartera | Sí (sin commit); no disponible en pruebas | **Sí** (`1cc5f69344`) | Idempotencia por clave + huella; aviso por `referencia_normalizada` (sin commit); el sha256 se guarda pero **no se consulta** | **Sí, ya lo usa** (adaptador) |
| 2 | **Ventas Asesor › Comisiones › Liquidaciones y pagos › Registrar abono** (`abono-flujo.blade.php`) | Egreso (a asesora) | `ComisionesController` → `SoporteAbonoService` / `LiquidacionesComisionService` | Tabla `bylopez_va_comision_soportes` + disco `private` | `ventas_asesor.comisiones.*` (pagar) | **Sí** (doc 29) | No | Sí: huella de archivo + huella de operación (`FuenteAbonosAsesor`), `GET_LOCK` | **Sí, ya lo usa** (hoy con su propio `leer`) |
| 3 | **Ventas Asesor › Cartera › Crédito del cliente › Reembolso** (`credito.blade.php`, JS nativo) | Egreso (devolución a cliente) | `CreditoClienteController::reembolsar` → `ReembolsarCreditoService` | Columna `comprobante_ruta` en `bylopez_va_creditos_cliente_movimientos`, disco `private` | Ver crédito + alcance «todos» | No | No | Solo idempotencia | **Candidato** (egreso) |
| 4 | **Corte y Confección › Cartera de cortadores y talleres › Registrar movimiento / préstamo / devolución / saldo inicial** (`modales.blade.php`) | Egreso (abonos, préstamos) e Ingreso (devoluciones) | `CarteraController::leerComprobantes`, `ComprobantesService`, `CarteraMovimientoService`, `CarteraFuenteOperaciones` | Tabla `bylopez_cc_cartera_soportes`, disco `local` `cartera_soportes/AAAA/MM/<sha>.<ext>` (la lectura queda guardada) | Permisos por vínculo de cuenta | **Sí (origen)** | No | **El más completo**: huella de archivo, huella de operación, parcial, índice único `huella_activa` | **Es el motor** |
| 5 | **Logística › Despachos** (`despachos/componente.blade.php`) | n/a | `GuiaArchivoService` | Disco privado, versionado | Logística | n/a | n/a | n/a | **No aplica**: es el PDF de la guía, no un soporte de dinero |
| 6 | **Logística › Cobro reportado / recaudo de transportadoras** | Ingreso (recaudo) | `CobroReportadoService`, `RecaudoDesdeCobro`, `LiquidarCuentaService` | **Sin archivo**: solo `evidencia_referencia` (texto, 500) | Logística | No | No | No | **Posible, no ahora**: hoy no admite archivo; adaptarlo exigiría decidir si recibe adjunto (cambio de regla) |
| 7 | **Cargues** (`ArchivoService`) | n/a | `CargasService` | Disco privado | Cargues | n/a | n/a | n/a | **No aplica**: carga hojas de cálculo (importaciones), no comprobantes |
| 8 | Anticipos y préstamos | | | | | | | | **No hay módulo propio**: son tipos de movimiento del punto 4 (CC). No existe «anticipo» en Ventas Asesor |
| 9 | Pagos a cortadores / talleres | Egreso | Punto 4 | | | | | | Cubierto por el punto 4 |
| 10 | Entregas / eventos de envío | n/a | `RegistrarEventoEnvio` | Sin archivo (`evidencia_referencia` texto) | | | | | No aplica |

Conclusiones del inventario:
- **Hay 4 formularios con comprobante de dinero** (1–4) y **3 almacenes distintos** (evento de pago, tabla de soportes de comisiones, tabla de soportes de CC) más una columna suelta (3). Hoy no se pueden consultar entre sí.
- **No hay un cuarto lector**: el motor es uno solo (`LectorTesseract` + `ParserTextoComprobante`); lo que se repite es el **pegamento** (leer, duplicados, interfaz).
- Los puntos 5, 7 y 10 **no son comprobantes de dinero**: quedan fuera. El 6 no tiene archivo.

---

## 2. Estado actual del lector (verificado)

**Código** (`packages/ByLopez/CorteConfeccion/src/Comprobantes/`, 2991 líneas con pruebas):
`ComprobanteLector` (contrato) · `LectorTesseract` (409) · `ParserTextoComprobante` (573, `VERSION = '2'`) · `BorradorOperacion` (huella de operación) · `DeduplicadorOperaciones` + contrato `FuenteOperacionesExistentes` · `ComprobantesService` (adjuntar/leer, atado a la tabla de CC) · `LectorClaudeVision` (desactivado, no aprobado).
El adaptador de Ventas Asesor ya depende de este namespace (`SoporteAbonoService`, y el servicio nuevo de Registrar pago). **No hay dependencia circular**: CC no importa Ventas Asesor.

**Sonda del parser con textos sintéticos (hoy, sin cambiar nada):**

| Caso | Resultado | Hallazgo |
|---|---|---|
| Nequi, `Referencia M12345678` + celular | valor, fecha, medio, ref `M12345678` ✔ | correcto |
| Nequi con el código `M98765432` **sin** la palabra «Referencia» | `referencia ilegible` | solo se leen códigos con etiqueta; no hay candidatos sin etiqueta |
| `Referencia` seguida de un **celular** y sin etiqueta «Número Nequi» | **ref = 3001234567** | **FALLA:** el filtro de teléfono solo actúa si el celular aparece con su etiqueta; aquí se acepta el celular como referencia |
| **Bre-B** (`Transferencia Bre-B`, `Código de la transacción BRB…`) | monto y fecha ✔; **medio no identificado**, **referencia ilegible** | Bre-B no está en `MEDIOS` y «código de la transacción» no está en las etiquetas |
| Bancolombia (`Comprobante No.`) | todo ✔ | correcto |
| Interbancaria con `CUS` y «Banco origen X / Banco destino Y» en la misma línea | referencia ✔; medio = primera entidad (Davivienda); **origen y destino vacíos** | **FALLA:** las etiquetas en la misma línea sin «:» no se leen; en un cobro se propondría como plataforma el banco de **origen** (incorrecto para ingresos) |
| Varios importes (saldo, costo, total, valor) | valor correcto, descarta saldo y costo | correcto; el importe repetido cuenta una vez |
| Fecha `03/04/2026` | `2026-04-03` **sin advertencia** | fecha ambigua (d/m vs m/d) no se avisa |

**Evidencia de regresión (2026-11-29, equipo de desarrollo):** de las suites del lector de CC (31 casos) pasan 29, se omite 1 y falla 1 **ya existente**: `CarteraLecturaLocalTest` › «reintentar la lectura…» espera `M0009911` y el OCR lee `Mo009911` (confusión 0/O). Este equipo no tiene `storage/app/tessdata` y lee con el modelo inglés: es justo el riesgo del §4.1 punto 6 y no lo causa ningún cambio de esta rama.

Medición previa con comprobantes reales (doc de lectura, §7): valor 5/5, fecha 5/5, referencia **3/5** (los 2 errores quedaron señalados). Es decir, **la referencia es el campo débil**, como indicas en el punto prioritario.

**Servidor de pruebas (solo lectura, 2026-11-29):**

| Elemento | Resultado |
|---|---|
| SO | Ubuntu 24.04.5 LTS |
| `tesseract`, `pdftotext`, `pdftoppm` | **no instalados** (`gs` sí; `convert` no) |
| Paquetes candidatos en `apt` | `tesseract-ocr` 5.3.4, `tesseract-ocr-spa` 4.1.0 (modelo «fast»), `poppler-utils` 24.02.0 |
| PHP 8.3 | `memory_limit` 768M, FPM `max_execution_time` 90 s (CLI 0), `upload_max_filesize`/`post_max_size` 100M, `proc_open` disponible, `disable_functions` vacío, extensiones `gd`, `imagick`, `fileinfo` |
| CPU / RAM | 3 núcleos; 3,9 GB totales, ~2,2 GB disponibles |
| Disco / temporal | 43 GB libres; `/tmp` en la misma partición (`sys_temp_dir` vacío → `/tmp`) |
| Variables `CC_*` en `.env` | ninguna (valores por defecto: lector `tesseract`, `storage/app/tessdata`) |
| `storage/app/tessdata` | no existe (sin él se usa `eng`; el modelo `spa` del sistema no se usaría) |
| `sudo` | requiere contraseña: **no puedo instalar** |

Consecuencias técnicas: (a) con 3 núcleos y ~2 GB libres, **dos OCR simultáneos** ya compiten con PHP-FPM y MariaDB: hace falta un límite de concurrencia; (b) el FPM corta a 90 s, y el parser puede tardar hasta ~120 s con tres pasadas: hay que acotar `CC_COMPROBANTES_TIEMPO_MAX` por debajo (≈60 s) o la petición cae a medias; (c) el `LectorTesseract` actual ignora `tesseract-ocr-spa` de apt porque solo mira `storage/app/tessdata`: o se copia `spa.traineddata` allí, o se ajusta el lector para usar también el directorio del sistema (cambio menor, a aprobar).

---

## 3. Arquitectura recomendada del motor común

Principio: **un solo motor técnico, adaptadores finos por módulo**, sin mover lo que hoy funciona.

```
Interfaz común (componente Vue/Blade)  ──►  Adaptador del módulo  ──►  Motor común  ──►  Lector OCR local
 adjuntar · pegar · vista previa · leer       reglas, permisos,         analizar + referencias   Tesseract/poppler
 advertencias · campos sugeridos              duplicados visibles,      + huella + dedupe       (sin servicios externos)
                                              almacenamiento propio
```

Responsabilidades (todas ya existen en parte; se separan sin renombrar lo público):

| Pieza | Hoy | Propuesta |
|---|---|---|
| Motor OCR | `LectorTesseract` | **Se queda igual** (contrato `ComprobanteLector`). Se añade: límite de concurrencia (semáforo con `GET_LOCK`/archivo), tiempo máximo real, limpieza de temporales garantizada (ya hay `finally`), opción de directorio de idiomas del sistema |
| Analizador | `ParserTextoComprobante` (monolito de listas) | **Analizadores por proveedor** (§4) detrás de la misma API `parsear(string): BorradorOperacion`; el monolito pasa a ser el analizador «genérico» y cae a él cuando ningún proveedor reconoce |
| Normalizador de referencias | `BorradorOperacion::referenciaNormalizada()`, `MediosCobro::normalizarReferencia()` (dos copias casi iguales) | **Una sola** función de normalización (mayúsculas, sin espacios ni signos); el valor original **siempre** se conserva |
| Detector de duplicados | `DeduplicadorOperaciones` + `FuenteOperacionesExistentes` | Se conserva. Cada módulo aporta su **fuente** (ya existen: CC y comisiones; falta la de **pagos de clientes**) |
| Componente visual | solo en Registrar pago (pegado + lectura), sin commit la lectura | Extraer a un **parcial/componente Vue reutilizable** (§6) |
| Adaptadores | uno por módulo | Se mantienen finos: autorización, validación, almacenamiento, aplicar al formulario |

**Dónde vive el motor.** Hoy en el paquete `CorteConfeccion`. Dos opciones:
- **Opción 1 (recomendada ahora):** dejarlo donde está y que los demás paquetes lo consuman por sus contratos (ya ocurre). Cero cambios de `composer.json`, cero pasos nuevos de despliegue, sin riesgo de ruptura. Costo: el nombre del paquete («CorteConfeccion») no refleja que es compartido.
- **Opción 2 (más limpia, requiere aprobación):** crear `packages/ByLopez/Comprobantes` (namespace `ByLopez\Comprobantes`) con *alias* de compatibilidad (`class_alias`) para que CC y comisiones sigan funcionando. Exige agregar el paquete en `composer.json`/`config/app.php` y correr `composer dump-autoload` en pruebas y producción (no es dependencia nueva, pero sí un paso de despliegue y un riesgo de autoload).

Recomiendo **Opción 1 ahora** y decidir la 2 solo si el motor crece (analizadores, fixtures): no aporta funcionalidad nueva.

---

## 4. Plataformas y referencias (diseño de analizadores)

**Interfaz propuesta** (cada analizador es una clase pequeña, registrada en una lista; el genérico va al final):

```
reconoce(texto): float            // 0–1, por pistas textuales, NO por posición
analiza(texto): BorradorOperacion // con candidatos de referencia y advertencias
```
Si ningún analizador supera el umbral (p. ej. 0,6) la plataforma queda **«Plataforma por verificar»** (nunca se inventa). Si dos empatan, se devuelve el de mayor puntaje y se advierte «plataforma ambigua: Nequi / DaviPlata».

Documentación que cada analizador debe llevar (como comentario de clase y en este documento):
1. **Reconocimiento:** palabras/logotipos textuales que lo identifican.
2. **Monto:** etiquetas válidas y exclusiones.
3. **Fecha y hora:** formatos que emite.
4. **Referencia:** etiqueta(s) y forma del código.
5. **Emisor / receptor:** secciones o etiquetas que lo distinguen.
6. **Ausentes:** qué queda vacío y con qué advertencia.
7. **Ambigüedades:** cómo se resuelven.

Análisis por plataforma (lo verificado en código y pruebas; lo no verificado se marca):

| Plataforma | Estado actual | Señales de reconocimiento | Referencia | Brecha |
|---|---|---|---|---|
| **Nequi** | Reconocido y medido (doc §7) | «Nequi», «Envío Realizado», «¿Cuánto?», «Número Nequi» | Etiqueta «Referencia»; en los fixtures aparece como `M` + dígitos (`M00000001`, `M07721456`). Corresponsal: ID de 10 dígitos + autorización `M…` por separado | Código `M…` **sin etiqueta** no se detecta; celular tomado como referencia (falla arriba) |
| **DaviPlata** | Reconocido | «DaviPlata», «Pasaste Plata a otro DaviPlata» | **No trae ID**: solo «Número de aprobación» (se guarda en `autorizacion` y sirve de identificador) | Correcto; queda marcado que la aprobación identifica la operación |
| **Bancolombia** | Reconocido | «Bancolombia», «Transferencia exitosa» | «Comprobante No.» | Cuenta destino/origen no se confunde con importe (NO_VALOR), pero **no se distingue de la referencia** si falta etiqueta |
| **Bre-B** | **No reconocido** | (por confirmar con comprobantes reales: «Bre-B», «Llave», «Transferencia Bre-B») | (por confirmar: código de la transacción / número de aprobación) | **No hay ningún fixture real**: no puedo inventar su formato. Necesito 2–3 capturas **anonimizadas** o que nos digas qué etiquetas trae |
| **Interbancarias / PSE** | Parcial (`CUS`, número de transacción) | «Transferencia interbancaria», «PSE», «CUS» | `CUS` (Código Único de Seguimiento) | El medio sale como banco **origen**; para Registrar pago interesa el **destino** (donde entró), ver abajo |
| Otras (Davivienda, BBVA, etc.) | En `MEDIOS`, sin analizador propio | nombre de la entidad | etiquetas genéricas | Se atienden con el genérico |

**Origen vs destino.** En un cobro a cliente (ingreso) lo relevante es la plataforma **donde entró** el dinero (destino): Registrar pago ya usa `banco_destino` y cae al `medio` (`LecturaComprobantePagoService::plataformaDe`). En un pago a un taller/asesora (egreso) es el **origen** (desde qué cuenta salió). La dirección la fija el adaptador, no el analizador; el borrador conserva ambos.

### 4.1 Referencias (prioritario)
Reglas de diseño, acordes con lo pedido:
1. **El texto original nunca se altera**: se guarda tal cual (con ceros iniciales, mayúsculas/minúsculas, separadores). La normalización (`mayúsculas, solo [A-Z0-9]`) es una columna aparte y solo para buscar. **Nunca** se convierte a entero.
2. **El prefijo `M` no es una regla**: es una *pista* del analizador Nequi (puntúa más a un candidato `M\d{6,}` cuando el documento ya fue reconocido como Nequi). Un código `M…` en otro banco no se promueve; un movimiento Nequi sin `M` se acepta si trae etiqueta.
3. **Candidatos con contexto y confianza**, no «el primero»: cada candidato lleva `valor`, `etiqueta_vecina`, `tipo` (referencia / transacción / operación / comprobante / aprobación / CUS / movimiento), `fuente` (etiqueta | patrón sin etiqueta), `confianza` (0–1; combina etiqueta, patrón del proveedor y la confianza por palabra de Tesseract ya disponible) y `riesgos`.
4. **Exclusiones por tipo de dato** (se descartan o se bajan de puntaje): celular (10 dígitos que empiezan por 3, o igual a un número ya visto en una etiqueta de celular/«Número Nequi»), cuenta (guiones, 8–20 dígitos cerca de «cuenta»), valor monetario (cerca de `$`), fecha, número de pedido ByLopez (formato propio, ver §5), código QR / URL, llaves (`@usuario`).
5. **Selección:** si hay un candidato con confianza clara (≥0,8 y separación ≥0,2 del siguiente) se propone; si hay empate o confianza baja se propone **vacío + lista de candidatos** («elige la referencia»). La interfaz los muestra como botones; **nada se rellena a ciegas**.
6. **Confusiones del OCR** (0/O, 1/I, 5/S, 8/B): ya se avisa por confianza < 85; se añade una consulta *tolerante* para duplicados (comparar también con variantes 0↔O, 1↔I, 5↔S, 8↔B) **solo para avisar**, nunca para modificar el valor.

---

## 5. Detección de posibles duplicados

Qué hay hoy: huella de archivo (sha256) y de operación (`banco|referencia|fecha|valor|moneda|dirección`) en CC y comisiones; en pagos de clientes se guarda el sha256 en el evento pero no se consulta, y mi aviso por referencia (sin commit) compara solo `referencia_normalizada`.

Propuesta de **niveles** (todos son **avisos**, ninguno bloquea):

| Nivel | Señal | Mensaje | Qué se muestra |
|---|---|---|---|
| **Archivo idéntico** | Mismo sha256 en cualquier fuente | «Este archivo ya respalda otro registro» | solo si es visible para el usuario |
| **Duplicado de transacción** | Misma huella: plataforma + referencia + fecha + monto (+ dirección) | «Posible transferencia ya registrada» | idem |
| **Misma referencia, mismo medio** | `plataforma` igual + `referencia_normalizada` igual, otro archivo o dato | «Esta referencia ya aparece en otro pago» | idem |
| **Coincidencia parcial** | Sin referencia legible: mismo monto + fecha + plataforma | «Hay pagos con el mismo valor y fecha; verifica» | idem, texto más suave |
| **No aplica** | Referencia igual pero **plataforma distinta** | no se avisa (las referencias no son únicas entre bancos) | — |

Reglas:
- **No se asume unicidad global de una referencia.** La señal exige plataforma (o banco) igual; la referencia sola solo se avisa como parcial y cuando la plataforma es desconocida.
- **Mismo soporte en pedidos distintos** (E) y **en módulos distintos** (F): se consulta con las **fuentes** de cada módulo (`FuenteOperacionesExistentes`). Una fuente por libro; **no se mezclan** pagos de clientes con pagos a asesores/talleres (la dirección ingreso/egreso va en la huella).
- **Privacidad (obligatoria):** el resultado se calcula en el servidor y se **filtra por alcance** del usuario (`AlcanceDePagos`, permisos por vínculo de CC). Para coincidencias **no visibles**: aviso genérico «Esta referencia ya aparece en otro registro que no puedes ver. Consulta con administración», **sin** id, cliente, teléfono, monto ni fecha. Detalle solo para administradores con alcance «todos». (Hoy mi servicio de Registrar pago ya filtra por alcance, pero **omite en silencio** las no visibles: debe dar el aviso genérico.)
- Sin tablas nuevas para esto: se usan `bylopez_va_pagos` (`referencia_normalizada`, `plataforma`), `PagoEvento.datos.sha256`, `bylopez_va_comision_soportes`, `bylopez_cc_cartera_soportes`. Si la consulta por sha256 en `PagoEvento.datos` (JSON) resultara lenta, la alternativa mínima es un índice generado sobre ese campo; se mide antes.
- La idempotencia de cada operación **no cambia**.

---

## 6. Interfaz común

Un solo componente (parcial Blade + Vue, estilos en línea o de Bagisto como en el pegado actual, porque Tailwind no escanea ByLopez) con esta API:

```
<v-comprobante-lector
   url-leer="…/leer-comprobante"   direccion="ingreso|egreso"
   :esperado="{ monto, fecha? }"   :campos="{ monto, fecha, plataforma, referencia }"
   @leido="…"  @cambio="…" />
```
Qué da (ya existe en Registrar pago, hoy copiado dentro de `detalle.blade.php`): adjuntar, Ctrl/Cmd+V acotado a la modal abierta, botón «Pegar imagen», vista previa con tamaño, quitar/reemplazar, «Analizando comprobante…», campos sugeridos **solo si están vacíos o sin editar**, advertencias, candidatos de referencia, «Volver a leer», descarte de lecturas tardías, registro bloqueado solo **mientras** lee (con **tiempo de espera** y botón para continuar manual: hoy el timeout es 150 s; debe bajar a ~45 s y no bloquear).
Cada pantalla solo define: qué campos mapea y qué dirección tiene.

Pendiente de resolver en UX (decisión tuya): el cuadro «Pegar» que muestra el navegador al usar «Pegar imagen» es del navegador (no se puede quitar); en computador conviene Ctrl+V y el botón queda para celular (te propuse dos variantes; sin respuesta aún).

---

## 7. Monto, fecha y hora (reglas)

- **Monto:** formato colombiano (`.` miles, `,` decimales) ya soportado; se rechazan etiquetas de saldo/comisión/costo/cupo/GMF/IVA/cuenta/teléfono. Se compara con el **valor esperado** del formulario (saldo): igual → «coincide con el saldo» (informativo, **no** «pago confirmado»); mayor → advertencia y **no** se llena; menor → se llena y se recuerda que es un abono parcial. **Nunca** se sobrescribe un monto que el usuario editó (hoy la lectura sí reemplaza el monto por defecto del pedido —el saldo—, que es el único valor «no editado»; se añadirá una marca `tocado` para respetar ediciones).
- **Fecha/hora:** solo la **transacción** impresa en el comprobante. No se usa la fecha de WhatsApp, de carga ni de registro. Futura, imposible o **ambigua** (`03/04/2026`, ambos ≤ 12) → advertencia y campo vacío para revisión (hoy no se avisa de ambigua: se corregirá). Zona horaria: la del aplicativo (`America/Bogota`); la comparación «futura» debe hacerse en el servidor con esa zona, no solo en el navegador.

---

## 8. Tres conceptos que no se mezclan

| Concepto | Quién lo decide | Qué habilita |
|---|---|---|
| **Comprobante leído** | El OCR | Solo propone datos |
| **Comprobante coherente** | Reglas del motor (monto/plataforma/referencia sin contradicciones, sin duplicado) | Solo un indicador informativo («sin inconsistencias evidentes») |
| **Pago confirmado** | El proceso financiero de cada módulo (revisión de Cartera, conciliación) | Acreditar cartera, habilitar comisiones, pagar |

Reglas: la lectura **nunca** dice «verificado»; no acredita, no habilita comisiones, no reduce obligaciones, no paga a talleres. Un comprobante puede estar **manipulado**: el motor no certifica autenticidad ni ingreso real (se dice en la interfaz).

---

## 9. Auditoría y trazabilidad

Hoy: CC y comisiones guardan `lectura_estado`, `lectura_proveedor` (con `VERSION` del analizador), `lectura_resultado` (borradores) y el trazado detectado/corregido en el abono; pagos de clientes guardan el evento de evidencia (nombre, mime, sha256) y no guardan la lectura.
Propuesta mínima **sin tablas nuevas**: en el `PagoEvento` de evidencia agregar a `datos` (JSON existente) `lectura: { analizador, version, plataforma, referencia_original, referencia_normalizada, campos_propuestos, campos_corregidos, advertencias, leido_en }`. **No** guardar el texto OCR completo (datos personales) ni el nombre del titular. Lectura repetida del mismo archivo: idempotente (misma versión → se reutiliza el resultado; no se crean eventos financieros).
*Decisión a aprobar:* guardar o no este trazado en pagos de clientes (sin él no hay forma de saber luego qué sugirió el lector y qué corrigió la persona).

---

## 10. Seguridad

Ya cumplido: MIME por contenido; 10 MB; disco privado con nombre aleatorio; descarga autorizada con `nosniff`/`no-store`; lectura 100 % local (sin Claude ni otro servicio); el archivo no sale del servidor; temporales eliminados en `finally`; el texto leído se trata como datos.
A reforzar: (1) **concurrencia** del OCR (3 núcleos): máximo 1–2 lecturas simultáneas con cola corta y mensaje «el lector está ocupado, completa manual o reintenta»; (2) **tiempo** total por petición < 90 s (límite del FPM) y memoria (límite de megapíxeles ya existe); (3) **PDF**: poppler con límites de páginas (10) y tiempo; no abrir PDF con JavaScript/enlaces (solo `pdftotext/pdftoppm`); (4) **no registrar texto OCR en logs** (revisar que ningún `catch` lo imprima; hoy los mensajes de excepción no incluyen contenido); (5) la lectura de Registrar pago **no guarda** el archivo; (6) rutas privadas nunca en respuestas JSON; (7) aislamiento entre asesores en el aviso de duplicados (§5).

---

## 11. Dependencias del servidor (pruebas) y procedimiento exacto

Estado (§2): faltan `tesseract-ocr`, `tesseract-ocr-spa`, `poppler-utils`; no tengo `sudo`. **No instalaré nada sin tu aprobación explícita de esa operación** y debe ejecutarla quien tenga permisos de administrador del servidor.

Procedimiento propuesto (solo pruebas; producción aparte y después):
```
# 1) Verificación previa (sin cambios)
apt-cache policy tesseract-ocr tesseract-ocr-spa poppler-utils
df -h /var /tmp ; free -m
# 2) Instalación controlada (administrador)
sudo apt-get update
sudo apt-get install --no-install-recommends tesseract-ocr tesseract-ocr-spa poppler-utils
# 3) Verificación posterior
tesseract --version ; tesseract --list-langs ; pdftotext -v ; pdftoppm -v
# 4) Modelo de español recomendado (calidad «best», ya probado en desarrollo), como usuario de la aplicación
mkdir -p ~/htdocs/pruebas.alpz.com.co/storage/app/tessdata
#   copiar spa.traineddata + eng.traineddata + carpeta configs/ (archivo tsv) de tessdata_best
# 5) Variables opcionales en .env (solo si hace falta)
CC_COMPROBANTES_TIEMPO_MAX=60
# 6) php8.3 artisan optimize:clear
```
Rollback: `sudo apt-get remove tesseract-ocr tesseract-ocr-spa poppler-utils` (no toca datos de la aplicación). Riesgo: bajo (paquetes de Ubuntu, sin servicios residentes); consumo de RAM solo durante cada lectura.
Después del paso 3 puedo correr el diagnóstico completo y la prueba de lectura con fixtures sintéticos **en una base de QA**, no en la de pruebas con datos.

---

## 12. Riesgos

**Financieros:** (1) el usuario confunde «leído» con «verificado» → textos explícitos y ningún estado «verificado»; (2) completar un monto/fecha/plataforma errónea y registrar sin revisar → solo se llenan campos vacíos, con aviso y resaltado; la regla de saldo del servidor sigue siendo la autoridad; (3) falso positivo de duplicado que frene un pago legítimo → solo avisos; (4) falso negativo de duplicado por 0/O → consulta tolerante; (5) comprobante manipulado → se advierte que no certifica; (6) mezclar ingresos y egresos al buscar duplicados → fuentes separadas y dirección en la huella.
**Técnicos:** (1) CPU/RAM de pruebas (3 núcleos, ~2 GB) → semáforo; (2) tiempos > 90 s del FPM → límite 60 s y degradar a manual; (3) tocar `ParserTextoComprobante` afecta a CC y comisiones → subir `VERSION` (relectura de soportes viejos), suite de formatos como regresión; (4) tres almacenes distintos de soportes → no migrar, solo consultar; (5) copiar el componente a cada pantalla → un parcial único; (6) autoload si se crea paquete nuevo (Opción 2).

---

## 13. Plan de implementación por fases (con compuertas)

| Fase | Contenido | Toca contratos / reglas de dinero | Compuerta |
|---|---|---|---|
| **A** | Este inventario y diseño | No | Tu revisión |
| **B1** | Pruebas de caracterización del parser actual (sus 8 casos + CC y comisiones) como red de seguridad | No | — |
| **B2** | Semáforo de concurrencia y tiempo máximo real en `LectorTesseract`; opción de idiomas del sistema | Cambia un detalle interno, mismo contrato | **OK** |
| **C1** | Analizadores por proveedor + candidatos de referencia + exclusión de celular/cuenta/pedido + Bre-B y «código de la transacción»; subir `VERSION` | Parser: cambia resultados (más correctos) | **OK + comprobantes Bre-B de ejemplo** |
| **C2** | Fuente de duplicados de **pagos de clientes** (sha256 + plataforma + referencia), aviso genérico para no visibles | Solo lectura | OK |
| **D** | Componente visual común (extraído de Registrar pago) con tiempo de espera y «tocado» | No | OK tras ver pantalla |
| **E1** | Registrar pago (commit de lo hecho + componente común) | Solo UI y lectura; sin tocar `RegistrarPagoService` | OK de despliegue en pruebas |
| **E2** | Abonos de comisiones: reemplazar su copia de la interfaz por el componente común | UI; lectura ya existente | OK |
| **E3** | CC: mismos avisos y candidatos (su modal ya lee; se alinea) | UI; sin tocar saldos | OK |
| **E4** | Reembolso de crédito (egreso): adjuntar con lectura | Nuevo uso; sin cambiar reglas | OK |
| **F** | Regresión integral (Cartera, comisiones, CC, Registrar pago) en base de QA aislada + pruebas responsive reales | — | Entrega |
Logística (cobro reportado) queda **fuera** hasta que decidas si admitirá adjunto (cambio de regla).

---

## 14. Pruebas previstas (30 casos pedidos → dónde cae cada uno)

Fixtures sintéticos (imágenes dibujadas, como `CarteraLecturaLocalTest`; nunca comprobantes reales) en base de QA aislada:
- **Parser/Analizadores:** 1 Nequi alfanumérico · 2 referencia con `M` · 3 celular que parece referencia · 4 Daviplata · 5 Bancolombia · 6 Bre-B (necesita formato real) · 7 sin referencia legible · 8 varias cantidades · 9 fecha ambigua · 12 fecha futura · 15 referencias iguales en plataformas distintas · 18 PDF multipágina · 19 imagen borrosa.
- **Servicios/HTTP:** 10 monto > saldo · 11 monto < saldo · 13 archivo duplicado · 14 referencia duplicada con otro archivo · 16 combinado con dos soportes · 17 OCR no disponible · 20 archivo enorme · 22 reintento · 23 sin autorización · 24 coincidencias ajenas (aviso genérico) · 25 el pago sigue pendiente tras adjuntar.
- **Navegador (headless, ya hay arnés):** 21 cambio de archivo durante la lectura · 30 responsive (390, 768, 1440; Chromium y WebKit).
- **Regresión:** 26 comisiones · 27 Cartera · 28 pagos de CC · 29 pagos de Ventas Asesor.
- **No se puede afirmar sin dispositivo:** Safari/Chrome en iPhone y Android (solo compatibilidad documentada).

---

## 15. Decisiones que necesitan tu aprobación

1. **Dónde vive el motor:** Opción 1 (dejar en `CorteConfeccion`, recomendada) u Opción 2 (paquete `Comprobantes` con alias y `dump-autoload`).
2. **Instalar en pruebas** `tesseract-ocr`, `tesseract-ocr-spa`, `poppler-utils` (por un administrador) y copiar `tessdata_best`.
3. **Bre-B (y cualquier plataforma sin fixture):** enviar 2–3 comprobantes **anonimizados** (o describir sus etiquetas). Sin esto el analizador de Bre-B no se puede validar; no lo inventaré.
4. **Cambiar el parser** (subir `VERSION` a 3): corrige el celular-como-referencia, agrega candidatos, Bre-B y fecha ambigua. Reanaliza soportes ya leídos al «Volver a leer».
5. **Aviso de duplicados**: confirmar que (a) es solo advertencia y (b) para coincidencias que el usuario no puede ver se muestra el texto genérico sin datos.
6. **Trazado de la lectura** en el evento de evidencia de pagos de clientes (sin tabla nueva): sí/no.
7. **Commit y despliegue en pruebas** de lo ya hecho (pegado ya desplegado; lectura en Registrar pago sin commit).
8. **Logística/recaudos:** decidir si algún día admitirán adjunto (cambio de regla; no se toca ahora).
9. **Pegar imagen en computador:** botón «Presiona Ctrl+V» (recomendado) o conservar el botón con el cuadro del navegador.

---

## 16. Validación con comprobantes reales (2026-11-29) — diagnóstico

**Archivos efectivamente analizados: 6** imágenes entregadas por Camilo en la conversación (carpeta temporal privada de la sesión; **no se copiaron** a `tests`, `docs` ni a ninguna carpeta versionada). OCR real con Tesseract 5.5.3 de este equipo, analizador **v2 sin cambios**, con dos modelos: español `tessdata_best` (el recomendado) e inglés (lo que habría en pruebas si no se copia el modelo). Todos los valores de abajo están **anonimizados** (referencias enmascaradas, sin nombres, teléfonos ni cuentas).

### 16.1 Formatos encontrados

| # | Formato | Plataforma | Red | Etiqueta del monto | Etiqueta de fecha | Identificador | Candidatos que confunden | Origen / destino visibles |
|---|---|---|---|---|---|---|---|---|
| R1 | Compra por QR, «Compra exitosa» | Davivienda (**solo** en texto vertical del margen) | Redeban (pago QR a comercio) | «Valor» | «Fecha y hora de la transacción» (mes en letras) | «Número de aprobación», **35 dígitos** | código del comercio (10 díg., ceros iniciales), IP del dispositivo, IVA/impoconsumo/propina $0 | destino = comercio (nombre), origen no |
| R2 | Envío entre cuentas, «Envío Realizado» | Nequi | — | «¿Cuánto?» | «Fecha» (… a las …) | «Referencia» `M` + 8 díg. | «Número Nequi» (celular con espacios) | no |
| R3 | «Pasaste Plata a otro DaviPlata» | DaviPlata | — | «Valor» | «Fecha y hora de la transacción» | **solo** «Número de aprobación», 6 díg. | celular del destinatario y de «Desde» | origen DaviPlata («Desde») |
| R4 | «Transferencia enviada», **«Transferencia por llaves»** | Bold | **Bre-B (llaves)** | importe grande sin etiqueta + «Se debitará…» | fecha numérica con segundos bajo el importe | «ID de transacción», **alfanumérico** 10 | número de cuenta (12 díg.), llave = celular | **Origen** Banco Bold · **Destino** Entidad DaviPlata (etiqueta y valor en la misma línea) |
| R5 | Recibo impreso de corresponsal (Puntored), foto de pantalla de PC | Punto Nequi | — | «Valor» **con coma de miles** (`$250,000`) | «Fecha» ISO + «Hora» | «ID Transacción» 10 díg. + «Cód. Autorización» `M`+8 | «N°. Cuenta» (= celular), «C.UNICO» (código del punto), línea de atención | no |
| R6 | Envío **por llave** a otro banco, **foto del celular con la mano** | Nequi | **Bre-B (llave)** | «Valor de venta» (OCR: «Valor deventa») | «Fecha» (OCR: «alas») | «Referencia» `M` + 8 díg. | **la llave** (= código de comercio de ByLopez), celular de «¿Desde dónde…?» | destino «Banco destino» Bancolombia |

Observaciones de formato: (a) **Bre-B nunca aparece escrito**: se reconoce por «llave», «Tipo de llave», «Transferencia por llaves»; la entidad que emite (Bold, Nequi) es distinta de la red. (b) La **llave/código de comercio de ByLopez se repite** en R1 y R6: es el dato del receptor, **no** un identificador de la operación (nunca debe servir para duplicados). (c) Una misma plataforma tiene **varios formatos** (Nequi: R2, R5, R6).

### 16.2 Precisión del analizador v2 (real, por campo)

| Campo | Modelo español | Modelo inglés |
|---|---|---|
| Plataforma | **5/6** (R1 sin plataforma: solo está en texto vertical) | 4/6 (R4 lee «Bod cr») |
| Valor | **6/6** (incluye la coma de miles de R5) | 6/6 |
| Fecha | **6/6** | 6/6 |
| Hora | **6/6** | 6/6 |
| **Referencia** | **4/6** | 4/6 |
| Destino (cuando aparece) | 2/2 | 2/2 |
| **Comprobante completo** (todos los campos, referencia incluida) | **3/6** | 2/6 |
| Tiempo por imagen | 1,3–7,5 s | 0,6–6,9 s |

Errores y causa:
- **R4** (español): ID alfanumérico leído con `8→S` en la 3.ª posición (OCR). El lector **sí lo marcó** «verifica la referencia» (confianza < 85). Con inglés salió bien, pero la plataforma salió «Bod cr». Además, en texto sintético equivalente la referencia **se pierde** si el OCR lee la etiqueta como «1D de transacción» (v2 solo acepta «ID»).
- **R6**: la referencia **no aparece en el texto del OCR** de la imagen completa (dedos y borde del teléfono desordenan la segmentación). Recortando la zona inferior de la pantalla se lee **correcta**; un recorte genérico por franjas **no** la rescató. Conclusión: con fotos de pantalla tomadas con la mano no se puede prometer la referencia → **revisión humana**.
- **R1**: plataforma vacía (correcto no inventarla). Girando la imagen −90° el OCR **sí** encuentra «Davivienda»: una pasada extra opcional lo resolvería (+2–4 s), solo cuando la plataforma falte.
- **R5** (inglés): la referencia sale con un carácter basura al final (`…4a`). Con español, correcta.

### 16.3 Pruebas sintéticas creadas

`packages/ByLopez/CorteConfeccion/tests/Fixtures/ComprobantesSinteticos.php`: los 6 formatos con **datos ficticios** y el texto tal como lo entrega el OCR (con sus errores típicos), más los 4 casos de brecha de la Fase A. `tests/Feature/LectorFormatosSinteticosTest.php` fija lo que v2 resuelve y deja como `todo` lo que debe resolver v3.
Matriz v2 sobre los sintéticos: **6/6 formatos correctos en los campos esperados salvo** R4-referencia («1D»), y las 4 brechas (celular como referencia, origen/destino en la misma línea, código `M` sin etiqueta, fecha ambigua). Ejecución en el entorno correcto (`lpz-leer`, autoload propio): **23 aprobadas, 10 `todo`**, y `CarteraLecturaFormatosTest` (Corte y Confección) sigue verde.

---

## 17. Propuesta concreta del analizador v3

Todo dentro de `ParserTextoComprobante` (y piezas pequeñas que él usa), **misma API** `parsear(string): BorradorOperacion`, `VERSION = '3'`. Sin tablas nuevas, sin tocar reglas de dinero ni módulos.

### 17.1 Cambios de extracción
1. **Etiquetas tolerantes al OCR**: comparar etiquetas con variantes conocidas (`1D/lD/ID`, `Negui→Nequi`, `Valor deventa/Valordeventa`, `alas→a las`, `N”./N°./No.`), sin fuzzy global.
2. **Etiqueta y valor en la misma línea** («Banco origen Davivienda», «Entidad Daviplata», «Banco S Bold», «ID de transacción X», «Llave X»): partir la línea en etiqueta conocida + resto.
3. **Candidatos de referencia** (nuevo campo aditivo `candidatos` en el borrador): `{original, normalizado, tipo (referencia|id_transaccion|aprobacion|autorizacion|cus|comprobante), etiqueta, fuente (etiqueta|patron), confianza 0–1, advertencias}`. Se propone **uno** solo si destaca (≥ 0,8 y 0,2 sobre el siguiente); si no, `referencia = null` + lista para que la persona elija.
4. **Exclusiones por tipo** (bajan a 0 o se descartan): celular (10 díg. que empiezan por 3, con o sin espacios, o igual a un número con etiqueta de celular/«Número Nequi»/«Desde»/«¿Desde dónde…»), **llave** (cualquier valor bajo «Llave»), **código del comercio**, **N° de cuenta**, **C.UNICO**, IP, importes, fechas, líneas de atención.
5. **Nequi `M`**: patrón `M\d{7,9}` con **bonificación solo si el documento ya se reconoció como Nequi**; sin etiqueta se acepta con confianza media y aviso. Un `M…` en otro banco no se promueve.
6. **0/O y 8/S contextual**: solo en formatos de **dígitos fijos** (Nequi `M`+dígitos, aprobaciones e ID numéricos): si el OCR trae `MO7…` se propone `M07…` **como candidato alternativo**, se conserva el original y se avisa «posible confusión 0/O». En IDs **alfanuméricos** (Bold) **no** se corrige: se avisa por confianza (como hoy).
7. **Bre-B**: campo aditivo `red = 'Bre-B'` cuando aparezcan «llave», «Tipo de llave», «Transferencia por llaves» o «Bre-B»; la plataforma sigue siendo la entidad emisora y el destino la entidad receptora.
8. **Fecha ambigua**: numérica con día y mes ≤ 12 y sin otra pista → `fecha = null` + «fecha ambigua: revisa»; ISO (`2026-10-30`) y meses en letras no son ambiguos. Nunca se completa un año ausente.
9. **Plataforma por verificar**: si ningún proveedor supera el umbral → `medio = null` + aviso; pista «pago QR (Redeban)» cuando aplique. Pasada **opcional** con la imagen girada ±90° **solo** si falta la plataforma (R1).
10. **Fotos de pantalla**: si falta la referencia y la imagen parece foto (bordes oscuros, perspectiva), aviso específico «foto de pantalla: copia la referencia a mano o envía una captura».

### 17.2 Cuándo pedir revisión humana (siempre visible, nunca bloqueante)
Referencia con confianza < 0,8 o con candidatos empatados · posible confusión 0/O, 8/S, 1/I · plataforma por verificar · fecha ambigua, futura o imposible · varios importes distintos · monto distinto del saldo · foto de pantalla sin referencia · código corto (DaviPlata, 6 díg.) usado para duplicados · PDF con varias páginas.

### 17.3 Duplicados (clasificación)
| Clase | Regla |
|---|---|
| **Coincidencia exacta** | mismo sha256 **o** misma huella completa (plataforma + referencia normalizada + fecha + valor + dirección) |
| **Posible misma transacción** | misma plataforma + misma referencia (o su variante 0/O) con fecha o valor distintos; u otra imagen con la misma huella (recorte, otro formato) |
| **Coincidencia parcial** | sin referencia legible: misma plataforma + valor + fecha; o referencia igual con plataforma desconocida |
| **Sin coincidencia conocida** | nada de lo anterior (no garantiza que la operación exista) |
Reglas: códigos **cortos** (DaviPlata, 6 díg.) nunca bastan solos: exigen valor y fecha · la **llave o código de comercio** del receptor nunca entra en la huella · referencias iguales en plataformas distintas no se avisan · lo que el usuario no puede ver se avisa sin datos · solo avisos; la idempotencia de cada módulo no cambia.

### 17.4 Rendimiento propuesto (pruebas: 3 núcleos, ~2 GB libres, FPM 90 s)
Imagen ≤ 10 MB y ≤ 12 MP (ya existe) · PDF de pagos ≤ 5 páginas · **1 lectura simultánea** por servidor (bloqueo con espera ≤ 15 s; si no, «lector ocupado») · tiempo total ≤ 45 s por petición · pasadas: 2 base (segmentación 4 y 6) + extras **solo si faltan campos** (ampliada ×2, girada) · sin procesamiento masivo · el modelo **español** debe estar en `storage/app/tessdata` (con inglés la plataforma bajó de 5/6 a 4/6).

### 17.5 Impacto en módulos existentes
Corte y Confección y Comisiones usan el mismo analizador: con `VERSION = '3'` sus lecturas guardadas **no cambian** hasta «Volver a leer» (la reutilización compara la versión). Los campos nuevos (`candidatos`, `red`) son **aditivos** en `BorradorOperacion::aArray()`; `desdeArray()` los ignora si faltan. Regresión obligatoria: `CarteraLecturaFormatosTest`, `CarteraLecturaLocalTest`, `CarteraComprobantesTest`, `CarteraHttpTest`, `Com07CuentaComprobantesTest`, `PagI/PagH` y los sintéticos. Ninguna regla de saldo, aplicación, comisión ni pago cambia.

### 17.6 Código a modificar (cuando se apruebe)
`ParserTextoComprobante.php` (etiquetas, misma línea, candidatos, exclusiones, Nequi M, 0/O, Bre-B, fecha ambigua, VERSION 3) · `BorradorOperacion.php` (campos aditivos `candidatos`, `red`) · `LectorTesseract.php` (pasada girada opcional, límite de concurrencia y de tiempo) · pruebas: quitar los `todo` a medida que se resuelven. Adaptadores (Registrar pago, comisiones, CC) se tocan **después**, en la Fase E.

### 17.7 Decisiones pendientes
1. Aprobar la implementación del v3 tal como §17.1–17.6.
2. Copiar el modelo español `tessdata_best` a pruebas (además de instalar Tesseract/poppler, §11).
3. Pasada girada ±90° solo cuando falte la plataforma (+2–4 s): sí/no.
4. Clasificar el pago QR de R1 como «Davivienda» (si la pasada girada lo confirma) o siempre «por verificar».
5. Conservar o no las salidas privadas de esta evaluación (están solo en la carpeta temporal de la sesión; propongo borrarlas al terminar).

---

## 18. Analizador v3 implementado (2026-11-29)

Aprobado por Camilo: v3, giro de 90° solo si falta la plataforma, Davivienda solo si se confirma como **entidad emisora**, instalación de Tesseract/español/poppler **solo en pruebas**, borrar las copias privadas al terminar.

**Qué hace ahora** (`ParserTextoComprobante` VERSION 3, `BorradorOperacion`, `LectorTesseract`, `Config/comprobantes.php`):
- Etiquetas tolerantes al OCR («1D», «Negui», «Valor deventa»), «Referencia No.» (incluye UUID), «RRN», «Aprob», «Usted envió».
- Banco origen/destino con etiqueta y entidad en la **misma línea**; «Producto destino/origen» como secciones; «a la llave <entidad>», «Recarga/Depósito Nequi» como **destino**; el texto promocional del banco no cuenta para la plataforma.
- **Candidatos** de identificador (`candidatos`: original intacto, propuesto, normalizado, tipo, etiqueta, fuente, confianza, avisos); exclusión de celulares, llaves, código de comercio, cuenta, C.UNICO e IP; dos valores con la misma etiqueta → no se elige ninguno.
- Nequi `M…` sin etiqueta solo si el comprobante es Nequi (con aviso); corrección 0/O, 1/I, 5/S, 8/B **solo** en `M`+dígitos, con el original conservado; los IDs alfanuméricos no se corrigen (aviso de confianza).
- `red = 'Bre-B'` (llaves); la plataforma sigue siendo la entidad emisora.
- Fecha numérica ambigua (día y mes ≤ 12): con entidad colombiana reconocida se interpreta día/mes **y se pide verificar**; sin entidad se deja vacía. (Ajuste sobre §17.1.8: dejarla siempre vacía rompía comprobantes colombianos legítimos como `02/11/2026`.)
- Giro ±90° solo si falta la plataforma; se acepta **únicamente** el nombre legal «Banco X S.A.» / «X S.A. Compañía de Financiamiento» y **nunca** si coincide con la entidad que recibe; si no, «por verificar».
- Una lectura a la vez por servidor (`CC_COMPROBANTES_CONCURRENCIA=1`, espera 15 s, luego «lector ocupado»); tiempo máximo 45 s (`CC_COMPROBANTES_TIEMPO_MAX`); giro desactivable (`CC_COMPROBANTES_GIRAR`).

**Resultados contra los mismos 6 comprobantes reales (modelo español):**

| Campo | v2 | v3 |
|---|---|---|
| Plataforma | 5/6 | **6/6** (R1 por el texto vertical legal, con aviso) |
| Valor / fecha / hora | 6/6 | 6/6 |
| Referencia | 4/6 | 4/6 (R4: 8↔S en ID alfanumérico, **avisado**; R6: foto con la mano, la referencia no está en el texto del OCR → revisión humana) |
| Destino | 2/2 | 2/2 |
| Comprobante completo | 3/6 | **4/6** |

Seis comprobantes bastan para mejorar el lector, **no** para afirmar una precisión bancaria general.

**Segunda entrega de Camilo (5 capturas):** Davivienda «Transferir a una llave» (UUID), DaviPlata recortado, corresponsal Wompi/Bancolombia «Recarga Nequi» (recibo en papel), app con «Producto destino/origen» (dos). **No llegaron como archivos** a la sesión (solo visibles en la conversación): no se pasaron por el OCR real. Se usaron para el diseño y se reprodujeron como casos sintéticos (datos ficticios).

**Pruebas (entorno `lpz-lector` con autoloader propio, base `lpz_cf_test`):**
- `LectorFormatosSinteticosTest`: **19/19** formatos (6 reales + 5 de la segunda entrega + 4 brechas + 4 casos v3).
- `LectorCaracterizacionTest` 5/5 · `LectorV3GiroYTurnoTest` 5/5 (giro con «Banco Davivienda S.A.», mención suelta no basta, entidad receptora rechazada, giro desactivado, turno ocupado).
- Regresión Corte y Confección (`CarteraLecturaFormatos/LecturaLocal/Comprobantes/Http/Cuenta`): todo verde, 1 omitida; la falla previa `Mo009911` **ahora pasa** (corrección 0/O). Comisiones `Com07CuentaComprobantesTest` 7/7.

**Pendiente / límites:** el aviso específico «foto de pantalla» (§17.1.10) no se implementó: queda «referencia ilegible»; «Aprob» a mitad de línea no se toma como autorización (la referencia RRN sí); con el modelo inglés la plataforma de Bold sale «Bod cr»: el modelo español es necesario en el servidor.
