# Posventa (devoluciones y cambios) — implementación en desarrollo

> **Estado (2026-12-08):** implementado y probado **solo en desarrollo** (worktree `lpz-posventa`, rama `feat/posventa`, base exclusiva `lpz_cf_posventa`). **Sin commit, sin push, sin producción, sin migraciones en producción.** `packages/Webkul/` no se tocó.
> Diseño y decisiones de negocio: `POSVENTA_DEVOLUCIONES_Y_CAMBIOS.md`. Mapa de dominio: `MAPA_DOMINIO_LOGISTICA.md §17`.

---

## 1. Qué hace

**Logística › Posventa** (`/admin/logistica/posventa`): devolución o cambio de mercancía que el cliente **ya recibió**. Asistente de 4 pasos (cliente y prenda → qué hace → prenda nueva → confirmar), bandeja con historial y detalle con acciones por estado.

No es el *Retorno* de Entregas (mercancía que la transportadora no pudo entregar). Aquí las unidades devolvibles se calculan así:

```
devolvible = entregado confirmado − comprometido en otra posventa viva − reembolsado (Bagisto)
```

Un despacho sin entrega confirmada **no** es devolvible. Las unidades de un Retorno C5 son por definición no entregadas, así que **nunca coinciden** con las de posventa: no hay doble conteo con C5.

---

## 2. Arquitectura final (alternativa B)

```
Bodega registra ─▶ pendiente_aprobacion ─ aprobar (admin) ─▶ pendiente_recepcion ─ recibir ─▶ recibida ─ completar cambio ─▶ completada
 (o mostrador:        (fuera de plazo,        └─ rechazar ─▶ rechazada                  │              (A pedido · B crédito · C cobro · D entrega)
  registrar+recibir    garantía, retracto,                                              └─ devolución pura ─▶ completada
  en UNA transacción)  error de despacho)                       anular (admin, con motivo; solo si nada consumió el efecto)
```

| Pieza | Responsabilidad |
|---|---|
| `Posventa`, `PosventaLinea`, `PosventaSalida`, `PosventaEvento` | Trazabilidad: cliente, pedido(s) y línea(s) de origen, variantes, cantidades, **valor histórico**, motivo, condición física, actor, fechas, aprobación, idempotencia, pedido de cambio, snapshot financiero e historial. |
| `RegistrarPosventaService` | Valida **bajo bloqueo** lo realmente devolvible, plazo y aprobaciones. Idempotente (`idempotency_key` + `huella`). Mostrador: registra y recibe en una sola transacción. |
| `RecibirPosventaService` | Recepción física: reingresa **solo las aptas** a la bodega de origen de cada línea, fija `valor_devuelto`, guarda el snapshot financiero, pide la reevaluación de comisiones. |
| `PrevisualizarPosventaService` | Paso 4: dos resúmenes separados (inventario / finanzas) **sin escribir nada**, con la misma fórmula de Cartera. |
| `CompletarCambioPosventaService` | Pedido de cambio + crédito real + cobro opcional + entrega. **No atómico, por estados recuperables.** |
| `DecidirPosventaService` | Aprobar, rechazar, anular y regularizar lo fiscal. |
| Contratos `PosventaFinanciera`, `PedidoDeCambio` | Frontera con Cartera/D10/Comisiones y con la cadena de Nueva venta. Logística no calcula saldos, créditos ni comisiones. |

Reutiliza, sin crear cálculos paralelos: `CarteraConsultaService`, `CreditoClienteService` (D10), `ReevaluacionComisionesService`, `LineasComisionService` (D5/D6), `InventarioMovimientoService` (vía `ReingresaInventario`), `CatalogoVentaService` (precio por grupo y stock vendible), `BorradorVentaService`/`ConfirmarVentaService` (pedido de cambio), `GestionaCobroPedido` y `DespachoService::entregarEnBodega`.

---

## 3. Fórmulas reales de Cartera y crédito (no se cambiaron; posventa solo alimenta `devuelto`)

```
Dv            = Σ valor_devuelto de recepciones C5 confirmadas  +  Σ valor_devuelto de posventas recibidas/completadas (no anuladas)
totalOperativo = total − Dv − cancelado − ajustado
saldo          = max(0, totalOperativo − aplicadoTotal)                      aplicadoTotal = verificado + sinRevisar
economico      = min(Dv + ajustado, max(0, verificado − totalOperativo))     «lo pagado de más por esas causas»
recibido       = dinero REAL en poder de ByLopez (pagos confirmados que no son crédito ni están en custodia sin conciliar)
generado       = min(economico, recibido)                                    ← único que se puede usar
disponible     = max(0, generado − usado)
```

