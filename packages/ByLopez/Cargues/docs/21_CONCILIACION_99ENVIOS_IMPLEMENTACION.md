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
| F11 corrección financiera (2026-12-16) | Implementado y probado en local (§10); reversa segura probada (§11) |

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

**Regresión 2026-12-16 (después de §10):**
- Log27 17/17 (190 aserciones); Log26 + Log27 + C6 40/40.
- Logística completa: 291/299. Las 8 fallas son de Posventa (Log19/21/22) y su causa es `Log23PosventaConcurrenteTest` (grupo `concurrencia`): por diseño confirma 2 posventas (`pvc-…`) y pide una base descartable, pero `pest …/Logistica/tests` lo incluye. Sin esas 2 filas, Posventa da 34/34. Recomendación: correr la suite con `--exclude-group=concurrencia`.
- Ventas Asesor (Com03/04/05, Cupo C6, D10 ×2, Morosos ×2): 34/34.
- Cargues en instancia aislada nueva (puerto 3401): 177/182. Las 5 fallas de `ProductosCamisetasTest` se repiten igual SIN los cambios de esta rama (control con stash): dependen del catálogo de la base copiada.
- Capturas sintéticas 1366/390: 12, sin errores de consola ni desborde.

## 9. Instalación y reversa

Instalar (por ambiente): respaldo de BD → traer el commit → `php artisan migrate --force --path=packages/ByLopez/Logistica/src/Database/Migrations/2026_12_15_100025_create_bylopez_lg_99_conciliacion_tables.php` → `.env` `LOGISTICA_99_SUCURSAL=668099` → `php artisan optimize:clear` → `php artisan cargues:instalar-99` (requiere la cuenta VALIDAR del ambiente funcionando) → asignar permisos ACL al rol → decidir `liquida_cuenta_corriente` de 99ENVIOS.

Desde 2026-12-16 se agregan, después de la 100025, `--path` de `2026_12_16_100026_…` y de `2026_12_16_100027_…`. Reversa: ver §11 (la reversa ingenua por rollback está bloqueada si hay evidencia financiera).

**pruebas.alpz.com.co (2026-12-15)**: respaldo `~/backups/pruebas_antes_c99_20261215_234413.sql.gz`; commit `2e5a9c77fe` sobre `integracion/pruebas-20261126` (cambios sin commit de otras sesiones intactos); migración aplicada; 99ENVIOS con cuenta corriente (solo pruebas); datos 99 cargados por **carga técnica** (misma lógica Fuentes99/Clasificador99, carga id 0) porque `cargues:instalar-99` falla: la cuenta `lpzpruebas_cgval` no inicia sesión (Access denied) — también bloquea el cargue existente de Envíos completos en pruebas. Requiere restablecer su contraseña/permisos desde CloudPanel (root).

## 10. Corrección financiera (2026-12-16)

Migraciones aditivas `2026_12_16_100026_conciliacion_99_diferencias_vinculos_reversos` y `2026_12_16_100027_conciliaciones_movimiento_unico_con_reverso` (Logística). Servicios nuevos `Diferencias99Service` y `Vinculos99Service`; `Retiros99Service` reescrito; `Clasificador99`, `Panel99Service` y `ConciliacionCuenta` ajustados.

### 10.1 Los nueve conceptos (A–I) nunca se mezclan

Panel de la guía › «Cómo se compone el dinero». Cada valor sale de su propia fuente; ninguno se deduce del otro.

| | Concepto | Fuente |
|---|---|---|
| A | Valor comercial del pedido | recaudo esperado de la guía |
| B | Saldo del cliente (hoy) | Cartera (`saldosDePedidos`) |
| C | Recaudado al cliente por 99 | valor comercial de la Cartera 99 |
| D | Flete cobrado al cliente | C − recaudo esperado |
| E | Descuentos de 99 | C − F (y el servicio reportado por 99, aparte) |
| F | Neto acreditado | línea «preenvío pagado» del extracto, con centavos |
| G | Diferencia | F − aplicado al pedido; también lo justificado |
| H | Recibido en banco | efectivo de las distribuciones de retiros recibidos |
| I | Distribuido | efectivo + compensado conciliado al recaudo |

Además se muestra lo que sigue en custodia: recaudo − conciliado.

