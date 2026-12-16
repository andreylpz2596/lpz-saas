# 21 · Conciliación integral 99 Envíos ↔ ByLopez — implementación

Rama `feat/conciliacion-99envios` (worktree `C:/xampp/htdocs/lpz-conc99`, desde `origin/develop` ef73cd0090). Alcance autorizado (2026-12-15): análisis, implementación, pruebas locales y publicación en **pruebas.alpz.com.co**. Producción: solo lectura. Sin pagos reales, retiros ni cambios de datos productivos. `packages/Webkul/` intacto.

Base: Cargues 19 (dinero), 20 (relevo), 16 (Envíos completos v3), Logística C6 (custodia/conciliación), CUENTAS_TRANSPORTADORAS.

## 1. Hallazgos de F0 (producción, solo lectura, 2026-12-15)

- Guías de 99: `transportadora_codigo = INTER_RAPIDISIMO` (transportadora **efectiva**), `origen_guia = '99envios'` (75), `liquida_cuenta_corriente = 0`. El intermediario está en `origen_guia`, no en la transportadora.
- Transportadora `99ENVIOS` (id 2) existe, `liquida_cuenta_corriente = 0`.
- C6 activo (`LOGISTICA_RECAUDO_DESDE_COBRO = 2026-11-16`) pero **0 pagos con guía** y 0 liquidaciones: la maquinaria de custodia nunca se usó.
- Medio `contraentrega_recaudo` ya existe (lo usa «Cobro reportado» de C6).
- Carga 51 (2026-12-12) dejó al día las entregas del corte 11/12.

## 2. Decisiones técnicas (tomadas dentro de las reglas D1–D6 del encargo)

| Tema | Decisión |
|---|---|
| D3 «Recaudado por tercero — pendiente de recepción» | **No se crea un estado nuevo de pago.** Se compone con lo existente: pago `contraentrega_recaudo` con `guia_id` (cobro al cliente probado → Cartera deja de mostrar saldo) + movimiento `recaudo` C6 en la cuenta del **intermediario** (custodia) hasta que una liquidación con efectivo lo concilie. Etiqueta derivada «Recaudado por 99 Envíos · pendiente de recepción». La Transaction nativa del pedido registra el cobro, no un abono bancario; el banco solo entra por la liquidación (efectivo). |
| D5 responsable del recaudo | Nuevo resolutor `CuentaResponsableGuia`: si `origen_guia` está en `logistica.cuentas.intermediarios` (`99envios → 99ENVIOS`) la cuenta es la del intermediario y se usa SU bandera `liquida_cuenta_corriente`; si no, la transportadora de la guía con su snapshot. Lo usan `RecaudoDesdeCobro`, `CobrarEntregaService`, `CobroReportadoService`. La transportadora efectiva nunca recibe el recaudo: sin doble obligación. |
| Propuestas de recaudo (D1) | Cobro completo comprobado ⇔ guía Cartera 99 `pagado` + acreditación del extracto correspondiente + vínculo inequívoco (guía completa + sucursal + guía ByLopez con `origen_guia=99envios`) + `valor_comercial ≥ exigible` (exigible = `RecaudoPorGuia`, descuenta abonos y otras guías). Importe propuesto = exigible (nunca más que el saldo del pedido). |
| Diferencias (D2) | Se clasifican, no se ajustan: acreditado − exigible; flete cobrado al cliente = VC − esperado; costo 99 = servicio reportado; diferencia logística = flete cobrado − costo 99. Tolerancias parametrizables (pesos, %, por proveedor, con historial). Dentro de tolerancia: aprobable por lote. Fuera: solo individual con motivo. **Sin ajustes monetarios automáticos.** |
| Aprobación | Solo administrador (permiso nuevo `logistica.conciliacion_99.aprobar`). Aprobar = registrar el cobro por `CobrarEntregaService` (idempotente por propuesta) → confirmación del pago → `RecaudoDesdeCobro`. Lote con vista previa de consecuencias. Bloqueo por fila (`FOR UPDATE`) contra dos administradores. |
| Retiros y banco | Tabla propia de retiros (Cargue 4). **Distribución = liquidación C6** de la cuenta 99ENVIOS (`LiquidarCuentaService`): selección manual / todos / parcial, propuesta FIFO del servicio C6 (etiquetada como sugerencia interna), reasignación manual con motivo. El monto distribuido ≤ recibido en banco − ya distribuido; el resto queda «sin distribuir» en el retiro (histórico, guías sin pedido, otros). Recepción bancaria exige comprobante. |
| D4 | Corte con saldo inicial explícito (con evidencia) y diferencia visible; nunca se cuadra con ajustes. |
| D6 | Sin cambios en comisiones: la regla C6 existente (conciliado ≥ cobrado) bloquea hasta la liquidación con efectivo. |

## 3. Modelo de datos (Logística, migración aditiva `2026_12_15_100025_conciliacion_99envios`)

- `bylopez_lg_99_movimientos` — extracto: sucursal, fecha, tipo, concepto, concepto_normalizado, guía, importe DECIMAL(14,2), ordinal, huella UNIQUE, carga_id/fila (primera y última vista), retiro_id.
- `bylopez_lg_99_cartera` — una fila por (sucursal, guía): estado de pago, VC, flete, consignado, fecha consig., vínculo (guía/pedido/envío/cliente), movimiento_id, clasificación, importes de diferencia, propuesta (estado, importe, pago_id, admin, motivo).
- `bylopez_lg_99_retiros` + `bylopez_lg_99_retiro_liquidaciones` (retiro ↔ liquidación C6 con importe).
- `bylopez_lg_99_cortes` + `bylopez_lg_99_corte_eventos`.
- `bylopez_lg_99_tolerancias` + `bylopez_lg_99_tolerancia_historial`.

## 4. Cargues (motor existente, sin importador paralelo)

| Tipo | Procedimiento / extensión | Efecto |
|---|---|---|
| Envíos completos (v3) | sin cambios | hitos logísticos |
| Cartera completa 99 | `sp_cg_99_cartera_v1` + `Cartera99Extension` | upsert `bylopez_lg_99_cartera`, vínculo, clasificación, propuesta (sin pagos) |
| Extracto 99 | `sp_cg_99_extracto_v1` + `Extracto99Extension` | inserta movimientos nuevos (huella), sin duplicar archivos superpuestos |
| Retiros 99 | `sp_cg_99_retiros_v1` + `Retiros99Extension` | upsert retiros por id externo o huella; mapeo real pendiente de verificar |

## 5. Estado

Ver §6 (se completa al cerrar cada fase).
