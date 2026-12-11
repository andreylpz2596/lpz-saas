# Posventa: devoluciones y cambios después de la entrega — validación y propuesta

> **Estado:** solo análisis y propuesta (2026-12-07). **Nada implementado.** Sin migraciones, sin cambios de código, sin cambios en datos.
> **Proyecto:** ByLopez (camisetas al por mayor), Laravel 12 + Bagisto 2.4.9. Regla fija: no se modifica `packages/Webkul/`; todo vive en `packages/ByLopez/*`.
> **Objetivo del documento:** que Camilo (y ChatGPT como segunda opinión) tomen las decisiones de §11 antes de construir.

---

## 1. Problema reportado

**Caso real 1 — pedido BYL-00000377-CO (devolución).** Se usó «Entregar en bodega». Después el cliente dijo que no necesitaba **Rojo Niño 10-12 (10 und × $ 6.000 = $ 60.000)** y las regresó. En Logística › Entregas **no aparece la opción de devolución** y el sistema dejó las 60 unidades como entregadas: el cliente sigue debiendo $ 440.000 en vez de $ 380.000 y las 10 camisetas no reingresaron al inventario.

**Caso general 2 — cambio de prenda.** Un cliente llega 15 días o un mes después con, por ejemplo, una **M Lila Mujer** y quiere cambiarla. Hoy:
- Hay que buscar a mano en qué pedido se la llevó.
- No hay forma de registrar «sale esta prenda, entra esta otra».
- Si la nueva es de otra línea (por ejemplo, Hombre, más cara), no hay cómo cobrar el excedente.

**Lo que pide Camilo:**
1. Un apartado único para devoluciones **y** cambios.
2. Que **valide** que esa prenda efectivamente salió en un pedido de ese cliente (sin buscar el pedido a mano).
3. Que elegir la prenda de reemplazo sea **muy fácil**.
4. Que **reconfigure el inventario** solo (entra la devuelta, sale la nueva).
5. Que **cobre el excedente** si la nueva vale más.
6. Que funcione bien en el caso **entrega en bodega**, que es el más común.

---

## 2. Cómo funciona hoy (verificado en el código y en producción)

### 2.1 Entregar en bodega
- `DespachoService::entregarEnBodega()` crea en **un solo paso** el despacho nativo (descuenta inventario) **y** la entrega confirmada (`fuente = recogida_bodega`).
- El drawer de Despachos ya permite **ajustar unidades** (entregar menos) y **cancelar lo pendiente** antes de confirmar. Sirve si el cliente rechaza algo **en el mostrador**. No sirve si regresa después.

### 2.2 Devolución actual (Retorno)
- Se diseñó como **«la transportadora no logró entregar»**, no como «el cliente devolvió después de recibir».
- El servicio solo acepta cantidades **≤ pendientes**, donde pendientes = despachadas − entregadas − devueltas (`RegistrarEventoEnvio`, invariante 3).
- La bandeja de Entregas solo muestra «Registrar entrega» y «Devolución» si el envío tiene **pendientes > 0** (`entregas/acciones.blade.php`).
- La fuente `recogida_bodega` **no es válida** para retornos (`FuenteEventoLogistico::validaParaRetorno`).
- Conclusión: **con la entrega en bodega, la devolución es imposible por diseño**, porque todo queda entregado al instante.

### 2.3 Recepción de devolución (C5), que se puede reutilizar
- `RecibirDevolucionService` hace en una sola transacción:
  - Las unidades **aptas** reingresan al inventario de la bodega del despacho.
  - Las **defectuosas** van a `bylopez_lg_unidades_defectuosas`, que es inventario no vendible.
  - Lo recibido deja de ser exigible: Cartera calcula `saldo = max(0, total − devuelto − aplicado)`.
  - Guarda una foto del valor **histórico** de la línea (`ValorDevolucionesEnvio::unitarioDeLinea`: precio efectivo del pedido − descuento + impuesto).
  - Si ya estaba pagado, nace `saldoAFavor`.
- No toca pagos, comisiones, reembolsos ni el estado del pedido.

### 2.4 Crédito del cliente (D10)
- El saldo a favor de una devolución recibida se convierte en **crédito aplicable** a otro pedido.
- La tabla `bylopez_va_creditos_cliente_movimientos` existe en producción.
- Hoy solo opera el **rol administrador** configurado (`ventasasesor.credito.rol_administrador_id = 1`).