### 10.2 Reglas

- **Aprobar un cobro** baja el saldo del cliente por el importe aplicado (el saldo exigible, nunca más que lo cobrado por 99). Desde ese momento:
  - el cliente deja de aparecer como moroso por ese importe;
  - la factura queda pagada;
  - el dinero queda **en custodia de 99** (recaudo C6 en la cuenta 99ENVIOS);
  - la comisión sigue bloqueada (`recaudo_en_custodia`).
- **Cobro parcial** (99 cobró menos que el saldo): se aprueba solo de forma individual, con motivo, y por lo cobrado. El resto sigue siendo deuda del cliente.
- **Diferencias**:
  - Nunca se clasifican solas.
  - Sin justificar quedan identificadas como «diferencias sin justificar».
  - Justificar exige administrador, categoría (según el signo), motivo y evidencia opcional. Queda registrado el usuario y la fecha, y se crea un AJUSTE de la guía en la cuenta de 99 (clave `c99dif:<id>`).
  - Si el recaudo ya se liquidó, se compensa en el acto sin efectivo (ajuste + apertura de la liquidación, que suman 0).
  - Reversar una justificación crea un movimiento opuesto con `revierte_id`. Nada se borra.
- **Banco**: el ingreso bancario es SOLO lo recibido; nunca el importe del pedido. En BYL-387, el banco registra 89.834,22 y la diferencia de 165,78 queda pendiente del intermediario hasta justificarla; nunca se crea un ingreso de 90.000.
- **Distribución**:
  - Se eligen partidas abiertas: recaudos, restos o partidas reabiertas por un reverso.
  - Las diferencias justificadas de esas guías entran solas.
  - Opcionalmente se descuenta la comisión del retiro, como ajuste −comisión (`c99-retiro-comision:<id>`).
  - FIFO es solo una sugerencia.
  - Un pedido puede cubrirse con varios retiros (queda un «resto»), y un retiro puede cubrir varios pedidos.
  - El dinero recibido sin asignar queda «pendiente de distribuir».
- **Reverso de una distribución** (administrador, con motivo):
  - Se crean filas de conciliación negativas (`origen = reverso`) y una apertura `liquidacion:L:reverso:N:apertura` por el importe del pago.
  - La liquidación original no se toca.
  - Se bloquea si una distribución posterior usó su resto (`DISTRIBUCION_CON_POSTERIORES`): se reversa primero la última.
  - Después se puede redistribuir.
  - La recepción bancaria solo se reversa cuando no quedan distribuciones vivas.
- **Vínculo manual** de una guía sin pedido: exige motivo **y** evidencia, guarda historial (vincular/desvincular) y nunca es automático por teléfono. La guía destino no puede estar vinculada ni aprobada en otra fila.
- **Retiro rechazado o reintegrado**: no admite recepción ni distribución. Si 99 lo reintegra después de recibido, se reversa la recepción.
- **Comprobante duplicado** (mismo SHA): se rechaza.
- **Dos administradores**: las partidas ya liquidadas no se vuelven a distribuir (`PARTIDAS_NO_DISPONIBLES`), y las filas se bloquean con `lockForUpdate`.
- **Pago manual + 99**: un pago manual antes de proponer deja la fila `ya_cobrado`. Un pago manual entre la propuesta y la aprobación hace que la aprobación se niegue, sin crear recaudo.
- **Tolerancia** inicial $ 0 / 0 %, parametrizable con historial. La diferencia histórica de $ 351.063,99 sigue abierta.

### 10.3 Casos (datos sintéticos con los importes de los archivos reales)

