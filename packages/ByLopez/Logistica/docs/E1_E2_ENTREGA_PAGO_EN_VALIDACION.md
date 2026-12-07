# E1 y E2 — Entrega con pago en validación y seguimiento en Cartera

**Fecha:** 2026-12-07 · **Para:** Camilo Gaitán (ByLopez / LÓPEZ LÓPEZ) · **Rama:** `feat/e1e2-entrega-pago-validacion` (base `develop` 0e5bbec78f)
**Diseño de referencia:** `DISENO_ENTREGA_RAPIDA_Y_GUIA_POSTERIOR.md` (§2–§5) y `AUDITORIA_ENTREGA_BODEGA.md`.
**Fuera de alcance (no implementado):** E3 despacho sin guía, E4 guía posterior, E5 alertas de guías, E6 regularización histórica, rediseño de Despachos.

---

## 1. Qué cambia para Bodega (E1)

| Situación del pedido (Cartera) | Antes | Ahora |
|---|---|---|
| Pagado y confirmado | Entregar | Igual |
| **Cubierto por lo confirmado + lo reportado sin revisar** (saldo 0, algo en revisión) | Bloqueado (solo «Esperar» o crédito con permiso) | **Una acción:** casilla de responsabilidad + «Entregar / Despachar con pago en validación» |
| Falta dinero real (saldo > 0) | Esperar / Cobrar al entregar / Crédito | Igual (los mismos radios). Si quien opera tiene `ventas_asesor.cartera.registrar`, aparece además «Recibí en efectivo» |
| Contra entrega | Cobra quien entrega | Igual (la acción nueva no aplica) |

**La acción nueva NO:** confirma pagos, crea crédito, registra dinero, cambia saldos ni habilita comisiones.

### 1.1 Reglas del servidor (no basta con la interfaz)

1. Solo aplica si `saldo = 0` y `sin_revisar > 0` y el pedido no es contra entrega (`DisposicionCobroService::validarPagoEnValidacion`).
2. Exige la casilla (`responsabilidad_requerida`, 422).
3. **Foto vigente:** el drawer envía lo que la persona vio (confirmado, en revisión, saldo). Bajo el bloqueo del pedido el servidor lo compara con Cartera. Cualquier diferencia → 409 `situacion_pago_cambio` con las cifras actuales; el drawer recarga y hay que volver a decidir.
4. Con saldo real sin cubrir → 409 `pago_en_validacion_no_aplica` (no se abre crédito automático).
5. Permisos: los MISMOS de la salida (recogida: `logistica.despachos.despachar` + `logistica.entregas.registrar`; transportadora: `despachar`). No se creó ni asignó ningún permiso.
6. En la misma transacción: Shipment nativo (salida de inventario) → entrega (recogida) → decisión `pago_en_validacion` con la foto → guía (transportadora, con `disposicion_cobro_id`).
7. **Cada salida exige su confirmación.** Una decisión `pago_en_validacion` nunca es la «vigente» de la siguiente (despachos parciales).
8. Transportadora: con un pago en revisión la guía no puede llevar recaudo (regla F1 existente); sale con recaudo 0.
9. `registrar()` (endpoint de decisión suelta) rechaza el tipo `pago_en_validacion`: solo nace con la salida.
10. Idempotencia: misma clave = mismo resultado (doble clic / reintento tras perder conexión).

### 1.2 Efectivo en mostrador (primer paso aparte)

`POST …/despachos/pedidos/{id}/efectivo-mostrador` → `CobroMostradorService` → `RegistrarPagoService` (Cartera de siempre).
- Solo recogida; exige `despachar` + `entregas.registrar` (Logística) **y** `ventas_asesor.cartera.registrar` + alcance (Cartera). **Bodega hoy no tiene el permiso de Cartera:** el formulario no le aparece y el servidor la rechaza. Asignarlo es decisión de Camilo (D-ER4).
- Monto ≤ saldo (lo valida Cartera). El efectivo queda **sin revisar** salvo que quien registra pueda revisar (comportamiento existente).
- **No se anida con la entrega:** Cartera toma su cerrojo de comprobantes y luego bloquea `orders`; la entrega bloquea `orders` primero. Son dos pasos, cada uno con su clave: si la entrega falla, el reintento no duplica el pago.

### 1.3 Foto guardada (`bylopez_lg_disposiciones_cobro`)

Pedido · usuario (id y nombre) · rol (id y nombre) · fecha · total · confirmado · sin revisar · saldo · pagos (`[{pago_id, monto, medio, estado}]`) · aceptación expresa · Shipment · entrega. Inmutable (el modelo rechaza update/delete). No crea deuda personal ni movimiento a nombre del empleado.

### 1.4 Coordinación de bloqueos con el rechazo

