# 38 · Cuentas de recaudo: catálogo, asignación automática y acumulados

Fecha: 2026-12-29 (America/Bogota). Responsable funcional: Camilo Gaitán.
Estado: **FASES 1–6 IMPLEMENTADAS en local (2026-12-30)**. Mockups y D-CR-1/2/3 aprobados por Camilo el 2026-12-29. Pendiente: pruebas.alpz (fase 7) y producción (fase 8, con OK explícito).
Rama: `feat/cuentas-recaudo` (worktree `lpz-cuentas`), base `develop` b275bc520c.

## 1. Qué pide el negocio

1. Un catálogo de cuentas donde entra el dinero de las transferencias (Nequi, DaviPlata, llave Bre-B, cuentas bancarias), con dueño: ByLopez o un tercero (taller, cortador, otro).
2. Cada pago queda asociado **automáticamente** a la cuenta donde llegó, leyendo el comprobante. Nadie elige nada al registrar.
3. Un tablero con el acumulado por cuenta («tengo 10 cuentas y cada una tiene tanto»).
4. Una casilla **«Mostrar a clientes»**, solo para cuentas de ByLopez, decide qué cuentas aparecen en cotizaciones, mensajes de WhatsApp y lo que ve el cliente frecuente. Las cuentas de terceros nunca se muestran.
5. Más adelante: relacionar la cuenta del taller o del cortador con Corte y Confección.

## 2. Auditoría del estado actual

| Tema | Hoy | Consecuencia |
|---|---|---|
| Datos de pago mostrados | Textos sueltos en Configuración › Ventas Asesor › Cotizaciones › Pago (`nequi_numero`, `nequi_titular`, `llaves`, `banco_*`, `otros_medios`). | Solo cabe 1 banco y 1 Nequi. No hay «cuenta» como entidad. |
| Punto único de salida | `AjustesCotizacion::mediosDePago()`. Lo usan: `CotizacionService` (foto de la cotización), `MensajeCarteraClienteService` (WhatsApp de cartera) y `PedidosClienteService` (cliente frecuente). | Cambiar esa función cambia todo lo que ve el cliente, en un solo lugar. |
| Factura PDF | Vista de Bagisto (Webkul). **No muestra datos de pago.** | Mostrar cuentas en la factura exige sobrescribir una vista de Webkul (no se permite modificar el core) → decisión D-CR-5. |
| Pago | `bylopez_va_pagos`: `medio_cobro`, `plataforma` (nequi, bancolombia, davivienda, daviplata; obligatoria en transferencia), `referencia`, `estado`. **Sin cuenta destino.** | Hay que agregar la columna (aditiva, nullable). |
| Creación de pagos | `RegistrarPagoService` (pedido; también lo usa Logística: cobro en mostrador y entrega) y `RegistrarAbonoClienteService` (abono a varios pedidos). `AplicarCreditoService` crea pagos `credito_cliente` (no es dinero: no lleva cuenta). | Dos puntos donde enganchar la asignación. |
| Comprobante | Se guarda en `bylopez_va_pagos_eventos.datos` (`ruta`, `sha256`). Registro global de huellas en `bylopez_va_comprobantes_huellas`. | El archivo y su huella existen después de guardar: se puede leer en segundo plano. |
| Lectura | `LecturaComprobantePagoService::leer()` es un paso **aparte** que solo autocompleta el formulario y **no guarda nada**. Devuelve banco destino y remitente. | Lo leído no llega al guardar el pago. Hay que guardar la lectura por huella. |
| Lector | `ParserTextoComprobante` 3.4 separa secciones origen/destino y extrae `bancoDestino` y destinatario. **No extrae número, llave ni últimos dígitos del destino.** | Hay que ampliar el parser (versión 3.5). |
| Ingresos bancarios | Worktree `lpz-ingresos` **sin commit**: tabla `bylopez_ib_cuentas` (banco, alias, ultimos4, titular, tipo, plataforma_cartera, llave_enmascarada, activa). | Mismo concepto. Hay que diseñar **un solo catálogo** compatible con ese módulo. |
| Talleres y cortadores | `bylopez_cc_talleres` y `bylopez_cc_cortadores` (nombre, nit, teléfono). Sin cuentas. | La cuenta del tercero apunta opcionalmente a uno de ellos. |
| Menú | «Administración» (solo administrador): Costos, Rentabilidad, Datos de cotización. | La nueva vista va ahí: «Cuentas de recaudo». |