| Caso | Antes | Después |
|---|---|---|
| BYL-387 (90.000; neto 89.834,22) | saldo 90.000; moroso; custodia 0 | aprobado: saldo 0, no moroso, custodia 90.000. Justificado −165,78 (flete/servicio de 99): custodia 89.834,22. Retiro recibido 89.834,22 y distribuido: custodia 0, conciliado 89.834,22 efectivo + 165,78 compensado, comisión libre, banco 89.834,22 |
| BYL-387 sin justificar | — | distribuido 89.834,22: custodia 165,78 a cargo de 99; comisión bloqueada (`recaudo_pendiente_de_conciliar`). Al justificar: compensa y libera |
| BYL-264 (+7.124,70) | saldo 43.000 | se aplica 43.000 (el pedido no sube). El excedente justificado como `flete_a_favor` entra al distribuir: conciliado 43.000, custodia 0 |
| BYL-291 (−22.765,45) | saldo 179.000 | cliente al día (saldo 0); 99 debe 22.765,45; comisión bloqueada; visible en «Dinero con diferencias» |
| BYL-385 (abono 127.000 + 100.000) | saldo 100.000 | aplica 100.000; el excedente acreditado (+39.733,82) queda identificado sin justificar |
| BYL-289 (−67,93; la entrega faltaba) | sin entrega → `sin_entrega`, no aprobable | con la entrega registrada: igual que BYL-387 (no tiene prueba propia; la cubren F01 y F02) |

### 10.4 Pruebas

`Log27Conciliacion99FinancieroTest`: 19 pruebas, 230 aserciones (F01–F19; F18–F19 en §12.4). Detalle en §8 y en el estado.

## 11. Reversa segura (probada en una copia aislada de dev, 2026-12-16)

Borrar tablas no es una reversa. Los cobros aprobados son pagos reales de Cartera, y las recepciones, distribuciones, justificaciones y vínculos son evidencia. Por eso:

1. **Funcional, sin tocar datos:**
   - quitar al rol los permisos `logistica.cuentas.conciliacion_99*`;
   - retirar las versiones de los tipos 99 en Cargues;
   - poner `liquida_cuenta_corriente = 0` en 99ENVIOS, para que los cobros nuevos no creen custodia.

   El código anterior convive con el esquema nuevo. Los cambios son aditivos, `es_reverso` es una columna generada y el nuevo único conserva «una fila normal por par».
2. **Corrección de un cobro concreto:** usar el reverso de la distribución, después el de la recepción, y por último la anulación del pago en Cartera (flujo normal de Cartera). Nunca un DELETE.
3. **Esquema** (solo si se decide quitar la funcionalidad):
   - Exportar primero las tablas `bylopez_lg_99_*` y las filas C6 relacionadas.
   - Ejecutar `migrate:rollback --path` de 100027, después 100026 y por último 100025.
   - Cada `down()` **se niega** si hay evidencia financiera:
     - 100027: reversos;
     - 100026: justificaciones, vínculos, reversos o comisiones de retiro;
     - 100025: cobros aprobados, recepciones, distribuciones o cortes.
   - Lo que solo vino de los archivos de 99 se puede volver a cargar.

**Prueba ejecutada** sobre la copia `lpz_c99_rb` de la base de dev (1.084 filas de cartera, 1.091 de extracto):
- rollback de 100027 y 100026 sin evidencia: OK;
- con un cobro aprobado simulado, 100025 se negó y las 9 tablas quedaron intactas;
- tras exportar (197 KB) y quitar el cobro simulado, 100025 se revirtió;
- el único y el CHECK de C6 volvieron a su forma original;
- la exportación restaurada en otra base dio 1.084 y 1.091 filas;
- la reinstalación de las tres migraciones dio OK.

`Log27` F17 comprueba que la 100026 se niega cuando hay una justificación.

## 12. Estabilización (2026-12-16, segunda jornada)

### 12.1 Decisiones de Camilo (2026-12-16)

| Tema | Decisión |
|---|---|
| Modelo | Cuenta corriente de 99 Envíos como intermediario responsable del recaudo: **aprobado** |
| Permisos | Al inicio, solo el administrador aprueba y gestiona (`logistica.cuentas.conciliacion_99.aprobar` solo al rol administrador) |
| Tolerancias automáticas | $ 0 y 0 % (parametrizables en `bylopez_lg_99_tolerancias`) |
| Diferencia histórica $ 351.063,99 | Sigue **abierta** |
| Guías sin pedido | Solo vínculo manual con evidencia |
| Comisiones | Sin cambios en sus reglas |

Ninguna de estas decisiones autoriza cambios en producción.

### 12.2 Cuenta de VALIDAR en pruebas: diagnóstico y script v2