### 2.5 Comisiones y tipo de operación
- `ElegibilidadComisionService` trabaja con unidades **netas** de devoluciones (D5 recalcula antes de liquidar; D6 ajusta el exceso después de pagar).
- Solo el **reembolso nativo de Bagisto** bloquea con `devolucion_sin_politica`.
- `TipoOperacionPedido` tiene `venta_normal`, `muestra`, `reposicion` y `garantia`. **Solo `venta_normal` comisiona.**

### 2.6 Arreglo posible hoy para el pedido 377 (sin código nuevo, no probado en navegador)
1. Anular la entrega 288 (administración, con motivo). No está validada y no tiene comisión.
2. Registrar la devolución de las 10 und de Rojo Niño 10-12.
3. Registrar la entrega de las otras 50.
4. Recibir la devolución en bodega: reingresan 10 und y el saldo baja $ 60.000.

Funciona, pero son **4 pasos poco intuitivos**, y solo sirve si la entrega **no está validada**.

---

## 3. Cifras de producción (consultas de solo lectura, 2026-12-07)

| Dato | Valor | Qué implica |
|---|---|---|
| Entregas confirmadas por fuente | recogida_bodega **206**, bodega_manual 24, reporte_proveedor 22, supervisor_manual 4 | **80 %** de las entregas son en bodega. El caso principal es el mostrador. |
| Pedidos por método (sin cerrados) | pickup 204, envío nacional 68, domicilio local 31, gratis 2 | Igual que la fila anterior. |
| Retornos registrados | 1 (de proveedor) | La devolución casi no se usa: no encaja con la operación real. |
| Recepciones de devolución | 0 | C5 está en producción pero sin uso. |
| Entregas validadas | 44 | Si se exige «sin validar», muchas entregas quedan fuera. |
| Pares cliente + variante | 1.649, de los cuales **285 (17 %) aparecen en más de un pedido** | La búsqueda por prenda **debe resolver ambigüedad** (varios pedidos con la misma talla y color). |
| Clientes con más de un pedido | 36 de 130 | Igual que la fila anterior. |

---

## 4. Lo que falta (brechas)

| # | Brecha | Hoy |
|---|---|---|
| B1 | Devolver unidades **ya entregadas** | Imposible sin anular la entrega |
| B2 | Encontrar el pedido **desde la prenda** y el cliente | Búsqueda manual |
| B3 | Registrar un **cambio** (entra una prenda, sale otra) | No existe |
| B4 | Cobrar el **excedente** o reconocer la diferencia a favor | No existe; D10 solo cubre crédito |
| B5 | Inventario automático de entrada y salida en un solo acto | Solo entrada, vía recepción C5 |
| B6 | Devolución sobre una entrega **validada** sin deshacer la validación | Bloqueado (`ENVIO_VALIDADO`) |
| B7 | Trazabilidad: «¿qué tiene realmente el cliente?» para rentabilidad y Finanzas | Los `order_items` no reflejan cambios |

---

## 5. Propuesta funcional: «Devoluciones y cambios» (asistente de 4 pasos)

**Dónde:** Logística › **Posventa** (pestaña nueva junto a Entregas). También un botón **«Devolución o cambio»** en el detalle del pedido entregado y en la ficha del cliente, que abre el mismo asistente ya filtrado.

```
┌──────────────────────── Devoluciones y cambios ────────────────────────┐
│ 1 Cliente y prenda   2 ¿Qué hace?   3 Prenda nueva   4 Confirmar       │
├─────────────────────────────────────────────────────────────────────────┤
│ Cliente: [ Iván Andrés · 300 123 4567        ▼]   Prenda: [115D-DZ-M ] │
│                                                                         │
│ Prendas que se llevó (últimos 30 días, entregadas)                      │
│ ┌───────────────────────────────┬──────┬────────────┬────────┬───────┐ │
│ │ Prenda                        │ Und. │ Pedido     │ Fecha  │ Pagó  │ │
│ ├───────────────────────────────┼──────┼────────────┼────────┼───────┤ │
│ │ ● Lila Mujer M                │  10  │ 00000377   │ 05-dic │ $7.000│ │
│ │   Lila Mujer M                │   5  │ 00000340   │ 20-nov │ $7.000│ │
│ │ ○ Rojo Niño 10-12             │  10  │ 00000377   │ 05-dic │ $6.000│ │
│ └───────────────────────────────┴──────┴────────────┴────────┴───────┘ │
│ ✔ Validado: salió en el pedido 00000377 (sugerido: el más reciente)    │
│                                                                         │
│ 2) ( ) Devolver     (•) Cambiar     Cantidad [ 2 ]   Estado: (•) Apta   │
│                                                     ( ) Defectuosa      │
│ 3) Cambiar por: [ Hombre ▼ ] [ Lila ▼ ] [ M ▼ ]   Stock: 288 ✔          │
│                                                                         │
│ 4) Resumen                                                              │
│    Entra a bodega:  2 × Lila Mujer M (aptas)                            │
│    Sale de bodega:  2 × Lila Hombre M                                   │
│    Devuelto 2 × $7.000 = $14.000 · Nuevo 2 × $8.000 = $16.000           │
│    ► Cobrar excedente: $ 2.000      [Medio: Efectivo ▼]                 │
│                                       [ Cancelar ]  [ Confirmar cambio ]│
└─────────────────────────────────────────────────────────────────────────┘
```
*(Mockup ilustrativo: el cliente, el teléfono, las filas y los precios son de ejemplo, no son datos reales.)*