## 3. Diseño

### 3.1 Dónde vive

En **VentasAsesor** (Cartera): ese paquete es dueño de los pagos, de la lista de plataformas y de `mediosDePago()`. No se crea un paquete nuevo.
Ingresos bancarios, cuando se termine, referenciará este catálogo (`cuenta_recaudo_id`) en lugar de tener el suyo.

### 3.2 Tabla `bylopez_va_cuentas_recaudo`

| Campo | Notas |
|---|---|
| id | |
| tipo | `nequi`, `daviplata`, `llave`, `banco`, `otro` |
| plataforma | código de `plataformas_transferencia` (nequi, bancolombia…) para cruzar con el pago |
| banco | nombre visible (Bancolombia, Davivienda…) |
| tipo_cuenta | ahorros / corriente (solo banco) |
| numero | número completo, celular o llave **(dato privado: nunca al repositorio ni a logs)** |
| numero_normalizado | solo dígitos o llave en minúsculas, para coincidir |
| ultimos4 | derivado, para coincidir con comprobantes enmascarados |
| titular | nombre del titular |
| titular_normalizado | sin tildes ni mayúsculas, para coincidir |
| alias | nombre corto visible («Nequi principal», «Nequi taller ANA») |
| dueno_tipo | `bylopez`, `taller`, `cortador`, `tercero` |
| taller_id / cortador_id | opcionales, según el dueño |
| mostrar_a_clientes | bool; **solo puede ser true si dueno_tipo = bylopez y activa** (validado en servicio y con CHECK) |
| orden | orden de aparición para el cliente |
| activa | bool; se inactiva, nunca se borra si tiene pagos |
| creado/actualizado_por_admin_id, timestamps | |

Únicos: (`tipo`, `numero_normalizado`).

### 3.3 Columnas nuevas en `bylopez_va_pagos` (aditivas, nullable)

- `cuenta_recaudo_id` (FK restrict).
- `cuenta_asignacion`: `numero`, `ultimos4`, `titular`, `manual`, `sin_identificar`.
- `cuenta_asignada_en`, `cuenta_asignada_por_admin_id` (solo si fue manual).

Los pagos históricos quedan en NULL = «sin cuenta asignada». No se rellenan solos.

### 3.4 Asignación automática

1. **Al leer** (`LecturaComprobantePagoService::leer`): se guarda la lectura por sha256 del archivo (tabla `bylopez_va_lecturas_comprobante`; no se guarda la imagen otra vez).
2. **Al registrar** (`RegistrarPagoService` y `RegistrarAbonoClienteService`), después del commit:
   - con la sha256 del comprobante se busca la lectura guardada;
   - si no existe (no se leyó antes, o se leyó en otro equipo), se lee el archivo guardado **después de responder** (`dispatch()->afterResponse()`), sin demorar al usuario ni necesitar worker;
   - la tarea programada (`schedule:run`, ya existe en producción) reintenta los pagos con comprobante que quedaron sin procesar.
3. **Reglas de coincidencia**, en orden y contra cuentas **activas**:
   1. número o llave completos → `numero`;
   2. plataforma o banco + últimos 4, si apunta a **una sola** cuenta → `ultimos4`;
   3. plataforma o banco + titular, si apunta a **una sola** cuenta → `titular`;
   4. si no → `sin_identificar` (nunca adivinar).
4. Efectivo, contraentrega y crédito de cliente: no llevan cuenta.
5. La asignación **no cambia** el estado del pago, la cartera, las comisiones ni la detección de duplicados.
6. El administrador puede asignar o corregir la cuenta de un pago (queda registrado quién y cuándo) desde el tablero.

### 3.5 Lector 3.5

`ParserTextoComprobante` agrega a `BorradorOperacion`: `destinoNumero`, `destinoUltimos4`, `destinoLlave`, tomados **solo** de la sección o etiquetas de destino («Para», «Destino», «Cuenta destino», «Llave», «Celular destino», «Enviado a»), nunca del origen. Las versiones enmascaradas («\*\*\*\*1234», «\*\*\* 1234») dan solo los últimos 4.
Pruebas con textos **anonimizados** de Nequi, DaviPlata, Bancolombia, llave Bre-B, Nu, Puntored.
Medición previa: benchmark de **solo lectura y local** sobre comprobantes ya confirmados para saber qué porcentaje trae destino. Ningún comprobante sale del servidor ni va a servicios externos.