**Diagnóstico (solo lectura, 2026-12-16):**
- El servidor de pruebas corre MariaDB 10.11.14 sobre Ubuntu 24.04 con CloudPanel.
- La aplicación entra como `lpzpruebasuser@%`, sin `GRANT OPTION`. Por eso ni la aplicación ni `instalar-99` pueden crear ni conceder la cuenta.
- VALIDAR conecta por `127.0.0.1` y el servidor la identifica como `@localhost` (`skip_name_resolve = 0`).
- No hay una cuenta anónima que tape a la de VALIDAR: la cuenta de la aplicación entra por la misma vía.
- El error 1045 es idéntico para «cuenta inexistente» y para «contraseña distinta». Solo root puede distinguirlos, con el modo `diagnosticar`.
- Las intermedias `bylopez_cgi_99_*` aún no existen: se crean al activar cada tipo. Por eso el script se ejecuta dos veces, antes y después de `instalar-99`.
- Referencia (producción, solo lectura): `lpzsaas_cgval@%` tiene exactamente el mínimo. Es decir, `SELECT, UPDATE` en las 5 intermedias, `SELECT` en las 4 tablas de guías y `EXECUTE` en los 5 procedimientos activos.

**Defectos del script v1, corregidos en el v2 (`docs/plantillas/conceder_validar_pruebas.sh`):**

| v1 | v2 |
|---|---|
| Se ejecutaba como root desde la carpeta del sitio, que el usuario web puede modificar | Exige una copia propiedad de root, no modificable por otros y fuera de `/home` |
| Base, usuario y procedimientos leídos del `.env` o de una tabla escribible por la aplicación, interpolados en SQL como root (un `.env` alterado podía redirigir los GRANT o hacer `ALTER USER root`) | Nombres fijos en el script. Del `.env` solo se lee la contraseña, validada con `^[A-Za-z0-9]{20,64}$`; si el `.env` apunta a otra base o cuenta, se detiene |
| Contraseña en la línea de comandos (`mysql -e`, visible en `ps`) | El SQL viaja por stdin y la clave por un archivo temporal 600 |
| Interpretaba la salida de `clpctl db:show:master-credentials`, cuyo formato la documentación oficial solo muestra como imagen | Usa el socket de root de MariaDB; si no entra, pide la clave maestra sin eco |
| Host `%` | Host `127.0.0.1`. Se probó que entra con y sin resolución de nombres |
| `EXECUTE` también a versiones retiradas | Solo a los 8 procedimientos activos, y solo si son `SQL SECURITY INVOKER` |
| Sin `REVOKE`: los permisos de más sobrevivían | `REVOKE ALL` + `GRANT`: el resultado es siempre idéntico |
| Sin modo de diagnóstico ni de reversa | `diagnosticar` (solo lectura), `aplicar`, `revertir` (`DROP USER` solo de esa cuenta) |

**Pruebas del v2** (MariaDB 10.4 aislada, puerto 3401, copia del script que solo cambia ruta, control de root y puerto):

| Escenario | Resultado |
|---|---|
| Cuenta inexistente | «NO EXISTE en ningún host», sin cambios |
| Aplicar | Permisos iguales a producción; las 3 intermedias 99 ausentes quedan como PENDIENTE; ingreso con la clave del `.env`: OK |
| Mínimo privilegio | Lee y actualiza la intermedia y ejecuta el procedimiento activo. Se le deniega: leer `customers`, escribir guías, `INSERT`, la versión retirada y la base `mysql` |
| Repetir aplicar | Mismos permisos (huella idéntica) |
| Clave distinta | «existe pero la contraseña no coincide»; aplicar la alinea |
| `GRANT ALL` previo | Desaparece al aplicar (de 1 línea `ALL PRIVILEGES` a 0) |
| Intermedias 99 creadas | Aplicar concede las 3 |
| `.env` alterado (otra base, `root`, clave con comillas) | DETENIDO en los tres casos |
| Procedimiento DEFINER | DETENIDO, sin cambiar ningún permiso |
| Ejecutado desde `/home` | DETENIDO |
| Revertir | Cuenta eliminada; las demás cuentas, 5 antes y 5 después |
| Clave en el script | 0 apariciones |

**Sin probar:** los controles de dueño root y de archivo modificable por otros (Windows no los reproduce), y la ejecución en el servidor real.

**Alternativa sin script** (SQL directo como root), equivalente al modo `aplicar`. La clave se copia del `.env` y no queda en el historial (`MYSQL_HISTFILE=/dev/null`):

