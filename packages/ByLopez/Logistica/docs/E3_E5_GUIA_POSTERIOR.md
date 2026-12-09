# E3–E5 · Despachar con guía pendiente y agregarla después

Fecha: 2026-12-08 · Rama `feat/e3e5-guia-posterior` (base `develop` 0a86b77fd7, que ya incluye E1/E2).
Diseño de origen: `DISENO_ENTREGA_RAPIDA_Y_GUIA_POSTERIOR.md` §6–§10. Reglas definidas por Camilo el 2026-12-07/08.

## 1. Reglas de negocio aprobadas

| Regla | Decisión |
|---|---|
| ¿Qué guías pueden quedar pendientes? | Las que **genera la transportadora** (no 99 Envíos). Aplica a cualquier transportadora con guía externa; nunca a guía interna GI. |
| ¿El paquete sale? | Sí: Shipment real, inventario descontado, sale de «Sin despachar». |
| Flete | Se escribe **después**, al agregar la guía: ahí es **obligatorio** (> 0) para quien la agregue, asesora incluida (Camilo, 2026-12-08). Al despachar puede quedar vacío, aun si lo paga ByLopez. El recaudo queda fijado al despachar. |
| ¿Quién agrega la guía? | Cualquier administrador o asesora: quien despacha o ve guías (todo pedido) y la asesora en los pedidos que ve (`AccesoGuiaPedido`). |
| ¿Y si ya tenía flete al despachar? | Cambiarlo en «Agregar guía» exige `logistica.guias.corregir` y motivo. Siempre queda en el historial y la cuenta de la transportadora se recalcula. |
| Aviso | Indicador «Guías pendientes» en Despachos: normal (salió hoy), seguimiento (desde el día siguiente), prioritaria (> 48 h). Sin notificaciones a nadie. |

## 2. Esquema (migración `2026_12_08_100023_guia_pendiente_en_guias`)

- `bylopez_lg_guias`:
  - `numero_guia` admite NULL;
  - columnas nuevas `estado_guia` (por defecto `registrada`) y `guia_registrada_en/_por_admin_id/_por_name_snapshot`;
  - índice `(estado_guia, created_at)`.
  - CHECK `bylgg_estado_guia_chk` (valores).
  - CHECK `bylgg_pendiente_chk`: pendiente ⇔ número NULL, y una pendiente solo tiene origen `directa_transportadora`.
  - El UNIQUE (transportadora, número) sigue igual: varios NULL no chocan.
- `bylopez_lg_guia_correcciones`:
  - `numero_anterior` admite NULL;
  - columnas nuevas `tipo` (`correccion` | `incorporacion`) y `flete_anterior/flete_nuevo`.
  - El CHECK `bylggc_cambio_chk` se redefine: una incorporación tiene el número anterior NULL; una corrección sigue exigiendo un cambio real.
- Las filas existentes no cambian.
- `down()` se detiene si hay guías pendientes o incorporaciones. Se probó la ida y la vuelta.

## 3. Código

| Pieza | Qué hace |
|---|---|
| `DespachoService::despachar` + `SolicitudDespacho::$guiaPendiente` | Sin número ni PDF y con el origen forzado a `directa_transportadora`. El flete puede faltar (tampoco se exige si lo paga ByLopez: llega con la guía). Con guía GI → `GUIA_PENDIENTE_NO_APLICA`. La huella de idempotencia incluye la marca. |
| `AgregarGuiaService` | Bloquea la guía. Si ya está registrada con el mismo número devuelve lo mismo; con otro número, `GUIA_YA_REGISTRADA`. Valida patrón, número reservado GI y duplicado. Escribe el número, `estado_guia`, quién lo agregó, el historial (`incorporacion`) y `shipments.track_number`. El PDF opcional queda como versión 1. Si la guía salió sin flete, lo exige a cualquiera (`FLETE_REQUERIDO_GUIA_PENDIENTE`), sin motivo; cambiar uno ya fijado exige `guias.corregir` y motivo. Cuando escribe flete, llama a `sincronizarEnvio`. No toca Shipment, cantidades, inventario, recaudo ni Cartera. |
| `Guia::incorporando()` | Única ventana del modelo en la que una guía **pendiente** recibe el número (y el flete). Fuera de ella sigue siendo inmutable. |
| `CorregirGuiaService` | Sobre una guía pendiente responde `GUIA_AUN_PENDIENTE` («primero agrega la guía»). |
| `ConsultaGuiaService` | `pendiente`, `pendiente_nivel`, `falta_flete` (sin cifras) y `guia_agregada_*` por guía; el historial trae `tipo` y flete. |
| `ConsultaDespachoService` | Filtro `estado=guia_pendiente` e indicadores `guias_pendientes/seguimiento/prioritarias`. |
| `NivelGuiaPendiente` | Calcula normal, seguimiento o prioritaria según la fecha local y 48 h. |
| Rutas | `POST admin/logistica/guias/{guia}/agregar` (ACL `logistica.despachos`). `POST admin/ventas-asesor/pedidos/{pedido}/guias/{guia}/agregar` (ACL `ventas_asesor.pedidos.view_own`; la guía debe ser de ese pedido). |