### Reglas de cada paso
1. **Cliente y prenda.**
   - Se busca por cliente (nombre, teléfono o documento) y, opcionalmente, por prenda (SKU, escáner o selector línea → color → talla).
   - Se listan solo **unidades devolvibles** = entregadas confirmadas − devueltas o cambiadas antes, dentro del **plazo** (D-PV-02).
   - Si la misma variante está en varios pedidos, se **sugiere** uno (D-PV-03) y se puede elegir otro.
   - **Validación dura:** no se puede devolver ni cambiar una prenda que el cliente no se llevó, ni más unidades de las devolvibles.
2. **¿Qué hace?**
   - Devolver o Cambiar, con cantidad.
   - Estado físico: apta o defectuosa, con motivo del catálogo existente.
3. **Prenda nueva** (solo en cambio).
   - Atajos: «misma prenda, otra talla» y «mismo color, otra línea»; también búsqueda libre.
   - Solo muestra variantes **con stock disponible**.
   - Muestra el precio para el grupo del cliente y la diferencia en vivo.
4. **Confirmar.**
   - Resumen de inventario (entra y sale) y de dinero (cobrar excedente / sin diferencia / a favor del cliente).
   - Una sola confirmación, idempotente.
   - Al terminar ofrece el comprobante y el mensaje de WhatsApp, reutilizando `MensajesPedido`.

### Mostrador (entrega en bodega)
- Si el cliente está presente al retirar y no quiere algo, se usa **lo que ya existe**: ajustar unidades y cancelar lo pendiente en el drawer de Despachos. Conviene volverlo más visible con un texto de ayuda en la pantalla de entregar en bodega.
- Si regresa **después**, se usa Posventa: la prenda nueva se entrega **en el mismo acto**, sin pasar por Despachos ni Entregas.

---

## 6. Propuesta técnica: alternativas

### Alternativa A — Editar el pedido original (cambiar sus líneas). **Descartada.**
- Toca facturas, envíos y totales **nativos de Bagisto**, lo que exigiría modificar Webkul.
- Rompe el histórico, los costos congelados (`bylopez_va_costos_venta`), la comisión ya calculada y la reconciliación de Cartera.

### Alternativa B — Entidad «Posventa» propia + pedido de cambio en Bagisto. **Recomendada.**
- **Tablas nuevas:**
  - `bylopez_lg_posventas` (cabecera: cliente, tipo devolución/cambio, actor, estado, idempotencia, huella, motivo).
  - `bylopez_lg_posventa_lineas`, con dos tipos de línea:
    - **Entra:** `order_item_id` original, variante, cantidad, apta/defectuosa, valor histórico.
    - **Sale:** variante nueva, cantidad, precio aplicado.
- **Devolución** (la parte que entra):
  - Es un evento **distinto** del Retorno: «devuelto después de entregar». Así no se rompe la fórmula de pendientes ni la regla «validación exige 0 pendientes».
  - Su recepción reutiliza el núcleo de `RecibirDevolucionService`: reingreso de aptas, defectuosas, foto del valor C5.
  - Cartera suma el devuelto de posventa igual que el de C5.
- **Cambio** (la parte que sale):
  - Se crea un **pedido de cambio** nativo con `tipo_operacion = cambio` (valor nuevo; o `reposicion`, ver D-PV-06) por la prenda nueva, vinculado a la posventa.
  - El crédito de la devolución **se aplica solo** a ese pedido (motor D10).
  - El excedente queda como saldo de ese pedido y se cobra en el mismo acto (Cartera).
  - Si el cliente queda a favor, se trata según D-PV-05.
  - El pedido de cambio se entrega en el mismo paso (`entregarEnBodega`) o sigue Despachos si es envío.