```sql
CREATE USER IF NOT EXISTS 'lpzpruebas_cgval'@'127.0.0.1' IDENTIFIED BY '<clave del .env>';
ALTER USER 'lpzpruebas_cgval'@'127.0.0.1' IDENTIFIED BY '<clave del .env>';
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_prueba_e1` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_envios_completos` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_clientes_historicos` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_productos_camisetas` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_inventario_conteo` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT ON `lpzpruebas`.`bylopez_lg_guias` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT ON `lpzpruebas`.`bylopez_lg_guia_estados_proveedor` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT ON `lpzpruebas`.`bylopez_lg_guia_estado_proveedor_eventos` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT ON `lpzpruebas`.`bylopez_lg_proveedor_transportadoras` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_prueba_e1` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_envios_completos_v3` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_clientes_historicos_v2` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_productos_camisetas_v1` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_inventario_conteo_v1` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_99_cartera_v1` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_99_extracto_v1` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT EXECUTE ON PROCEDURE `lpzpruebas`.`sp_cg_99_retiros_v1` TO 'lpzpruebas_cgval'@'127.0.0.1';
-- Después de cargues:instalar-99 (crea las intermedias 99):
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_99_cartera` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_99_extracto` TO 'lpzpruebas_cgval'@'127.0.0.1';
GRANT SELECT, UPDATE ON `lpzpruebas`.`bylopez_cgi_99_retiros` TO 'lpzpruebas_cgval'@'127.0.0.1';
-- Reversa: DROP USER 'lpzpruebas_cgval'@'127.0.0.1';
```

### 12.3 Concurrencia real (`Log28Conciliacion99ConcurrenteTest`, grupo `concurrencia`)

En cada caso corren dos procesos PHP independientes, cada uno con su conexión y su transacción, liberados a la vez por un archivo-barrera. Como confirman datos, solo corren en una base descartable declarada: `PRUEBAS_CONCURRENCIA_DB=<base>`. Sin esa variable se omiten con el motivo.

| Caso | Resultado (5 rondas, 6/6 en cada una) |
|---|---|
| K01 Dos administradores aprueban la misma propuesta | Un cobro y un recaudo; el otro recibe `PROPUESTA_YA_APROBADA`; el pedido queda aplicado en 90.000, no 180.000 |
| K02 Dos administradores distribuyen el mismo retiro y la misma partida | Una distribución viva; el otro recibe `EXCEDE_RECIBIDO`; la custodia baja una sola vez |
| K03 Reverso de recepción a la vez que una distribución | Gana uno: la distribución 1 vez, el reverso 4 veces. Nunca queda distribuido un retiro sin recepción |
| K04 Reverso de una distribución a la vez que otro retiro distribuye la misma partida | La partida nunca queda cubierta dos veces. En las 5 rondas la segunda distribución llegó antes del reverso (`PARTIDAS_NO_DISPONIBLES`): solo se vio ese orden |
| K05 Cobro manual a la vez que la aprobación de 99 | El pedido nunca queda cubierto dos veces. En las 5 rondas ganó el manual; 99 recibe `COBRO_RECHAZADO_CARTERA`. Solo se vio ese orden |
| K06 Mismo archivo aplicado a la vez por dos cargas | Sin duplicados: cada fila «aplicada» en una carga y «sin cambio» en la otra |

**Corregido gracias a estas pruebas:**
1. **K06.** Las dos cargas bloqueaban el mismo hueco del índice único y MariaDB abortaba una por interbloqueo. La fila quedaba rechazada con «Error de base de datos», aunque no había nada que corregir. Ahora cada fila corre en `Fuentes99::enTransaccionDeFila`, con 3 intentos, y la extensión del cargue usa ese mismo método.
2. **K05.** El rechazo de Cartera llegaba como `cobro_rechazado`, un texto técnico. Ahora llega como `COBRO_RECHAZADO_CARTERA`, con un mensaje claro y sin registrar nada.
3. **Log27 F12** era un falso positivo: el «segundo administrador» tenía otro rol y la prueba pasaba por `SOLO_ADMINISTRADOR`. Ahora usa el mismo rol (`c99_otro_admin`), y las 14 aserciones de rechazo de Log27 fijan el código exacto.