### 3.6 Lo que ve el cliente

`mediosDePago()` pasa a leer las cuentas con `mostrar_a_clientes = true` (en su `orden`), con el mismo formato de hoy.
- **Migración de datos:** se crean las cuentas de ByLopez desde los textos actuales de Configuración y se dejan marcadas. Lo que ve el cliente queda igual.
- `llaves` y `otros_medios` de Configuración son texto libre: se convierten en cuenta si el valor es reconocible; si no, se conserva el texto como «otros» hasta que el administrador lo pase al catálogo.
- Si no hay ninguna cuenta marcada, se usa la configuración vieja (no se rompe el mensaje).
- Las cotizaciones ya emitidas conservan su foto (no cambian).

### 3.7 Tablero «Cuentas de recaudo» (Administración)

- Tarjetas: cuentas activas · mostradas a clientes · recibido confirmado en el periodo · en revisión · pagos sin cuenta identificada.
- Tabla por cuenta: alias y tipo, dueño, número enmascarado, «Mostrar a clientes», recibido confirmado, en revisión, n.º de pagos y último pago.
- Filtros: periodo (este mes por defecto), dueño (ByLopez / terceros), activas o inactivas.
- Detalle de cuenta: lista de pagos (fecha, cliente, pedido, monto, estado, cómo se asignó).
- Bloque «Pagos sin cuenta identificada» con «Asignar» en un clic.
- **Rechazados y reversados no suman.** El dinero recibido por terceros se rotula «recibido», no «saldo».

### 3.8 Permisos

ACL nuevas: `ventas_asesor.cuentas_recaudo` (ver) y `.gestionar` (crear, editar, marcar, inactivar, asignar), solo administración, ocultas en el menú para quien no sea el administrador autorizado (mismo mecanismo de «Administración»). Validadas en backend.

## 4. Fuera de esta fase (documentado, no implementado)

- **Saldo real en poder del tercero:** entregas o retiros de lo recibido por un taller o cortador. Sin eso el tablero solo puede decir «recibido».
- **Cruce con Corte y Confección.** Regla: un pago que entra a la cuenta de un taller **no se registra dos veces**. Propuesta para después: un movimiento de compensación en la cartera del prestador que referencie el pago, sin crear dinero nuevo.
- Conciliación automática con correos bancarios (Ingresos bancarios).

## 5. Decisiones pendientes de Camilo

| # | Decisión | Recomendación |
|---|---|---|
| D-CR-1 | Pagos viejos: ¿asignarles cuenta en lote leyendo sus comprobantes? | Sí, pero como propuesta de solo lectura que el administrador aprueba. |
| D-CR-2 | ¿Las asesoras ven el tablero o solo el administrador? | Solo el administrador (al inicio). |
| D-CR-3 | Si el comprobante solo dice «Nequi» y hay una sola cuenta Nequi registrada, ¿asignarla? | **No.** Si el Nequi del tercero no está registrado aún, el pago caería en la cuenta equivocada. Mejor «sin identificar». |
| D-CR-4 | ¿Se avisa a la asesora si el pago llegó a una cuenta inactiva o desconocida? | Sí, aviso informativo en el pago (no bloquea). |
| D-CR-5 | Mostrar cuentas en la factura PDF (vista de Bagisto). | **Hecho** en el override de ByLopez: «Puedes pagar a» solo si el pedido tiene saldo en Cartera. |

## 6. Flujo de trabajo