`RechazarPagoService` ahora bloquea también los pedidos de sus aplicaciones, en el mismo orden global que `ConfirmarPagoService` (pago → aplicaciones → pedidos por id). Las salidas no bloquean pagos: no hay ciclo.
**Hallazgo honesto:** las pruebas EPV-3/EPV-4 pasan con y sin este cambio. El rechazo ya quedaba esperando por un efecto indirecto (escribe filas con clave foránea al pedido, lo que toma un bloqueo compartido sobre él). El cambio hace la coordinación explícita, anterior y documentada, sin depender de ese efecto.

---

## 2. Qué cambia para Administración (E2)

En **Cartera › Pagos**, bajo los indicadores, un bloque **«Entregados con pagos pendientes de validación»** (solo aparece si hay casos):

| Chip | Criterio (derivado del saldo ACTUAL de Cartera) | Lista al hacer clic (`?entrega=`) |
|---|---|---|
| Entregados hoy | queda algo sin revisar y la primera salida con pago en validación fue hoy | pagos SIN REVISAR de esos pedidos |
| Sin verificar desde antes | igual, salida de un día anterior (fecha local America/Bogota): **atrasada desde el día siguiente** | ídem |
| Rechazados después de entregar | ya no hay nada por revisar y hay saldo → **incidencia de cobro**; «saldo por recuperar» = ese saldo | comprobantes rechazados después de la salida |
| Resueltos | saldo 0 y nada por revisar | pagos de la salida |

- Cada tarjeta de pago de esos pedidos muestra la marca (responsable, fecha, días, faltante).
- Revisar el comprobante: el detalle de pago de siempre (Ver / Confirmar / Rechazar).
- **Sin tabla nueva ni evento financiero nuevo:** todo se deriva de la decisión y de Cartera; no se duplican obligaciones.
- Nada se confirma por tiempo. Despacho y stock no se tocan con un rechazo; el pedido no vuelve a «Sin despachar».
- Alcance: el de Cartera del actor (todos / propios / ninguno).

---

## 3. Migración

`packages/ByLopez/Logistica/src/Database/Migrations/2026_12_07_100022_pago_en_validacion_en_disposiciones_cobro.php` (aditiva):
- Reemplaza `bylgdc_tipo_chk` para admitir `pago_en_validacion` (los dos valores anteriores intactos; ninguna fila cambia).
- Columnas nullable: `total_referencia`, `verificado_referencia`, `pagos_referencia` (JSON), `rol_id`, `rol_snapshot`, `responsabilidad_aceptada`, `shipment_id` (FK shipments), `entrega_id` (FK entregas); índice `(tipo, created_at)`.
- CHECK `bylgdc_pev_chk`: una decisión `pago_en_validacion` siempre trae aceptación, pagos, total, verificado y Shipment.

**Aplicar (solo la nueva):** `php8.3 artisan migrate --force --path=packages/ByLopez/Logistica/src/Database/Migrations/2026_12_07_100022_pago_en_validacion_en_disposiciones_cobro.php`
**Revertir:** `php8.3 artisan migrate:rollback --force --path=<misma ruta>`. Se **detiene sin tocar nada** si ya hay decisiones `pago_en_validacion` (borrarlas eliminaría la trazabilidad de entregas reales). Probado en base descartable: up → down → up, CHECK rechaza una fila incompleta, down protegido.
**Código sin migración:** si el código llega antes que la migración, la opción no se ofrece (`pagoEnValidacionDisponible()`), y Cartera no muestra el bloque.

---

## 4. Archivos

**E1** (commit `feat(logistica): E1 …`): `DisposicionCobroService`, `DespachoService`, `CobroMostradorService` (nuevo), `ContextoDespachoService`, `DespachosController`, `routes.php`, `ResponderOperacionesLogisticas` (detalles con estructura fuera de la traducción), `TipoDisposicionCobro`, `DisposicionCobro`, `OperacionLogisticaInvalidaException`, `ConfirmacionPagoEnValidacion` (nuevo), `SolicitudRecogida`, `SolicitudDespacho`, contrato `FotoFinancieraPedido` + `SinFotoFinanciera` + `FotoFinancieraDesdeCartera` (nuevos), providers, `componente.blade.php`, lang es/en, `RechazarPagoService`, migración, pruebas `Log21…`, `EntregaPagoValidacionConcurrenteTest` + `proceso_entrega_pev.php`, ajuste de `Log14` (F6-1 compara la clave de permiso nueva).
**E2** (commit `feat(cartera): E2 …`): `EntregasPagoEnValidacionService` (nuevo), `BandejaPagosService`, `ListarPagosRequest`, vistas `pagos/index` + parciales `entregas-validacion` y `entrega-validacion-marca`, lang es/en, prueba `PagN…`.
**Webkul:** sin cambios.

---

## 5. Pruebas

Base exclusiva `lpz_cf_e1e2` (y clones `lpz_cf_e1e2b/c/d`), datos sintéticos; ningún pedido real.