### 12.4 ¿De quién es un faltante? ¿Qué es un excedente?

La evidencia del importe recaudado es el **valor cobrado** (valor comercial) que el propio archivo de 99 reporta por la guía.

| Situación | Regla | Efecto |
|---|---|---|
| 99 cobró **menos** de lo que debe el cliente (`cobrado < exigible`) | `cobro_insuficiente`: solo individual, con motivo, y solo por lo cobrado | El resto sigue como deuda **del cliente** (Cartera y Morosos). No pasa a 99 |
| 99 cobró **todo** pero acreditó menos (BYL-291) | `conciliable_con_diferencia`: solo individual, con motivo | El cliente queda al día por esa evidencia. La diferencia queda **por justificar**: no se da por dinero que 99 tenga ni por pérdida, y la comisión sigue bloqueada |
| 99 **no informa** cuánto cobró | No aprobable (`PROPUESTA_NO_APROBABLE`) | Nada se mueve; el cliente sigue debiendo todo |
| 99 acreditó **de más** (BYL-264, BYL-385) | Se aplica solo lo exigible | El excedente no es ingreso del pedido, ni saldo a favor del cliente, ni base de comisión. Queda identificado hasta justificarse y viaja a la cuenta de 99 como partida de diferencia |

En BYL-291, 99 cobró 191.966 al cliente: el pedido (179.000) más 12.966 de flete. Descontó un servicio de 35.731,45, que supera ese flete en 22.765,45. Normalmente es un costo, no una deuda. Por eso:
- el indicador «En custodia de 99» ahora muestra aparte «de ello X sin acreditar por 99» (diferencias negativas sin justificar);
- la diferencia sale de ese renglón al justificarla, por ejemplo con `flete_descontado_99`.

`Log27` F18 cubre los tres orígenes del faltante y F19 los excedentes de 264 y 385. Este último incluye la base de comisión: las líneas de comisión del pedido quedan idénticas.

### 12.5 Regresión

**Pruebas de 99:**
- `Log27`: 19/19 (230 aserciones).
- `Log28`: 6/6 en 5 rondas.

**Cargues** (instancia aislada, tras el cambio de la extensión): 177/182. Las 5 fallas son de `ProductosCamisetasTest` y su causa quedó demostrada:
- La base copiada tiene las tallas `M` y `L` duplicadas en el atributo `size` (ids 102699 y 102700). Pertenecen a productos `RCC5-…` que otra prueba dejó confirmados.
- Con esas dos opciones renombradas temporalmente, `ProductosCamisetasTest` da 10/10. Después se revirtió.
- No es de 99 y no se corrigió aquí. La corrección corresponde a la prueba que dejó los datos, o bien a `ProductosCamisetasTest`, que debería crear sus propias tallas.

**Posventa (8 fallas de la suite completa):**
- Causa: 8 aserciones contaban toda la tabla `bylopez_lg_posventas` y suponían que estaba vacía. `Log23` (concurrencia, sin transacción) deja 2 posventas confirmadas.
- Corrección: las aserciones cuentan solo las posventas del cliente de cada prueba. Además, `Log23` y `Log28` se omiten, con su motivo, salvo en una base descartable declarada.
- No se excluyen grupos en silencio.

### 12.6 Archivos de ejemplo y escenarios en pruebas

`php artisan cargues:c99-archivos-prueba --pedidos=A,B,C,D [--salida=…]` genera los 4 archivos sintéticos: envíos completos, cartera completa, extracto y retiros.
- Parte de cuatro pedidos despachados con guía de 99 y contra entrega.
- Casos: A como BYL-387 (−165,78), B como BYL-291 (−22.765,45), C como BYL-264 (+7.124,70) y D cobro parcial (−20.000 del cliente). Agrega una guía E sin pedido, un retiro «pagado» por la suma acreditada y uno «Rechazado».
- Solo lee la base y no se ejecuta en producción.
- Se probó contra una base local; los importes cuadran al centavo.

Los pedidos de escenario en pruebas **no se crearon todavía**. Dependen de que VALIDAR funcione, porque la entrega llega con el cargue de Envíos completos, y conviene crearlos por el flujo real («Nueva venta» y despacho con guía de 99).