- **Ventajas:**
  - El inventario sale por la vía nativa (despacho).
  - El costo de la prenda nueva se congela como en cualquier venta.
  - Rentabilidad, Finanzas y Cartera ven hechos reales sin componentes nuevos.
  - El historial del cliente refleja **lo que tiene de verdad**.
- **Costos:**
  - Un pedido extra por cada cambio.
  - Ampliar D10 para que la posventa aplique crédito con su propio permiso, no solo el rol administrador.
  - Definir la comisión del pedido de cambio.

### Alternativa C — Entidad «Posventa» sin pedido nuevo (movimientos directos)
- La salida de la prenda nueva se hace por `InventarioMovimientoService` (origen `cambio_posventa`), más un **cargo o abono diferencial** en Cartera sobre el pedido original.
- **Ventajas:** no crea pedidos y la pantalla es más simple.
- **Costos:**
  - Cartera, Comisiones, Rentabilidad, Finanzas y la Conciliación deben aprender un **componente nuevo**.
  - El costo de la prenda nueva no queda congelado por la vía estándar.
  - Los `order_items` siguen diciendo «M Lila Mujer» aunque el cliente tenga «M Lila Hombre», así que la rentabilidad descuadra si no se corrige en cada lector.

**Recomendación: B.** Reutiliza las fuentes de verdad que ya existen (despacho nativo, C5, D10, Cartera, costos congelados) y deja a la posventa como **orquestador y registro de auditoría**. La complejidad nueva queda en un solo lugar.

---

## 7. Dinero: fórmulas

```
valor_devuelto  = Σ valor_unitario_histórico(order_item) × cantidad        (ValorDevolucionesEnvio, ya existe)
valor_nuevo     = Σ precio_vigente(variante_nueva, grupo_del_cliente) × cantidad   (D-PV-04)
diferencia      = valor_nuevo − valor_devuelto
  diferencia > 0  → cobrar excedente (saldo del pedido de cambio)
  diferencia = 0  → sin dinero
  diferencia < 0  → a favor del cliente (D-PV-05)
```

| Estado de pago del pedido original | Devolución sola | Cambio |
|---|---|---|
| **No pagado** | El saldo baja `valor_devuelto` | El saldo original baja; el pedido de cambio suma `valor_nuevo`; se compensa con crédito, así que el neto es la diferencia |
| **Pagado** | Nace saldo a favor (crédito D10) | El crédito se aplica al pedido de cambio; solo se cobra el excedente |
| **Pago parcial** | Primero baja lo pendiente; lo que sobre es crédito | Igual: el neto es la diferencia |

**Ejemplo con precios reales del pedido 377:** cambiar 10 Rojo Niño 10-12 ($ 6.000) por 10 Rojo Hombre S ($ 8.000) da $ 60.000 devuelto, $ 80.000 nuevo y **$ 20.000 de excedente a cobrar**.

**El domicilio y el flete no se devuelven** (regla ya vigente en `ValorDevolucionesEnvio`: «el domicilio se prestó»). El envío de la prenda de cambio, si no es en bodega, depende de D-PV-08.

---

## 8. Inventario

- **Entra:** solo las aptas suben stock vendible, en la bodega del despacho original (regla C5). Las defectuosas van a «Defectuosas».
- **Sale:** la prenda nueva, por el despacho nativo del pedido de cambio.
- Todo en **una transacción** con bloqueo e idempotencia (patrón `idempotency_key` + `huella` ya usado en Logística). Si no hay stock de la nueva, **no se registra nada**.
- **Riesgo conocido:** si alguien ya sumó a mano las prendas devueltas, por conteo o «sube N», la recepción las contaría dos veces. El asistente debe advertirlo, por ejemplo con un aviso si hubo un conteo físico de esa variante después de la entrega.

---

## 9. Comisiones, rentabilidad y Finanzas

- **Devuelto:** reduce las unidades netas comisionables (D5/D6 ya lo hacen para devoluciones C5; hay que extenderlo a la devolución de posventa).
- **Pedido de cambio:** por defecto **no comisiona** por la parte compensada. ¿Comisiona el excedente? Ver D-PV-07.
- **Rentabilidad:** la venta original pierde el valor devuelto y su costo; el pedido de cambio aporta su venta y su costo. El margen neto del cambio = excedente − (costo nuevo − costo devuelto).
- **Finanzas** (doc `Finanzas/docs/01_AUDITORIA_Y_PLAN_MODULO_FINANZAS.md`) debe leer la posventa como fuente: devoluciones netas y cambios del mes.