| Fase | Contenido | Entregable | Puerta |
|---|---|---|---|
| **0** | Auditoría, diseño, mockups (este documento) | Doc. 38 + mockups | **Aprobación de Camilo** |
| 1 | Catálogo: migración, modelo, servicio, ACL, menú, vista y formulario; casilla solo para ByLopez | Catálogo usable en local | Pest verdes |
| 2 | Lo que ve el cliente: `mediosDePago()` desde el catálogo + migración de los textos de Configuración | Cotización, WhatsApp y cliente frecuente iguales que hoy | Comparación antes/después idéntica |
| 3 | Lector 3.5: destino en el parser; benchmark local de solo lectura | Porcentaje de comprobantes con destino detectado | Sin regresión en las pruebas del lector |
| 4 | Asignación automática: lecturas por huella, gancho tras el commit, afterResponse, tarea de reintento, asignación manual | Pagos asociados solos | Pest: reglas, ambigüedad, efectivo, sin destino |
| 5 | Tablero: tarjetas, tabla, detalle, «sin identificar» | Vista final | Revisión visual 390/1366 px |
| 6 | Pruebas completas en base exclusiva + línea base de la suite | Informe | Fallos previos ≠ regresiones |
| 7 | develop → pruebas.alpz con paso a paso para Camilo | URL y guía de prueba | **OK de Camilo** |
| 8 | Producción: respaldo, cherry-pick sobre el HEAD real de prod, migraciones con `--path`, crear las cuentas reales con Camilo | En producción | **OK explícito** |

## 7. Pruebas previstas

- ACL: asesora sin acceso (403), administrador sí; la casilla rechazada en backend para cuentas de terceros o inactivas.
- Catálogo: número duplicado rechazado; inactivar con pagos permitido, borrar no.
- Lo que ve el cliente: texto de cotización, WhatsApp y cliente frecuente idéntico antes y después de la migración; sin cuentas marcadas → configuración vieja.
- Lector: destino completo, enmascarado, sin destino, origen y destino con el mismo banco.
- Asignación: número exacto, últimos 4 únicos, últimos 4 ambiguos → sin identificar, titular, efectivo sin cuenta, abono a varios pedidos (una sola cuenta), cobro en mostrador de Logística.
- Acumulados: confirmado vs en revisión, rechazado y reversado no suman, filtro por periodo.
- Concurrencia: dos registros simultáneos con el mismo comprobante siguen bloqueados por el detector de duplicados (sin cambios).
- Datos de prueba inventados (ANA PEREZ, 3001234567, cuentas ficticias).

## 8. Implementación (2026-12-30)

Aprobado: D-CR-1 (históricos como propuesta), D-CR-2 (solo el administrador autorizado), D-CR-3 (la plataforma sola nunca asigna).

| Pieza | Dónde |
|---|---|
| Tablas | migraciones 2026_12_29_000001..3 (catálogo con CHECK «mostrar solo ByLopez y activa», columnas cuenta_* en pagos, lecturas por huella) |
| Lector 3.5 | CorteConfeccion: DestinoComprobante (número, últimos 4 o llave de destino; nunca el origen) |
| Asignación | Services/CuentasRecaudo/AsignadorCuentaRecaudo — ganchos Pago::created y PagoEvento(evidencia)::created tras el commit; lee al terminar la respuesta; comando cada 10 min |
| Reglas | 1) número/llave exacta; si la llave no está y el comprobante trae «*1234», se prueba esa; 2) últimos 4 únicos (filtrando plataforma); 3) titular (2+ palabras); 4) si no, sin identificar con motivo. Lo manual nunca se pisa |
| Catálogo | CuentasRecaudoService (número único en todo el catálogo, «mostrar» forzado a falso en terceros/inactivas, nunca se borra) |
| Tablero | TableroCuentasRecaudoService + vistas admin/cuentas-recaudo (index, show, cajones Vue, estilos cr-) — responsive 390/1366 revisado |
| Cliente | AjustesCotizacion::mediosDePago() usa las cuentas marcadas; sin ninguna, Configuración como antes. Factura PDF con «Puedes pagar a» si hay saldo |
| Permisos | ventas_asesor.cuentas_recaudo y .gestionar + administrador autorizado; menú Administración › Cuentas de recaudo |

Comandos:
- `ventas-asesor:cuentas-recaudo:importar-configuracion` crea las cuentas de ByLopez desde Configuración (no duplica).
- `ventas-asesor:cuentas-recaudo:asignar` (programado) termina los pendientes. `--historicos [--desde=AAAA-MM-DD] [--limite=N]` muestra la propuesta para pagos viejos; `--aplicar` la guarda (solo con OK de Camilo). Lectura LOCAL.

Pendiente / fuera de esta entrega: D-CR-4 (aviso a la asesora en el pago), pantalla para revisar la propuesta de históricos (hoy por comando), vínculo con la cartera de Corte y Confección.