**La regla «valor devuelto ≠ crédito disponible» ya estaba en D10**; lo que se hizo fue conectar posventa a ese mismo `devuelto`. Casos del enunciado (pedido 440.000, devuelve 60.000), probados con el servicio real:

| Caso | Pagado | Saldo tras devolver | Crédito real |
|---|---|---|---|
| A | 0 | 380.000 | **0** (no se inventa crédito) |
| B | 440.000 | 0 | **60.000** |
| C | 400.000 | 0 | **20.000** (solo el exceso real) |

Cambio (venta 60.000, devuelve 2 u. = 20.000, nueva prenda 2 × 13.000 = 26.000): diferencia **comercial** +6.000 (no es dinero exigible). Lo que se cobra es el **saldo del pedido de cambio** tras aplicar el crédito real: pagado 60.000 → crédito 20.000 → cobra 6.000; sin pago → crédito 0 → el cambio queda debiendo 26.000 (total pendiente 66.000 contra 60.000 originales); pago de 50.000 → crédito 10.000 → 16.000. Un crédito aplicado **no es dinero nuevo**: queda como compensación (`credito_cliente`), no suma como ingreso.

Se agregó a `saldosDePedidos` y `CreditoClienteService::dePedidos` un parámetro opcional `$devolucionSimulada` para la vista previa (misma fórmula; sin él el comportamiento es idéntico al de siempre).

---

## 4. Decisiones aplicadas

**Técnicas (implementadas):** D-PV-01 (posventa + pedido de cambio), D-PV-03 (se sugiere el pedido entregado más reciente), D-PV-04 (precio vigente del grupo del cliente, congelado en `posventa_salidas`; un cambio de talla **no** queda a precio 0), D-PV-06 (tipo `cambio`), D-PV-09 (defectuosas no suben stock vendible), D-PV-12 (crédito automático solo el de esa posventa y ese cliente; `AplicarCreditoService::aplicarPorPosventa` con tope), D-PV-13 (no se tocó el pedido 377), D-PV-14 (sin stock vendible no hay cambio).

**Políticas comerciales configurables o sujetas a aprobación:** D-PV-02 plazo `LOGISTICA_POSVENTA_PLAZO_DIAS` (30); fuera de plazo no se rechaza: queda **pendiente de aprobación**. D-PV-10 Bodega registra y recibe; `logistica.posventa.aprobar` decide las excepciones. D-PV-05 el crédito D10 es lo automático; el reembolso en efectivo sigue siendo una decisión humana de D10 (no se automatiza aquí). D-PV-07 el pedido de cambio **no comisiona**; la comisión original se ajusta por unidades netas. D-PV-08 el flete queda registrado como `pagador_flete` (sin cálculo automático en esta fase). D-PV-11 se permite posventa sobre entrega validada: D5/D6 ajustan la comisión.

**Nuevas, pendientes de Camilo:**

| ID | Pregunta | Estado |
|---|---|---|
| D-PV-15 | Devolver una prenda de un **pedido de cambio pagado con crédito**: hoy solo el dinero real genera crédito nuevo (prueba PV-35: de 13.000 devueltos genera 6.000, los 20.000 ya consumidos no se regeneran). ¿Se reintegra el crédito original? | **Abierta** (política D10) |
| D-PV-16 | ¿Quién completa el cambio? Hoy exige permisos de ventas (`ventas_asesor.pedidos.create` + `.tipo_operacion`): Bodega puede registrar y recibir, pero un administrador completa el cambio. ¿Se crea un permiso propio? | **Abierta** |
| D-PV-17 | Factura nativa de Bagisto tras devolver: igual que C5, **no se toca** (Cartera es la verdad); puede quedar `pending` aunque el saldo sea 0. ¿Se sincroniza? | Abierta |
| D-PV-18 | Flete de un cambio por envío: solo se registra el pagador; el cobro/costo automático queda fuera. | Abierta |

---

## 5. Permisos (ACL)