No se crearon permisos ni se cambiaron los existentes.

## 4. Pantallas (paso a paso)

1. **Despachar (drawer).** Bajo el número de guía hay una casilla, **desmarcada por defecto** (casi todo sale con guía de 99 Envíos): «La guía la genera la transportadora (llega después)».
   - Desmarcada: el flujo de siempre.
   - Marcada: se ocultan número, origen y PDF, y aparece un recuadro amarillo con los 3 pasos (despachar; cuando llegue, «Agregar guía»; escribir número y flete).
   - El flete puede quedar vacío; una nota azul lo explica. El botón dice «Despachar con guía pendiente».
2. **Despachos.**
   - Cuarta tarjeta «Guías pendientes»: amarilla si hay alguna, roja si alguna pasa de 48 h. Un clic abre el filtro «Con guía pendiente».
   - En cada pedido, el aviso «Guía pendiente · transportadora», con su nivel y el botón «+ Agregar guía».
3. **Ver envío (drawer).** La guía pendiente muestra el mismo aviso. «Corregir» y «Adjuntar PDF» se ocultan hasta que se agrega. El historial muestra «Guía agregada: …» y el flete si cambió.
4. **Mis ventas y el detalle del pedido (asesora).** El mismo aviso, con su propio botón.
5. **Ventana «Agregar guía».** Una sola por pantalla, montada en `body`.
   - Número grande con el cursor ya puesto y PDF opcional.
   - Si salió sin flete: campo «Flete que cobró la transportadora», obligatorio para todos (asesora incluida). Si ya tenía flete: solo quien puede corregir guías lo ve y lo cambia con motivo.
   - El aviso dice «Falta agregar la guía y el flete…» cuando falta el flete.
   - Errores junto al campo; se borran al corregir.
   - Pantalla de éxito «¡Guía agregada!» con un botón «Listo», que recarga la página.
6. Textos de Cuentas, Cartera y WhatsApp: si no hay número muestran «Guía pendiente» o lo omiten.

## 5. Pruebas

`Logistica/tests/Feature/Log22GuiaPosteriorTest.php`: 11 pruebas, base exclusiva `lpz_cf_e1e2`.

| Prueba | Qué verifica |
|---|---|
| GP-1 | El despacho pendiente crea Shipment, descuenta inventario y fija flete y recaudo. |
| GP-2 | Sale sin flete (también si lo paga ByLopez); al agregar, el flete es obligatorio y la asesora lo escribe sin motivo; historial. |
| GP-3 | Con guía GI no aplica; un origen de 99 Envíos enviado por el formulario se ignora. |
| GP-4 | Idempotencia y CHECK de la base. |
| GP-5 | Agregar la guía no toca nada más; reintento, otro número, duplicado, GI y vacío. |
| GP-6 | Asesora: su pedido 200, ajeno 403, otro pedido en la ruta 404. |
| GP-7 | Flete: permiso, motivo e historial. |
| GP-8 | Corregir una guía pendiente pide agregarla primero. |
| GP-9 | Niveles, indicadores y filtro. |
| GP-10 | Endpoint de despacho. |
| GP-11 | Mis ventas y detalle: aviso, una sola ventana y su código; contexto del drawer. |

Prueba visual con Chrome headless sobre la base clonada `lpz_cf_visual_e3`:
- 1366 px (bodega y administrador) y 390 px (asesora), en modo claro y oscuro;
- sin errores de consola ni desborde horizontal.

Durante esa revisión se encontraron y corrigieron dos fallos que las pruebas de servidor no veían:
- un `@pushOnce` con id repetido descartaba el código de la ventana;
- en móvil la ventana quedaba dentro de la tabla oculta (se resolvió con `Teleport`).

## 6. Fuera de alcance

- E6: regularización histórica.
- Avisos fuera de pantalla: correo o resumen diario (D-ER8).
- Obligado al recaudo para guías de 99 Envíos operadas por Inter (D-ER7). No aplica a las pendientes, porque una pendiente nunca es de 99 Envíos.
