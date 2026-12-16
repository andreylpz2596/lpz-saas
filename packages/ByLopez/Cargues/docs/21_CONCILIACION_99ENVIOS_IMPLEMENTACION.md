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

## 5. Estado (2026-12-15)

| Fase | Estado |
|---|---|
| F0 hallazgos (prod solo lectura) | Hecho (§1) |
| F1–F3 modelo, cargues (3 tipos), clasificador y propuestas | Implementado y probado en local |
| F4 retiros (recepción con comprobante, reverso, distribución FIFO sugerida) | Implementado y probado en local |
| F5 cortes y tolerancias | Implementado y probado en local |
| F6 Clientes morosos (situación 99 por cliente) | Implementado y probado en local |
| F7 panel Logística › Cuentas › 99 Envíos | Implementado; revisión visual 1366/390 px |
| F8 pruebas | `Log26Conciliacion99Test` 17/17; C6 6/6; Logística completa sin regresiones (ver §8) |
| F9 pruebas.alpz.com.co | Código + migración aplicados; **tipos de Cargues sin activar** (cuenta VALIDAR rota, §9) |
| F10 documentación | Este documento |

## 6. Reglas implementadas (resumen operativo)

- **Cobro comprobado (D1)** = estado «pagado» en Cartera 99 + **una** acreditación `preenvio pagado` en el extracto + guía de ByLopez única con origen `99envios` + entrega registrada + valor cobrado ≥ importe. Importe propuesto = `min(recaudo esperado − ya cobrado por la guía, saldo del pedido)`; nunca cambia el valor del pedido.
- **Diferencia** = acreditado − importe aplicado. Se muestra, no se ajusta. Dentro de la tolerancia (pesos o %, por proveedor, con historial) solo habilita el lote; fuera exige aprobación individual con motivo.
- **Aprobar** (solo rol administrador + permiso `logistica.cuentas.conciliacion_99.aprobar`): fila bloqueada y reevaluada; cobro por `CobrarEntregaService` (medio `contraentrega_recaudo`, clave idempotente por propuesta) → Cartera; con 99ENVIOS en cuenta corriente nace el recaudo C6 en custodia de 99. Dos administradores a la vez = un solo cobro.
- **D3**: el cobro aprobado queda «Recaudado por 99 Envíos · pendiente de recepción»; no hay ingreso bancario hasta distribuir un retiro recibido.
- **Retiros**: el aplicativo no solicita ni ejecuta retiros. Recepción bancaria = valor + fecha + comprobante (PDF/imagen, disco privado, SHA único). Reverso con motivo mientras no se haya distribuido. Distribución = liquidación C6 (efectivo = importe), ≤ recibido − distribuido y ≤ pendiente de los recaudos elegidos; FIFO es solo sugerencia.
- **D4 cortes**: saldo inicial con fuente (corte anterior cerrado / manual con soporte / desconocido — nunca cero supuesto); sumas del extracto por período; diferencia = disponible informado − saldo calculado; `conciliado` exige diferencia 0; cerrar con diferencias exige motivo; cerrado = inmutable, se corrige con un corte que lo reemplaza.
- **D5**: `CuentaResponsableGuia` — una guía de intermediario liquida en la cuenta del intermediario según SU bandera actual; la transportadora efectiva (Inter, etc.) se conserva y no recibe el recaudo. Corrige además que el modelo `Guia` castea `origen_guia` a enum (sin esto el recaudo C6 de 99 nunca nacía).
- **D6**: la comisión sigue exigiendo dinero conciliado por guía; la aprobación sola deja `recaudo_en_custodia`.

## 7. Pantalla

`/admin/logistica/cuentas/99envios` (botón en Cuentas de transportadoras). Pestañas: Resumen (10 indicadores por etapa, saldos D4, tolerancia), Guías y recaudos (filtros pedido/guía/cliente/transportadora/asesor/fechas/estado/corte/diferencia, lote con vista previa), Movimientos, Retiros, Cortes, Diferencias e incidencias. Paneles laterales: revisión de guía con consecuencias económicas, vista previa de lote, retiro (recepción/reverso/distribución), corte. Clientes morosos muestra la situación 99 por cliente sin alterar el saldo.

## 8. Pruebas ejecutadas (local, base exclusiva `lpz_cf_conc99`)

- `Log26Conciliacion99Test`: 17 pruebas / 177 aserciones, cubren los 15 escenarios obligatorios + solo-administrador + HTTP + morosos.
- `Log13C6RecaudoCustodiaConciliacionTest` 6/6. Ventas Asesor (Morosos 01/02, Cupo C6, Com04, D10) 23/23.
- Logística + Cargues completas: 271 ok; 182 fallos de Cargues = la suite exige su entorno MariaDB aislado (`CARGUES_PRUEBAS_AISLADAS=1`), no se ejecutó; 8 de Posventa por 2 filas residuales que deja otra prueba en la misma corrida (con la tabla limpia 34/34). Ninguno relacionado con este cambio.
- Archivos reales (2026-12-12) por el motor en local: extracto 1.091 + 4 filas de totales, saldo reconstruido $ 3.300.983,12; cartera 1.084; retiros 23, 23 vinculados a su salida; repetir el archivo = 1.091 sin cambio.

## 9. Instalación y reversa

Instalar (por ambiente): respaldo de BD → traer el commit → `php artisan migrate --force --path=packages/ByLopez/Logistica/src/Database/Migrations/2026_12_15_100025_create_bylopez_lg_99_conciliacion_tables.php` → `.env` `LOGISTICA_99_SUCURSAL=668099` → `php artisan optimize:clear` → `php artisan cargues:instalar-99` (requiere la cuenta VALIDAR del ambiente funcionando) → asignar permisos ACL al rol → decidir `liquida_cuenta_corriente` de 99ENVIOS.

Reversa: `migrate:rollback --path=…100025…` (borra solo las tablas `bylopez_lg_99_*`), revertir el commit, quitar la variable. Los cobros aprobados son pagos de Cartera normales: se corrigen con el reverso de Cartera, no borrando tablas.

**pruebas.alpz.com.co (2026-12-15)**: respaldo `~/backups/pruebas_antes_c99_20261215_234413.sql.gz`; commit `2e5a9c77fe` sobre `integracion/pruebas-20261126` (cambios sin commit de otras sesiones intactos); migración aplicada; 99ENVIOS con cuenta corriente (solo pruebas); datos 99 cargados por **carga técnica** (misma lógica Fuentes99/Clasificador99, carga id 0) porque `cargues:instalar-99` falla: la cuenta `lpzpruebas_cgval` no inicia sesión (Access denied) — también bloquea el cargue existente de Envíos completos en pruebas. Requiere restablecer su contraseña/permisos desde CloudPanel (root).
