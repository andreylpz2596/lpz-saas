# 36 — Editar pedido (pedido corregido que reemplaza al anterior)

Estado: **DISEÑO APROBADO EN LO GENERAL (2026-12-23), SIN CÓDIGO**. Rama `feat/editar-pedido` (desde `develop`). Nada en pruebas ni en producción.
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
2. **Se abre Nueva venta precargada** con el pedido: mismo cliente, grupo comercial, entrega, canal y asesor, y sus líneas actuales. Franja visible: «Editando el pedido #X — al guardar se crea el corregido y el #X queda reemplazado». El usuario cambia talla/color/cantidad con las mismas pantallas de siempre (matriz de tallas, buscador).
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

## 4. Inventario [POR VERIFICAR]

El cerco de inventario de la confirmación cuenta la reserva del pedido original. Si el cliente cambia L→XL de una referencia con poco stock, o sube la cantidad de la misma variante, el pedido nuevo podría rechazarse **por culpa de la reserva del pedido que está reemplazando**.
Propuesta: el cerco acepta un parámetro «pedido que se reemplaza» y no cuenta su reserva al validar el nuevo; el retiro del original (paso 4c) ocurre en la misma operación. Se prueba con stock justo (mismo producto/variante, +1 unidad, cambio de talla con 1 sola unidad en la nueva).
Si la creación del nuevo falla, **el original no se toca** (el retiro ocurre después y solo si el nuevo existe). Si el retiro falla después de crear el nuevo, la operación queda `pendiente_retiro` y reintentable, nunca con dos pedidos vigentes sin enlace.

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
| `CrearBorradorDesdePedidoService` | Arma el borrador y el carrito con las líneas, cliente, grupo, entrega, canal y asesor del original. |
| `CompararEdicionService` | Diferencia de líneas y de totales para la pantalla de confirmación. |
| `ReemplazarPedidoService` | Operación del §2 paso 4, idempotente, con bloqueo del original y reintento del retiro. |
| Cerco | Parámetro «pedido que se reemplaza» (§4). |
| Retiro | Cancelación del pendiente con motivo automático y permiso interno de edición. |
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

## 11. Lo que NO se hizo

Código, migraciones, pruebas, pantallas. Este documento solo fija diseño y los puntos a verificar. `packages/Webkul` sin cambios.