---

## 10. Permisos (ACL propuesta)

| Clave | Quién | Qué |
|---|---|---|
| `logistica.posventa.ver` | Bodega, asesoras, administración | Ver el historial de posventa |
| `logistica.posventa.registrar` | Bodega y administración | Registrar devoluciones y cambios dentro de las reglas |
| `logistica.posventa.aprobar` | Administración | Aprobar las excepciones: fuera de plazo, defectuosa, diferencia a favor, entrega validada |
| `logistica.posventa.anular` | Administración | Anular con motivo (solo si se puede revertir el inventario) |

---

## 11. Decisiones que debe tomar Camilo

| ID | Pregunta | Opciones | Recomendación |
|---|---|---|---|
| D-PV-01 | ¿Cómo se modela el cambio? | A editar pedido / **B posventa + pedido de cambio** / C movimientos directos | **B** |
| D-PV-02 | ¿Plazo máximo para devolver o cambiar? | 15 / 30 / 45 días / sin límite; fuera de plazo pide aprobación | 30 días; fuera de plazo con aprobación |
| D-PV-03 | Si la prenda aparece en varios pedidos, ¿cuál se sugiere? | Más reciente / más antiguo / el que tenga saldo pendiente | El más reciente entregado (se puede cambiar) |
| D-PV-04 | ¿Con qué precio se valora la prenda nueva? | Precio vigente del grupo actual del cliente / grupo del pedido original / precio del pedido original si es la misma línea | Vigente del grupo actual; misma línea y talla distinta = sin diferencia |
| D-PV-05 | Si la nueva vale **menos**, ¿qué pasa con la diferencia? | Saldo a favor (crédito D10) / se pierde / reembolso en efectivo | Crédito D10 (sin efectivo) |
| D-PV-06 | ¿Tipo de operación del pedido de cambio? | Nuevo `cambio` / reutilizar `reposicion` | Nuevo `cambio` (reportes claros) |
| D-PV-07 | ¿Comisión en cambios? | No comisiona / comisiona solo el excedente | Solo el excedente |
| D-PV-08 | Si el cambio va por envío, ¿quién paga el flete? | Cliente / ByLopez / según motivo (defecto = ByLopez) | Según motivo |
| D-PV-09 | ¿Defectuosas en posventa? | Igual que C5 (no vendible, pendiente de revisión) / se descartan | Igual que C5 |
| D-PV-10 | ¿Quién registra y quién aprueba? | Bodega registra todo / bodega registra y administración aprueba excepciones / todo requiere aprobación | Bodega registra; administración aprueba excepciones |
| D-PV-11 | Entrega **validada** (comisión en curso): ¿se permite posventa? | Sí, con ajuste D6 / no, hay que anular la validación | Sí, con ajuste D6 automático |
| D-PV-12 | ¿La posventa puede aplicar crédito sin el rol administrador? | Sí, con `posventa.registrar` y solo para el crédito que ella misma genera / no | Sí, limitado a su propio crédito |
| D-PV-13 | ¿Corregir el pedido 377 ya (método de 4 pasos de §2.6) o esperar el módulo? | Ya / esperar | Ya, con respaldo |
| D-PV-14 | ¿Se permite cambiar a una prenda **sin stock** (dejarla pendiente)? | No / sí, como pedido de cambio pendiente de despacho | No en la fase 1 |

---

## 12. Plan por fases

| Fase | Alcance | Depende de |
|---|---|---|
| **PV-0** | Corregir el 377 con el método actual. Texto de ayuda en «Entregar en bodega» (ajustar o cancelar si el cliente no se lleva algo). | D-PV-13 |
| **PV-1** | Devolución después de la entrega: asistente pasos 1, 2 y 4; validación por cliente y prenda; recepción; Cartera; comisiones netas. | D-PV-01, 02, 03, 09, 10, 11 |
| **PV-2** | Cambio: paso 3, pedido de cambio, crédito automático, cobro del excedente, entrega en el mismo acto. | D-PV-04 a 08, 12, 14 |
| **PV-3** | Botones de entrada (detalle del pedido, ficha del cliente), comprobante y WhatsApp, indicadores de posventa para Finanzas. | PV-1, PV-2 |

---

## 13. Pruebas propuestas (dirigidas, secuenciales, base exclusiva)

