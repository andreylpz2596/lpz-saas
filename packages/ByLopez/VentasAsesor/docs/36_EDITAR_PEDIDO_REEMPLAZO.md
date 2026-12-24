# 36 — Editar pedido (pedido corregido que reemplaza al anterior)

Estado: **FASE 1 CONSTRUIDA Y PROBADA EN LOCAL (2026-12-24); falta revisión visual real, pruebas en el servidor de pruebas y la decisión de producción**. Rama `feat/editar-pedido`. Nada en producción.
Clasificación: [VERIFICADO] leído en el código · [PROPUESTA] decisión de diseño · [POR VERIFICAR] hay que comprobarlo antes de programar.

## 0. Qué se pidió y qué se decidió

**Necesidad (Camilo):** hoy corregir un pedido (cambió la talla/color, sobra o falta una prenda) obliga a reembolsar y crear uno nuevo. Se quiere
**editar** con pocos clics, desde Ventas Asesor, por el cliente frecuente (antes de despachar) y por administrador/asesor (incluso con despacho, caso extremo).

**Decisiones de Camilo (2026-12-23):**

| # | Tema | Decisión |
|---|---|---|
| 1 | Mecanismo | **Pedido corregido que reemplaza al anterior.** El usuario solo ve «Editar»; por dentro nace un pedido nuevo con el mismo flujo de Nueva venta y el sistema retira el anterior y le pasa pagos, asesor y entrega. Queda enlazado («reemplaza al #X»). El número cambia. |
| 2 | Alcance | **Por fases.** Fase 1: antes del despacho (cliente frecuente, asesor, administrador). Fase 2: con despacho creado, solo administrador/asesor autorizado. |
| 3 | Pagos | **Los pagos pasan al pedido corregido**, con rastro. Si el total sube queda saldo por cobrar; si baja, saldo a favor identificado, sin devolver dinero. |

## 1. Lo que existe hoy [VERIFICADO]

- No hay edición de pedidos confirmados ni en Ventas Asesor ni en el núcleo (Doc. 33 §9 recomendó bloquearla en la V1). El núcleo solo tiene «Reordenar» (`sales.orders.reorder`: crea otro carrito con las mismas líneas) y cancelar.
- Un pedido es: pedido nativo de Bagisto + factura automática + **reserva de stock** (`product_ordered_inventories`) + atribución al asesor + borrador (`bylopez_va_borradores_venta.order_id`) + snapshots de costo/rentabilidad y líneas de comisión **por línea de pedido** (`order_item_id`) + (si hay despacho) Shipment, guía, entregas.
- Bagisto **no tiene forma de agregar líneas a un pedido ya creado**. Reescribir a mano líneas, factura, reserva, costos y comisiones en el mismo pedido rompería invariantes que hoy cuida el flujo de confirmación (cerco de inventario, precio por grupo, rentabilidad). Por eso el reemplazo reutiliza la creación normal.
- **Cancelar el pendiente** (`CancelarPendienteService`, Doc. 26): cancela lo pendiente de despachar, libera solo la reserva (no toca stock físico), no crea Refund y deja el valor como `cancelado` en Cartera, con saldo a favor identificado si ya había pagos. Funciona con pedidos autofacturados. **Bloquea** la cancelación total con pagos (`cancelacion_con_pagos`) porque el dinero requería una decisión humana.
- **Pagos** (`bylopez_va_pagos` + `bylopez_va_aplicaciones_pago`): el pago es del cliente y se aplica a pedidos; las aplicaciones se anulan lógicamente (`anulada_en`), nunca se borran. Un pago **confirmado** tiene Transaction nativa y factura satisfecha.
- **D10 — Aplicar crédito** (`AplicarCreditoService`): pasa el saldo a favor de un pedido origen a la deuda de otro pedido destino **del mismo cliente**, atómico, idempotente y auditado; solo cuenta dinero **verificado y recibido**.
- **Cambiar envío tras despachar** y **Posventa** ya modifican cosas después del despacho; la edición con despacho (Fase 2) debe convivir con ellos.

## 2. Flujo propuesto — Fase 1 (sin despacho) [PROPUESTA]

1. **Botón «Editar pedido»** en el detalle y en el listado (Mis ventas) y, para el cliente frecuente, en Mis pedidos. Solo aparece si el pedido cumple las condiciones del §3. El backend vuelve a validar todo.
2. **Se abre una pantalla propia de edición** (más simple que Nueva venta completa): muestra las líneas actuales con botones − / + , «Cambiar talla/color» por línea y «Agregar prenda» (mismo buscador de Nueva venta). Cliente, grupo comercial, entrega, método de envío, forma de pago, canal y asesor **se copian del original y no se editan aquí**. Franja visible: «Editando el pedido #X — al guardar se crea el corregido y el #X queda reemplazado».
3. **Antes de guardar se muestra una comparación**: prendas quitadas / agregadas / cambiadas, total antes → después, diferencia, y qué pasa con los pagos («Ya pagó $X: pasa al pedido corregido; quedará saldo por cobrar $Y» o «saldo a favor $Z»).
4. **Al guardar**, una sola operación idempotente (clave por pedido original) hace, en orden:
   a. bloquea el pedido original (`FOR UPDATE`) y revalida que sigue editable (sin despacho, no cancelado, no reemplazado ya);
   b. crea el pedido nuevo con `ConfirmarVentaService` (precios, cerco de stock, atribución, rentabilidad y comisiones nacen como siempre);
   c. retira el original con la cancelación del pendiente (libera su reserva, sin tocar stock físico, sin Refund), con motivo automático «Reemplazado por #N»;
   d. traslada los pagos (§5);
   e. registra el enlace y la auditoría (`bylopez_va_pedido_ediciones`: original, nuevo, actor, motivo opcional, comparación en JSON, estado).
5. Resultado: el pedido original queda «Cancelado — reemplazado por #N» (enlace) y el nuevo «Reemplaza al #X» (enlace), ambos visibles en el detalle.

## 3. Quién puede editar y cuándo [PROPUESTA]

| Actor | Fase 1 (sin despacho) | Fase 2 (con despacho) |
|---|---|---|
| Cliente frecuente | Solo sus pedidos, sin despacho, **sin pagos verificados** (con pago verificado: «Escríbenos»). Nuevo permiso propio. | No |
| Asesor | Pedidos propios **y de otro asesor** (D-EP-3), sin despacho. **Motivo obligatorio** (≥ 5 caracteres). Permiso propio. | No (por ahora) |
| Administrador autorizado | Cualquiera, sin despacho. | Sí, con reglas de §7 |

Condiciones comunes: pedido no cancelado/cerrado/fraude, no reemplazado antes (se puede editar el **vigente** de la cadena), sin Shipment, cliente igual. El permiso se valida en servidor; ocultar el botón no autoriza nada.

## 4. Inventario [VERIFICADO en código; POR PROBAR con un spike]

Hallazgos (2026-12-23):
- La reserva (`product_ordered_inventories`) es **un total por producto y canal**, no por pedido. «No contar la reserva del pedido original» equivale a **sumar de vuelta** lo que ese pedido tiene pendiente, por producto.
- Hay **dos puertas de stock**: (1) el carrito de Bagisto al agregar una línea (usa el índice de inventario del núcleo, que no se puede cambiar) y (2) el cerco propio (`CercoInventario`, lee las tablas con bloqueo) al confirmar.
- Caso peligroso: queda **1 unidad** de una variante, el pedido original la tiene reservada y el cliente cambia **otra** línea. La línea que no cambia no tendría stock libre y el pedido corregido se rechazaría por culpa del propio pedido que reemplaza.

Enfoque propuesto: **«retirar primero, con restauración exacta si algo falla»**. Dentro de una sola operación, con el pedido original bloqueado: (1) retirar el original liberando su reserva y guardando línea por línea qué se liberó; (2) crear el pedido corregido con el flujo normal; (3) si el paso 2 falla, **restaurar** el original exactamente (cantidades canceladas y reserva) y dejar el error visible. Si el proceso se cae entre 1 y 3, la operación queda `pendiente` y un reintento (o el botón «Reintentar edición») la completa o la restaura; nunca queda sin enlace. Es más seguro que tocar el cerco o el carrito del núcleo.
Condición: la cancelación del pendiente debe poder **revertirse** (marcar la cancelación como anulada y que Cartera/comisiones la ignoren). Hoy es inmutable; se agrega la anulación auditada, sin borrar nada.
**Primer paso de la construcción = spike de pruebas** con stock justo (1 unidad): confirma dónde falla hoy y que el enfoque lo resuelve antes de construir la pantalla.

## 5. Pagos y Cartera [PROPUESTA + POR VERIFICAR]

- **Pagos sin verificar** (comprobante subido, sin Transaction): se **anula la aplicación** al pedido original y se crea una nueva al pedido corregido (mismo pago), con evento en el historial del pago («trasladado por edición del #X al #N»).
- **Pagos verificados/recibidos**: el retiro del original deja ese dinero como **saldo a favor identificado**; se aplica al pedido corregido con el mismo mecanismo de D10 (`AplicarCreditoService`), hasta el total del nuevo, de forma automática dentro de la operación y con motivo «Edición #X → #N». Esto exige permitir la cancelación total con pagos **solo** cuando viene de una edición, y que la aplicación automática pueda ejecutarla el sistema a nombre del actor que edita (hoy exige el permiso D10 del actor). **A decidir al programar:** una puerta interna con permiso propio de edición, sin dar a asesor/cliente el permiso general de aplicar crédito.
- Total sube → el pedido corregido queda con saldo por cobrar. Total baja → saldo a favor identificado, **sin reembolso de dinero** (decisión humana, como siempre).
- Cupo de cartera y morosos: el pedido retirado deja de contar; el nuevo cuenta con su fecha de creación. [POR VERIFICAR] que el aviso de morosidad no se reinicie con solo editar (se propone conservar la fecha de vencimiento del original; a confirmar con Camilo).

## 6. Comisiones, atribución y trazabilidad [POR VERIFICAR]

- La cancelación del original ya avisa a comisiones (movimiento `cancelacion` en el libro del umbral y reevaluación en cascada); el nuevo pedido evalúa normalmente. Casos a probar: original de un mes ya liquidado, nuevo en el mes siguiente; mismo asesor propietario en ambos.
- La atribución del nuevo hereda al asesor/propietario del original (la define el borrador precargado). El cliente frecuente que edita no cambia al asesor.
- Reportes: el pedido retirado no debe contarse como venta ni como «cancelado por el cliente» en indicadores; se marca con el enlace de reemplazo (campo en la tabla de ediciones) para excluirlo.
- Nada histórico se destruye: el original conserva líneas, factura, pagos (anulados lógicamente) y mensajes.

## 7. Fase 2 — con despacho creado (solo administrador) [PROPUESTA, SIN DETALLAR]

Es otro problema: el Shipment ya descontó stock y puede haber guía, entrega o recaudo por guía. Casos: **quitar una prenda de la bolsa** (vuelve a stock con la misma lógica de recepción de devolución, sin Refund), **agregar una prenda** (se despacha una unidad más y se descuenta), **cambiar de talla** (las dos cosas). Se diseñará aparte, después de que la Fase 1 esté probada, reutilizando recepción de devolución, defectuosas y cambio de envío. **No se programa en esta fase.**

## 8. Piezas técnicas (Fase 1)

| Pieza | Descripción |
|---|---|
| Migración | `bylopez_va_pedido_ediciones` (original, nuevo, estado `completada|pendiente_retiro|fallida`, actor, motivo, comparación JSON, huella/clave idempotente, timestamps; FK RESTRICT; UNIQUE por original vigente). Solo aditiva. |
| `CrearBorradorDesdePedidoService` | Dentro de la operación, arma el borrador y el carrito con las líneas editadas y copia cliente, grupo, entrega, método de envío, pago, canal y propietario del original, usando los servicios existentes de Nueva venta. |
| `CompararEdicionService` | Diferencia de líneas y de totales para la pantalla de confirmación. |
| `ReemplazarPedidoService` | Operación del §2 paso 4, idempotente, con bloqueo del original y reintento del retiro. |
| Cerco | Parámetro «pedido que se reemplaza» (§4). |
| Retiro / restauración | Cancelación del pendiente con motivo automático y permiso interno de edición, **más su reversión auditada** (§4). |
| Pagos | Traslado de §5. |
| ACL | `ventas_asesor.pedidos.editar` (asesor), `...editar_cualquiera` (administrador), permiso de autoservicio; backend valida. |
| Pantallas | Botón, banner «Editando», comparación, enlaces «reemplaza / reemplazado por». Mismo estilo de Nueva venta (CSS propio en la pila `styles`; Vue reemplaza el DOM al cargar: eventos delegados). |

## 9. Pruebas mínimas antes de pruebas/producción

1. Cambiar L→XL con stock justo (1 unidad): el nuevo se crea y el original libera su reserva.
2. Subir cantidad / quitar prenda / agregar prenda: totales, diferencia y saldo.
3. Con pago sin verificar, con pago verificado (total igual, sube, baja) y con crédito del cliente ya usado.
4. Doble clic y dos pestañas: un solo pedido corregido; el segundo intento devuelve el mismo resultado.
5. Pedido con despacho: botón oculto y servidor rechaza.
6. Cliente frecuente: solo sus pedidos; con pago verificado → bloqueado; no puede cambiar asesor ni precios.
7. Comisiones: original y nuevo, mismo y distinto mes; stock físico idéntico antes y después; ningún Refund creado.
8. Falla del nuevo (stock insuficiente): el original queda intacto.

## 10. Decisiones que quedan para Camilo

| Id | Pregunta | Recomendación |
|---|---|---|
| D-EP-1 | Fecha de vencimiento/morosidad del pedido corregido: ¿se conserva la del original o empieza de nuevo? | Conservar la del original (editar no da más plazo) |
| D-EP-2 | Cliente frecuente con pago **verificado**: ¿bloquear o permitir? | Bloquear en la Fase 1 («Escríbenos») |
| D-EP-3 | ¿El asesor puede editar pedidos de otro asesor? | **DECIDIDO (Camilo, 2026-12-23): sí puede, pero debe escribir la observación de por qué edita.** El pedido corregido conserva al asesor propietario del original (la venta y su comisión no pasan a quien edita); el editor queda como actor en la auditoría |
| D-EP-4 | ¿Motivo obligatorio al editar? | Opcional para el cliente; **obligatorio (≥ 5 caracteres) para asesor y administrador** (consistente con D-EP-3) |

## 12. Plan de construcción AJUSTADO tras el spike (2026-12-23) [VERIFICADO con pruebas]

**Resultado del spike** (`EditarPedidoSpikeStockTest`, stock = 1 de la prenda que no cambia):
1. Sin retirar el original, el corregido se rechaza **al agregar la prenda al carrito** (puerta 1: carrito de Bagisto, índice de inventario).
2. Retirar el original con la cancelación del pendiente actual **no basta**: libera la reserva, pero el índice de inventario de Bagisto queda viejo (el servicio no avisa al índice; Bagisto sí lo hace al crear/cancelar con `UpdateCreateInventoryIndex`). El corregido sigue rechazado.
3. Retirando y **reindexando**, el corregido se crea y las reservas quedan exactas (A=1, B=1, C=0). El enfoque funciona. (Hallazgo aparte, sin tocar: «Cancelar pendiente» deja el índice desactualizado hasta el próximo pedido; hoy puede mostrar menos stock del real.)

**Cambio de diseño que impone el spike:** como la pantalla de edición **reutiliza Nueva venta** (el mismo flujo que ya conocen asesor y cliente, en vez de una pantalla nueva), el borrador con las prendas se arma *antes* de guardar, y la puerta 1 lo rechazaría con stock justo. Por eso la retención del stock pasa de «al guardar» a **«al empezar a editar»**:

| Momento | Qué pasa |
|---|---|
| Pulsa «Editar pedido» | Una operación bloqueada: se crea el registro de edición (`en_edicion`, con vencimiento), se **libera la reserva** del original (el pedido NO se cancela ni cambia; sigue intacto y con su deuda), se anotan las unidades **retenidas** (por producto) y se avisa al índice. Se arma el borrador con las prendas actuales, el cliente, entrega y pago del original. |
| Mientras edita | Las unidades retenidas **no se pueden vender a otros**: el cerco de inventario las descuenta de lo vendible (salvo para esta edición). El despacho del original queda **bloqueado** («pedido en edición»). |
| Guarda | Se confirma el borrador con el flujo normal (el cerco no cuenta las retenidas de esta edición). Si falla (stock, precio), el original sigue intacto y en edición, con el error visible. Si sale bien: el original se retira (cantidades canceladas, **sin liberar otra vez la reserva**), se trasladan los pagos y la edición pasa a `completada`. Es idempotente: si se cae a la mitad, repetir «Guardar» termina el trabajo. |
| Cancela o vence | Se **restaura** la reserva exacta (siempre cabe: nadie pudo tomarla), se descarta el borrador y la edición pasa a `cancelada` / `vencida`. Vence a las **2 horas** sin guardar (comando programado + revisión al abrir). |

**Pantalla (reutiliza Nueva venta, también la del cliente frecuente):** entrada con `?editar=<borrador>`; franja ámbar «Estás editando el pedido #X»; botón principal «GUARDAR CAMBIOS»; casilla de motivo (obligatoria para asesor/admin); tarjeta «Qué cambió» (quitadas / agregadas / cantidad / precio, total antes → después, y qué pasa con lo ya pagado); botón «Cancelar edición». Resultado: «Pedido corregido #N — reemplaza al #X». En el detalle del pedido: «Reemplaza al #X» / «Reemplazado por #N» y en edición una franja «En edición por …».

**Orden de construcción y pruebas:**
1. Migración + modelos; política «quién puede editar»; retención/restauración de stock con reindexado.
2. Borrador desde el pedido (líneas, grupo, entrega, domiciliario, pago, canal); cerco y despacho conscientes de la edición.
3. Reemplazo idempotente (confirmar → retirar → pagos) + atribución heredada (el propietario no cambia).
4. Pagos: sin verificar → se trasladan; verificado → crédito por una puerta interna de edición (tope = lo verificado).
5. Endpoints, permisos y botones; pantalla; vencimiento programado.
6. Pruebas (todas las del §9 más: vencimiento, cancelar, doble clic, cerco con retención ajena, despacho bloqueado, permisos por rol) y revisión visual real con capturas.

## 13. Qué quedó construido (Fase 1) y cómo se prueba

**Piezas** (todas en `packages/ByLopez/VentasAsesor`; `packages/Webkul` sin cambios): migración `2026_12_23_000001` (tablas `bylopez_va_pedido_ediciones` y `bylopez_va_pedido_edicion_lineas`); servicios en `Services/Edicion/` (política, retención de stock, comparación, borrador desde el pedido, editar/cancelar/vencer, reemplazo idempotente, traslado de pagos); `EditarPedidoController` + rutas (asesor/admin y autoservicio) con ACL en las claves existentes; comando programado `ventas-asesor:ediciones:vencer` (cada 10 min); guarda en `DespachoService`; el cerco de inventario descuenta lo retenido por ediciones ajenas.

**Pantalla:** se reutiliza Nueva venta (asesor y autoservicio) con `?editar=<borrador>`. Banner ámbar, tarjeta «Qué cambió», motivo, «GUARDAR CAMBIOS», «Cancelar edición» y modal de resultado. Botón «Editar pedido» (listado y detalle del admin, «Mis pedidos» del cliente) con aviso «En edición» si otra persona lo tiene, y enlaces «Reemplaza al #X / Reemplazado por #N».

**Pruebas (Pest, base exclusiva, pedidos reales):**

| Id | Qué prueba |
|---|---|
| Spike | Con stock justo: sin retirar falla; retirar sin reindexar falla; retirar + reindexar funciona |
| ED-01 | Stock justo de punta a punta: reservas, stock físico, atribución y original retirado exactos |
| ED-02 | Cancelar / vencer / eliminar borrador restauran la reserva exacta; doble clic |
| ED-03 | Cerco con retención ajena (`stock_insuficiente`), despacho bloqueado, la propia edición sí puede volver a pedir la unidad |
| ED-04 | Permisos (propio, ajeno con «ver todos», sin permiso), motivo obligatorio, otra persona editando, el admin la toma, sin cambios, ya reemplazado, con despacho |
| ED-05 | Pagos verificado + sin revisar pasan con su Transaction; saldo por cobrar correcto |
| ED-06 | Caída a mitad de camino: el segundo intento termina, no crea otro pedido |
| ED-07 | HTTP del asesor: iniciar, pantalla, estado, guardar con/sin motivo, cancelar ajeno 403 |
| ED-08 | Cliente frecuente de punta a punta; otro cliente 404; enlaces entre pedidos |
| ED-09 | Cliente con pago verificado: 403 «Escríbenos»; cancelar deja todo igual |
| ED-10 | Botones y enlaces del admin según permiso / edición ajena / reemplazado |
| ED-11 | Edición abandonada (pasadas las 2 h): se cierra sola al vender o despachar, sin esperar al comando programado; la unidad vuelve al pedido original |

Hallazgos que corrigió la propia prueba: (1) `vence_en` como `TIMESTAMP NOT NULL` recibía `ON UPDATE CURRENT_TIMESTAMP` en MariaDB y el plazo se movía en cada UPDATE (hacía vencer una edición recién creada) → ahora `nullable()`; (2) el controlador del cliente leía la confirmación como objeto siendo arreglo.

## 14. Plan de mejoras visuales / UX (revisión con capturas reales)

Principios: **un solo flujo** (el de Nueva venta que ya conocen), textos simples, avisos notorios, nada de pasos nuevos.

| # | Punto a verificar con capturas (390 / 768 / 1366 px) | Criterio |
|---|---|---|
| U1 | Botón «Editar pedido» en el listado (fila y tarjeta móvil) y en el detalle | Visible sin competir con «Reembolso» (azul contorno vs rojo); no se corta en móvil |
| U2 | Banner «Estás editando el pedido #X» | Se entiende que NO es una venta nueva; hora límite legible; «Cancelar edición» a la vista |
| U3 | Tarjeta «Qué cambió» | Etiquetas de color (se quita / se agrega / cambia cantidad / precio); totales antes y después; aviso «por cobrar» o «saldo a favor» |
| U4 | Motivo | Obligatorio marcado con *; ayuda «mínimo 5 letras»; botón deshabilitado hasta cumplirlo |
| U5 | Botón principal | Dice «GUARDAR CAMBIOS»; deshabilitado sin cambios |
| U6 | Resultado | «PEDIDO CORREGIDO», a quién reemplaza, qué pasó con los pagos |
| U7 | Detalle del pedido | Franja «Reemplaza al #X / Reemplazado por #N» con enlace; aviso «En edición» |
| U8 | «Mis pedidos» del cliente | Botón «Editar pedido» solo si puede; nota «Escríbenos» si hay pago verificado |

## 15. Limitaciones y riesgos conocidos (para decidir)

1. **Precios de hoy:** el corregido usa los precios vigentes, no los del original; la tarjeta «Qué cambió» muestra los cambios de precio. El precio por grupo «solo esta venta» (GRP-01) no se copia.
2. **Despacho nativo de Bagisto:** crear un envío desde la pantalla nativa de Bagisto no puede bloquearse mientras hay una edición (sí el despacho de ByLopez).
3. **Cupo de cartera (Doc. 35, hoy apagado en producción):** al confirmar el corregido contaría la exposición del original; pendiente restar la del original antes de encenderlo.
4. **«Cancelar pendiente»** deja el índice de inventario desactualizado (hallazgo previo, sin tocar).
5. **Entrega del cliente frecuente:** si la entrega del original no se pudo copiar (p. ej. domicilio local), la edición queda no confirmable y el cliente debe cancelar y escribir (no se cambia a recogida en silencio).
6. **Fase 2** (con despacho creado, solo administrador): sin diseñar ni construir.
7. D-EP-1 (conservar el vencimiento original): no implementado; el corregido nace con su propia fecha.

`packages/Webkul` sin cambios.