| Clave | Quién | Qué |
|---|---|---|
| `logistica.posventa` | Bodega, administración, consulta | Ver bandeja y detalle |
| `logistica.posventa.registrar` | Bodega y administración | Registrar, recibir y completar |
| `logistica.posventa.aprobar` | Administración | Aprobar/rechazar excepciones; marcar lo fiscal como regularizado |
| `logistica.posventa.anular` | Administración | Anular con motivo, solo si nada consumió el efecto |

Autorización en backend por ruta (Bouncer) **y** en cada servicio. El asesor no recibe ninguna por defecto. **Asignar las claves a los roles reales es un paso de despliegue** (no se hizo).

---

## 6. Concurrencia, idempotencia y atomicidad (qué se afirma y qué no)

- **Atómico (una transacción):** registrar + recibir en mostrador (cabecera, líneas, reingreso a inventario, valor devuelto, snapshot, comisiones solicitadas). Si algo falla, no queda nada.
- **Serialización:** se bloquean las líneas del pedido (`FOR UPDATE`, orden estable) **antes** de leer lo devolvible; dos usuarios sobre las mismas prendas se serializan.
- **Idempotencia:** `idempotency_key` + `huella` + UNIQUE; doble clic = misma posventa. En el cambio, claves deterministas por posventa y paso (`pv-credito-…`, `pv-cobro-…`, `pv-entrega-…`).
- **NO atómico (a propósito):** completar un cambio. `OrderRepository::create()` de Bagisto hace su propio commit y no se puede envolver. Estado recuperable: si algo falla, la posventa queda `recibida` con su historial; volver a completarla **reanuda** sin duplicar pedido, crédito ni cobro. No se afirma atomicidad entre el pedido, el crédito y el cobro.
- **Doble conteo de inventario:** si hay un conteo físico o ajuste manual de esa variante **posterior a la entrega**, la recepción exige confirmación explícita antes de reingresar.

---

## 7. Comisiones, costos y rentabilidad

- Las unidades devueltas y recibidas salen del libro del umbral como `no_entregada` (el CHECK `bvaum_tipo_chk` impide tipos nuevos sin migrar). D5 recalcula antes de liquidar; D6 ajusta **solo el exceso** después de pagar. Probado con entrega en bodega **validada** (PV-18 a PV-20).
- El pedido de cambio es tipo `cambio`: no comisiona. Efecto comercial reconciliable: *venta original − devolución reconocida + pedido de cambio*.
- El costo de la prenda nueva se congela como en cualquier venta (por el flujo estándar de pedido). El costo de lo devuelto sigue en la venta original; **no** se revirtió el costo congelado (queda para Finanzas).
- Anular una posventa saca sus unidades del «devuelto» y de las unidades netas, y reevalúa comisiones.

---

## 8. Facturación y condiciones legales

Hallazgo verificado en el código: el aplicativo **no tiene facturación electrónica ni notas crédito propias**; solo las `invoices` nativas de Bagisto. Por eso:

- Una devolución con dinero sobre un pedido con factura queda **`pendiente_revision` fiscal** («si la venta tiene factura electrónica, el ajuste/nota crédito se gestiona fuera del aplicativo»). Nunca se marca sola como regularizada: solo `logistica.posventa.aprobar` lo hace, con nota.
- No se generan documentos DIAN. Garantía, retracto y error de despacho **no** se bloquean por el plazo comercial: pasan a revisión de administración. No se impone crédito en tienda: el reembolso sigue siendo una decisión humana.

---

## 9. Casos límite (Fase 10)

| # | Caso | Evidencia |
|---|---|---|
| 1 | Misma prenda en dos pedidos | Líneas por pedido, el más reciente primero (PV-32 y capturas) |
| 2–4 | Cambio con prendas de dos pedidos / varias tallas / varias líneas | **PV-36** |
| 5–8 | Devolución parcial; sin pago, abono, pagado | PV-01–03, PV-21–23 |
| 9, 11 | Crédito previo; cambio de un cambio | PV-35 (límite documentado, D-PV-15) |
| 10 | Devolución anterior de la misma variante | PV-05 |
| 12–13 | Entrega validada; comisión ya pagada | PV-18, PV-19 |
| 14 | Defectuosa | PV-08, PV-09, PV-20 |
| 15 | Envío nacional en tránsito | PV-07 |
| 16 | Stock agotado | PV-26 (al registrar). Entre vista previa y confirmar se revalida en el registro y de nuevo al crear el pedido |
| 17–18 | Dos usuarios; doble clic | PV-05 (secuencial) y **PV-38/PV-39 (procesos reales)**; PV-10 |
| 19 | Crédito ya usado y anulación | **PV-37** |
| 20 | Bodega de origen ≠ recepción | Por diseño: reingresa a la bodega del despacho de cada línea. **Sin prueba con dos bodegas** |
| 21 | Factura que requiere regularización fiscal | PV-16 |
| 22 | Producto que el cliente no recibió | PV-05 |