1. No se puede devolver una prenda que el cliente no se llevó, ni más unidades de las devolvibles.
2. Misma variante en dos pedidos: sugiere el correcto y permite elegir otro.
3. Devolución sobre una entrega en bodega: aptas reingresan; el saldo baja con el valor histórico.
4. Devolución de un pedido pagado: nace crédito; el pedido queda con saldo 0 y saldo a favor.
5. Cambio de igual precio: inventario +1 / −1; dinero 0; pedido de cambio con saldo 0.
6. Cambio con excedente: se cobra solo la diferencia y Cartera cuadra.
7. Cambio a menor precio: diferencia según D-PV-05.
8. Sin stock de la prenda nueva: no se registra nada (todo o nada).
9. Doble clic o reintento: el mismo registro, sin duplicar inventario ni crédito.
10. Concurrencia: dos posventas simultáneas sobre la misma línea no superan las devolvibles.
11. Entrega validada: ajuste de comisión D6 correcto.
12. Anulación: revierte inventario, Cartera y crédito, o se bloquea si ya se consumió.
13. Defectuosa: no suma stock vendible y aparece en Defectuosas.

---

## 14. Riesgos

- **Doble conteo de inventario** si se suma stock a mano y además se registra la recepción (§8).
- **Crédito consumido y luego anulado:** la anulación debe bloquearse o revertir en cadena (D10 ya tiene esta regla para recepciones).
- **Precios cambiados entre la venta y el cambio:** por eso la devolución se valora con el precio **histórico** y la prenda nueva con el **vigente** (D-PV-04).
- **Abuso de plazo:** el plazo y la aprobación de excepciones lo controlan (D-PV-02, D-PV-10).
- **Reembolso nativo de Bagisto:** el equipo lo ha usado en los pedidos 147, 207 y 360. Reingresa stock y bloquea la comisión con `devolucion_sin_politica`. Con la posventa debería **dejar de usarse** para devoluciones (D-PV-10).

---

## 15. Prompt para revisión en ChatGPT

> Copiar el siguiente bloque en ChatGPT junto con este archivo.

```
Eres un consultor senior de producto y arquitectura de software para ERP/e-commerce B2B (mayorista de camisetas en Colombia).
Te adjunto el documento "POSVENTA_DEVOLUCIONES_Y_CAMBIOS.md" de ByLopez (Laravel 12 + Bagisto 2.4.9; regla fija: no modificar el núcleo de Bagisto/Webkul; todo se construye en paquetes propios).

Contexto clave:
- El 80 % de las entregas son "entrega en bodega": el cliente retira en mostrador y el sistema marca todo como entregado en un solo paso.
- Hoy la "devolución" solo existe para unidades NO entregadas (rechazo de transportadora), así que un cliente que devuelve o cambia prendas días después no se puede registrar sin anular la entrega.
- Ya existen y funcionan: recepción de devoluciones con reingreso de inventario y efecto en cartera a precio histórico (C5), crédito del cliente aplicable a otros pedidos (D10), comisiones por unidades netas (D5/D6), precios por grupo de cliente, costos congelados por línea vendida y tipos de operación (venta_normal, muestra, reposicion, garantia; solo venta_normal comisiona).
- El 17 % de los pares cliente+variante aparecen en más de un pedido.

Necesito que:
1. Evalúes críticamente las alternativas A, B y C de la sección 6 y digas cuál elegirías y por qué (consistencia contable, inventario, comisiones, auditoría, simplicidad operativa en mostrador).
2. Revises las fórmulas de dinero (sección 7), sobre todo los casos pagado / no pagado / parcial y el cambio a menor o mayor precio. Señala huecos o dobles conteos.
3. Respondas cada decisión D-PV-01 a D-PV-14 con tu recomendación y su riesgo, indicando cuáles son de negocio (las decide el dueño) y cuáles técnicas.
4. Propongas mejoras al flujo del asistente (sección 5) para que bodega lo haga en menos de 1 minuto desde el celular, incluido el caso "el cliente no trae factura y no recuerda el pedido".
5. Identifiques escenarios que falten (por ejemplo: cambio parcial de varias tallas, cliente que devuelve prendas de dos pedidos a la vez, prenda devuelta de un pedido con despacho por transportadora, cambios en cadena).
6. Propongas políticas comerciales razonables para un mayorista (plazo, estado de la prenda, quién paga el flete, crédito vs. reembolso).
No escribas código. Responde en español, con tablas cuando ayuden, y termina con una lista corta de las 5 decisiones que el dueño debe tomar primero.
```