| Prueba | Resultado |
|---|---|
| `Log21EntregaPagoEnValidacionTest` (E1-1…E1-14) | 14/14 |
| `EntregaPagoValidacionConcurrenteTest` (procesos reales: doble entrega, confirmación y rechazo concurrentes) | 4/4 |
| `PagNEntregasPagoValidacionTest` (E2-1…E2-4) | 4/4 |
| `Log14DisposicionCobroTest` (F6 existente) | 8/8 |
| Reversión de migración en base descartable | OK |
| Visual (Chrome headless, base visual propia): drawer escritorio 1366 y móvil 390; efectivo → pago en validación → entrega por la interfaz; Cartera escritorio y móvil | sin errores de consola ni desbordes |
| Regresión completa (línea base vs rama) | ver §6 |

---

## 6. Regresión: línea base vs rama

Método: la misma lista de archivos, corrida archivo por archivo, en dos árboles:
- **Línea base:** `develop` 0e5bbec78f, árbol limpio separado.
- **Rama:** la rama de E1/E2.

Cada corrida usa su propia base exclusiva (`lpz_cf_e1e2`, `…b`, `…c`, `…d`). La comparación se hizo por archivo y por nombre de prueba.

| Bloque | Línea base | Rama | Diferencia |
|---|---|---|---|
| Logística + VentasAsesor (1.ª mitad) | 680 pasan · 1 falla | 695 pasan · 0 fallan | +14 (E1); el fallo de la base es ambiental (ver abajo) |
| VentasAsesor (2.ª mitad) + Unit + Concurrencia + Cargues | 919 pasan · 192 fallan · 3 omitidas | 927 pasan · 192 fallan · 3 omitidas | +8 (EPV 4 + E2 4); **los mismos 192 fallos, prueba por prueba** |
| CorteConfeccion | 608 pasan · 2 fallan | 609 pasan · 1 falla | la misma `RET-16` falla en ambos; `ReasignacionPrendas` (UniqueConstraint intermitente) solo en la base |

**Regresiones nuevas causadas por E1/E2: ninguna.**

Fallos preexistentes (también en `develop` sin E1/E2):

1. **Cargues, 182 (Feature + Unit):** no se ejecutan. `CarguesTestCase` exige `CARGUES_PRUEBAS_AISLADAS=1` y una instancia MariaDB aislada (otro puerto, datadir en scratchpad, base `lpz_saas_testing`). Cargues no usa ninguna clase tocada por E1/E2; se verificó con grep. Queda sin cubrir por esta corrida en las dos ramas por igual.
2. **Guarda de base, 3:** `ListenerAtribucionPedidoTest` 35, `ReconciliacionAtribucionesTest` 13 y `Unit/GuardBaseDePruebasTest` exigen que la base se llame `lpz_saas_testing`. Aquí se corrió contra bases `lpz_cf_*` (base exclusiva por regla del proyecto).
3. **Tiempo, 1:** `Fase03gbNuevaVentaTest` «sin N+1» midió 1.336 ms contra un límite de 700 ms. Es sensible a la carga de la máquina, con cuatro corridas en paralelo.
4. **Funcionales ya presentes en `develop`, 6:**
   - `Fase03fVentasSimultaneasTest` «advertencia 38 físicas»: stock negativo en el JSON.
   - `Fase03gbDisponibilidadTest` D-10: JS de la vista, `const etiquetas = null`.
   - `Fase03gdEntregaDireccionPagoTest` ×3: 422 en confirmar o guardar domicilio, y la pantalla de entrega.
   - `PagBModeloPersistenteTest` «códigos de medio de cobro».
5. **Ambiental, 1 (solo línea base):** `D10CreditoClienteTest` D10-01, `rename(... bootstrap/cache/services.php): Acceso denegado`. Es un choque de archivos de Windows entre dos corridas paralelas del mismo árbol. En la rama, la misma prueba pasa.

Las cuentas no se pueden sumar en una línea simple: en la 1.ª mitad la línea base tiene 1 fallo ambiental que la rama no tiene. Lo que se comparó es que **ningún nombre de prueba falla en la rama sin fallar también en la línea base**.

### 6.1 Código combinado con la rama del servidor de pruebas

`integracion/pruebas-20261126` (5224077432) + E1/E2: la combinación fue limpia, sin conflictos. Se corrieron:
- las pruebas nuevas (Log21, PagN, EPV);
- F6 (Log14);
- las tres pruebas que `develop` agregó o cambió después de la base: Log19, Resp01 y PagK.

Todo pasa salvo **PagK «un pedido ya cubierto…»** (409 en vez de 201). **Es preexistente:** falla igual en 5224077432 sin E1/E2. La prueba sube dos pagos con la misma imagen falsa, byte a byte, y el detector de comprobantes duplicados (en producción desde el 2026-12-06) rechaza el segundo. Hay que corregirla en su propio hilo; no se toca aquí.