---

## 10. Archivos

**Creados (Logística):** migración `2026_12_08_100022_create_bylopez_lg_posventas_tables`; modelos `Posventa`, `PosventaLinea`, `PosventaSalida`, `PosventaEvento`; enums `EstadoPosventa`, `CategoriaPosventa`; DTOs `SolicitudPosventa`, `SolicitudRecepcionPosventa`, `ResultadoPosventa`; contratos `PosventaFinanciera`, `PedidoDeCambio`; adaptadores `Support/Posventa/PosventaViaVentasAsesor`, `PedidoDeCambioViaVentas`; servicios (6, ver §2); `PosventaController`; config `posventa.php`; vistas `admin/posventa/{index,componente,estilos}`; textos `lang/{es,en}/posventa.php`.
**Creados (VentasAsesor):** migración `2026_12_08_000001_allow_cambio_in_clasificaciones_pedido_tipo`.
**Modificados:** Logística — `acl.php`, `menu.php`, `routes.php`, `LogisticaServiceProvider`, `AutorizacionLogistica`, `OperacionLogisticaInvalidaException`, `GestionaCobroPedido`/`CobroViaCartera` (parámetro opcional `observacion`), `lang/{es,en}/app.php`, `MAPA_DOMINIO_LOGISTICA`. VentasAsesor — `CarteraConsultaService`, `CreditoClienteService`, `AplicarCreditoService`, `LineasComisionService`, `ConfirmarVentaService`, `TipoOperacionPedido`, `NuevaVentaController`, `ConfirmarNuevaVentaRequest`, vista de Nueva venta, textos.
**Pruebas:** `Log19` a `Log22`, `Concurrencia/Log23` + `proceso_posventa.php`, `helpersPosventa.php`.

**Migraciones:** 2 (ver arriba). **Obligatorias antes de desplegar**; la de VentasAsesor es necesaria o crear un pedido de cambio falla en el CHECK.

---

## 11. Pruebas

Ver §12 (resultados exactos, completados al cierre).

## 12. Despliegue (no ejecutado) y riesgos

1. Aplicar las 2 migraciones (con respaldo previo) y `optimize:clear` + `optimize`.
2. Asignar `logistica.posventa*` a los roles (BODEGA: ver + registrar; ADMIN: todas).
3. Decidir D-PV-15 y D-PV-16 antes de usar cambios con crédito en producción.
4. Riesgos conocidos: ver §4 (D-PV-15 a D-PV-18); no se probó con dos bodegas; el flujo de cambio depende de que el usuario tenga permisos de ventas.

---

## 13. Resultados de pruebas (2026-12-08, base exclusiva, secuenciales)

| Suite | Resultado |
|---|---|
| Log19 devolución (PV-01–17), Log20 comisiones (PV-18–20), Log21 cambio (PV-21–29, 35), Log22 HTTP/ACL (PV-30–34), en un solo proceso | **35 passed, 259 aserciones** (633 s) |
| Log21 PV-36 (dos pedidos de origen, dos prendas nuevas) y PV-37 (anulación tras consumir crédito) | **2 passed, 17 aserciones** |
| Concurrencia real `Concurrencia/` PV-38/39 (procesos PHP, base descartable) | **2 passed, 14 aserciones** |
| Regresión: Log12 (5), Log07 (15), D10Crédito (15), PagB (14), D5/D6 (4), Com08 (3), G11 tipo operación (4), ACL/menú VentasAsesor (12) y CorteConfeccion (2), Log08 (7), Log16 (2), Log14 (8) | **todas verdes** |

Navegador real (Chrome headless contra servidor local y base clonada): listado y asistente a 375, 430, 768, 1024 y 1440 px; sin desborde horizontal, sin errores de consola, botón principal siempre visible (44 px). Un hallazgo corregido: a 1024 px la tabla cortaba «Ver»; ahora usa tarjetas por debajo de 1180 px.

No verificado: dos bodegas distintas (origen ≠ recepción); permisos de roles reales de producción; despliegue.
