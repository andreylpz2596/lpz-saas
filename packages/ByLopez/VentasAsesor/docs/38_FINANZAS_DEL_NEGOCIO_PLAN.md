# 38 — Finanzas del negocio: entra, sale, sobra, pierdo (PLAN)

Fecha: 2026-12-29. Pedido de Camilo, con una captura de las cuatro preguntas que todo dueño debe poder responder:

1. ¿Cuánto entra?
2. ¿Cuánto sale?
3. ¿Cuánto me sobra cada mes?
4. ¿Cuánto pierdo cada mes?

Y dos huecos concretos:

- **Asesoras:** saber si cada una tiene un **básico** (sueldo fijo), solo **comisión** o una mezcla, y restar ese costo **antes** de
  decir cuánto le queda a la empresa.
- **Gastos de operación:** arriendo, servicios, pérdidas, etc. **no se están teniendo en cuenta**.

Estado (2026-12-30): **F1 + F2 + F3 + F4 implementadas** en la rama `feat/finanzas-ceo` (sobre producción `2bd4160c92`),
**sin desplegar** (ni pruebas ni producción). Camilo pidió que **todo sea configurable** desde pantallas y que el control
arranque en **enero de 2027**. Lo implementado está en el §11; las secciones 1–10 son el plan original (auditoría y diseño).

---

## 1. Lo que ya existe (investigaciones, auditorías e implementaciones previas)

| Doc. | Qué dejó | Estado |
|---|---|---|
| 19 — Control de costos y rentabilidad | Costo estándar congelado por venta (COM-01). §7 **«Radar»**: el esquema completo de utilidad real (ventas − costo − comisiones − logística − devoluciones − **gastos generales** = utilidad; y **caja** = entradas − salidas). | Radar **documentado, nunca construido** |
| 22 — Precio mínimo, rentabilidad y comisiones | Vocabulario único: utilidad bruta ≠ contribución ≠ utilidad neta. Tabla de costos: «Arriendo, nómina, servicios, plataformas → **No existe** módulo de gastos»; «egresos: **no existen**». | Diagnóstico vigente |
| 23 — Implementación R1–R4 | Acuerdos de comisión por asesora (porcentaje + umbral mensual), **costos directos configurables** (empaque, pasarela, etc.), panel mensual R4. El panel dice «gastos generales: incompleto, nunca 0». | En producción, **sin configurar** |
| 29 / 31 — Comisiones | Avance, cuenta de la asesora, comprobantes, período por asesora (día de ingreso). | En producción |
| CUENTAS_TRANSPORTADORAS / C6 | Libro por transportadora, liquidaciones con **diferencia** (faltantes), costo asumido de fletes y devoluciones. | En producción, **sin liquidaciones** |
| C5 / Defectuosas | Inventario no vendible (prendas dañadas). | En producción, sin registros |
| Cartera de prestadores (CorteConfeccion) | Pagos a cortadores y talleres (egresos reales de producción). | Casi sin uso (1 orden de corte) |
| Sin cobro domiciliario (2026-12-23) | 9 pedidos entregados sin cobro ≈ $ 1.013.500. | En pruebas, **prod NO** |
| 37 — Tableros gerenciales | Ganancia neta **de las ventas** (facturación − costo − comisión − asumido). En pantalla: «No incluye gastos fijos». | En producción 2026-12-26 |

**Conclusión:** la mitad «de ventas» está resuelta y validada peso a peso. Lo que falta no es de cálculo sino de **datos que nunca
se registran**: sueldos, gastos fijos, salidas de dinero y pérdidas.

## 2. Validación contra producción (solo lectura, 2026-12-29)

| Punto | Hallazgo | Consecuencia |
|---|---|---|
| Asesoras activas | 2 | — |
| Acuerdos de comisión activos | **0** | La comisión de las asesoras sale **$ 0** en todos los tableros. Hoy la «ganancia neta» está **inflada** por lo que se les paga. |
| Básico / sueldo de asesoras | **No existe en el sistema** (la tabla de asesoras solo tiene nombre, teléfono, fecha de ingreso) | Imposible restar el sueldo fijo |
| Costos directos (empaque, bolsa, pasarela/datáfono) | **0 configurados** (la pantalla existe) | Cada camiseta parece costar solo la prenda |
| Transporte asumido | 13 movimientos, $ 146.000 | Ya se resta |
| Liquidaciones de transportadoras | **0** | Los faltantes de recaudo contra entrega no se ven |
| Prendas defectuosas / ajustes de deuda | 0 / 0 | Sin pérdidas registradas (no significa que no existan) |
| Pagos a cortadores y talleres | 0 | La producción se paga por fuera del sistema |
| Grupo de precio guardado por pedido | 594 de 595 pedidos | Se puede mejorar «ganancia por grupo» (hoy usa el grupo actual del cliente) |
| Descuentos | $ 0 | — |

Diciembre (1–24) en el tablero: facturación $ 66.592.300, ganancia neta de ventas $ 20.442.800 (30,7 %). **Esa cifra todavía no
descuenta** comisión, sueldos, arriendo, servicios ni pérdidas.

---

## 3. Las cuatro preguntas, definidas una sola vez

Dos miradas distintas que **nunca** se mezclan en una misma cifra (regla ya vigente del Doc. 22):

- **Resultado (¿gané o perdí?)**: se reconoce en el mes de la venta o del gasto.
- **Caja (¿cuánta plata entró y salió?)**: se reconoce el día que el dinero se mueve.

Ejemplo de por qué no se mezclan: comprar 1.000 camisetas a un taller **saca** plata hoy (caja), pero solo es costo cuando se
venden (resultado). Sumarlas en el mismo número cuenta el costo dos veces.

| Pregunta | Mirada | Fórmula | Fuente |
|---|---|---|---|
| **¿Cuánto entra?** | Caja | Pagos confirmados de clientes + neto liquidado por transportadoras + otros ingresos registrados | Existe (pagos, liquidaciones) + **nuevo**: otros ingresos |
| | Resultado | Facturación de prendas + envío cobrado | Existe |
| **¿Cuánto sale?** | Caja | Egresos pagados: sueldos, comisiones pagadas, arriendo, servicios, proveedores/talleres, transporte, publicidad, impuestos… | **Nuevo**: registro de egresos |
| | Resultado | Costo de prendas vendidas + comisiones + costo de asesoras + costos directos + transporte asumido + gastos fijos del mes | Existe parcial + **nuevo** |
| **¿Cuánto me sobra?** | Resultado | Entra − sale (resultado) = **utilidad del mes** | Derivado |
| | Caja | Entra − sale (caja) = **flujo de caja del mes** | Derivado |
| **¿Cuánto pierdo?** | Resultado | Suma de las **fugas** (§6), cada una con su fuente | Existe parcial + **nuevo** |

La utilidad del mes, en cascada (lo que verá el CEO):

```
Facturación de prendas                          $ 66.592.300
 − Costo de las prendas                         − 46.087.500
 = Ganancia bruta                                 20.504.800
 − Comisiones de asesoras                       −          ?   ← hoy $ 0 (sin acuerdos)
 − Básico + carga prestacional de asesoras      −          ?   ← NUEVO
 − Empaque, bolsa, datáfono (costos directos)   −          ?   ← existe, sin configurar
 − Transporte y devoluciones asumidos           −     62.000
 = Lo que dejan las ventas (contribución)                  ?
 − Gastos fijos (arriendo, servicios, nómina
   administrativa, plataformas, publicidad)     −          ?   ← NUEVO
 − Pérdidas del mes                             −          ?   ← NUEVO (parte existe)
 = UTILIDAD REAL DEL MES                                   ?
```

---

## 4. Asesoras: básico, comisión o mixto

### 4.1 Lo que pide el negocio
Antes de decir cuánto le queda a la empresa hay que restar **todo** lo que cuesta cada asesora, no solo la comisión.

### 4.2 Propuesta: «Esquema de pago» por asesora, con vigencias
Nueva configuración en «Comisiones › Asesoras» (misma pantalla donde ya vive el acuerdo de comisión):

| Campo | Ejemplo | Nota |
|---|---|---|
| Esquema | Solo comisión · Básico + comisión · Solo básico | Obligatorio |
| Básico mensual | $ 1.500.000 | Si el esquema lo tiene |
| Auxilio de transporte | $ 200.000 | Opcional |
| Carga prestacional (%) | 0 % (prestación de servicios) o el % que indique el contador (contrato laboral: salud, pensión, ARL, caja, cesantías, prima, vacaciones) | **El contador confirma el valor**; el sistema no lo inventa |
| Otros fijos | Bonos fijos, plan de celular | Opcional |
| Vigente desde / hasta | 2027-01-01 | Versionado como los acuerdos: un cambio nunca reescribe meses pasados |

La comisión sigue en el **acuerdo de comisión** que ya existe (porcentaje + umbral mensual, Doc. 23). No se duplica.

### 4.3 Costo de asesora en el mes
`costo asesora = básico × días activos del mes / días del mes + auxilio + (básico × carga %) + otros fijos + comisión del mes`

El básico se prorratea si entró o salió a mitad de mes (ya existe la fecha de ingreso).

### 4.4 Lo que verá el CEO por asesora
| Asesora | Vendió | Ganancia bruta que generó | Comisión | Básico + carga | **Lo que deja a la empresa** | Costo por camiseta |
|---|---|---|---|---|---|---|

Esto responde «¿esta asesora me deja plata?» y «¿me conviene básico o solo comisión?» con números.

### 4.5 Ojo con el canal
Las ventas del autoservicio (cliente frecuente) no tienen asesora: no llevan comisión, pero sí cargan gastos fijos. Se muestran
aparte para no culpar a ninguna asesora.

---

## 5. Gastos de operación (arriendo, servicios y demás)

### 5.1 Módulo «Gastos» (nuevo, en Administración, solo administrador autorizado)

Cada gasto guarda: fecha de pago, **mes al que corresponde**, categoría, descripción, valor, medio de pago, estado (pendiente /
pagado), soporte (foto de la factura, reutilizando el lector de comprobantes), quién lo registró. **No se borra**: se anula con
motivo (trazabilidad, igual que pagos).

Categorías iniciales (editables):

| Grupo | Categorías |
|---|---|
| Fijos | Arriendo · Servicios públicos (luz, agua, gas) · Internet y telefonía · Nómina administrativa (no asesoras) · Contador · Plataformas y software (hosting, dominios, WhatsApp, apps) · Cuotas de crédito |
| Variables | Publicidad (Meta, TikTok) · Empaques y bolsas (si no se configuran como costo directo) · Mensajería y transporte no ligado a pedidos · Comisiones bancarias y datáfono · Mantenimiento · Papelería |
| Impuestos | IVA, retenciones, ICA, renta (por mes al que corresponden) |
| Compras de inventario | Pago a proveedor de tela, cortador, taller, compra de prendas terminadas → **solo caja**, nunca resultado (ya están dentro del costo de la prenda) |
| Retiros del dueño | Plata que saca el dueño → **solo caja**, no es gasto |

### 5.2 Gastos fijos recurrentes
Plantilla «gastos fijos del mes» (arriendo, internet, contador…). El primer día del mes el sistema los propone como
**pendientes**; el administrador confirma valor y fecha al pagarlos. Si un mes no se confirma, el tablero avisa «faltan gastos
por registrar» en vez de mostrar una utilidad falsa.

### 5.3 Reparto por camiseta (solo análisis)
`gasto fijo por camiseta = gastos fijos del mes / camisetas vendidas del mes`. Se muestra como referencia (Doc. 22 opción C):
**nunca** bloquea precios.

### 5.4 Punto de equilibrio
`camisetas mínimas del mes = gastos fijos del mes / contribución promedio por camiseta`. Ejemplo de lectura en pantalla:
«Necesitas vender 2.950 camisetas al mes para no perder. Llevas 1.870 (63 %)».

---

## 6. ¿Cuánto pierdo? — las fugas, una por una

| # | Fuga | Fuente | Estado | Cómo se valora |
|---|---|---|---|---|
| P1 | Transporte y devoluciones asumidos por ByLopez | Cuentas de transportadora | **Existe** ($ 146.000 a la fecha) | Importe registrado |
| P2 | Faltantes al liquidar transportadoras (recaudó y no pagó todo) | Liquidaciones (`diferencia`) | Existe, **0 liquidaciones** | Diferencia de cada liquidación |
| P3 | Pedidos entregados sin cobro de domiciliarios | Aviso «sin cobro» (2026-12-23) | **En pruebas, no en prod** | Saldo del pedido entregado sin cobro |
| P4 | Prendas defectuosas / no vendibles | Unidades defectuosas (C5) | Existe, 0 registros | Unidades × costo estándar |
| P5 | Faltantes de inventario en conteos (contado < sistema) | Ajustes de inventario | Existe el ajuste; **no se valora** | Unidades faltantes × costo estándar |
| P6 | Cartera que ya no se va a cobrar | Cartera (antigüedad > 90 días) | Riesgo visible; **castigo no existe** | Solo al **castigar** (decisión del dueño, con motivo); antes es «en riesgo», no pérdida |
| P7 | Ventas por debajo del precio mínimo / descuentos | Evaluaciones de rentabilidad | Existe | Diferencia contra el mínimo |
| P8 | Posventa: envíos de cambio, reembolsos | Posventa | Existe (6 casos) | Costo asumido del cambio |
| P9 | Otras pérdidas (robo, daño, multas) | Módulo Gastos, categoría «Pérdidas» | **Nuevo** | Valor registrado con soporte |

El CEO ve un solo número «Pierdo este mes: $ X» con el detalle por fuga y un enlace a cada caso.

---

## 7. Cómo lo verá el CEO (tercer tablero «Finanzas del mes»)

```
┌──────────────────────────────────────────────────────────────────────┐
│ Finanzas · Diciembre 2026                         [mes ▾] [comparar] │
├───────────────┬───────────────┬───────────────┬──────────────────────┤
│ ¿CUÁNTO ENTRA?│ ¿CUÁNTO SALE? │ ¿CUÁNTO SOBRA?│ ¿CUÁNTO PIERDO?      │
│ $ 66,6 M      │ $ 58,1 M      │ $ 8,5 M  12 % │ $ 1,2 M              │
│ cobrado 61,2 M│ fijos 9,8 M   │ ▲ vs nov      │ 3 fugas activas      │
├───────────────┴───────────────┴───────────────┴──────────────────────┤
│ De la facturación a la utilidad real (cascada §3)                    │
├──────────────────────────────────┬───────────────────────────────────┤
│ ¿A dónde se va la plata?         │ Punto de equilibrio               │
│ prendas 79 % · asesoras 8 % ·    │ 2.950 camisetas · llevas 63 %     │
│ arriendo 4 % · servicios 1 % ... │ ▓▓▓▓▓▓▓▓▓▓▓▓░░░░░░░               │
├──────────────────────────────────┼───────────────────────────────────┤
│ Asesoras: lo que deja cada una   │ Fugas del mes (P1–P9)             │
├──────────────────────────────────┴───────────────────────────────────┤
│ Caja: entró · salió · quedó   |  ⚠ faltan 2 gastos fijos por pagar   │
└──────────────────────────────────────────────────────────────────────┘
```

(Cifras del dibujo ilustrativas.) Reglas: cada cifra dice su fuente; lo que no está registrado aparece como «sin registrar», nunca
como $ 0; «Sobra» solo se llama **utilidad real** cuando los gastos fijos del mes están confirmados.

El Tablero gerencial actual cambia «Ganancia neta» por **«Lo que dejan las ventas»** y enlaza a Finanzas para la utilidad real.

---

## 8. Plan de trabajo por fases

| Fase | Qué | Código | Resultado para el CEO |
|---|---|---|---|
| **F0** | **Configurar lo que ya existe** (sin código): acuerdo de comisión de las 2 asesoras; costos directos (bolsa, empaque, datáfono); hacer la primera liquidación de cada transportadora; subir a prod el aviso «sin cobro» (P3, ya validado en pruebas). | No | Comisión y costos por camiseta dejan de salir en $ 0 en los tableros actuales |
| **F1** | Esquema de pago de asesoras (§4): tabla versionada + pantalla + cálculo del costo mensual por asesora. | Sí (1 migración) | «Lo que deja cada asesora» |
| **F2** | Módulo Gastos (§5): categorías, registro con soporte, anulación con motivo, plantilla de fijos del mes, compras de inventario y retiros solo en caja. | Sí (2–3 migraciones) | Arriendo, servicios, nómina dentro de las cifras |
| **F3** | Pérdidas (§6): servicio que junta P1–P9; valorar defectuosas y faltantes al costo; categoría «Pérdidas»; castigo de cartera solo si Camilo lo aprueba (D-F5). | Sí | «¿Cuánto pierdo?» con detalle |
| **F4** | Tablero «Finanzas del mes» (§7) + cambio de nombre en el Tablero gerencial + grupo de cliente del pedido (snapshot) en «ganancia por grupo». | Sí (sin migraciones) | Las 4 preguntas en una pantalla |
| **F5** | Cierre de mes: el administrador «cierra» el mes cuando todo está registrado; se congela la foto del mes y se exporta (Excel/PDF para el contador). | Sí | Comparar meses sin que cambien las cifras |

Cada fase sigue el flujo de siempre: auditoría → implementación aislada en `packages/ByLopez/` (sin tocar Webkul) → Pest en base
exclusiva → prueba visual → pruebas.alpz → OK de Camilo → producción con respaldo → develop.

Orden recomendado: **F0 ya** (es configuración), luego F1 + F2 juntas (son la base), F3, F4, F5.

### 8.1 Pruebas que deben existir
- Asesora con básico que entra el día 15: paga medio básico; cambio de básico en marzo no altera febrero.
- Solo comisión: costo = comisión; sin acuerdo: aviso «sin acuerdo», nunca $ 0 silencioso.
- Compra a taller: sale en caja, **no** en resultado (no se cuenta dos veces con el costo de la prenda).
- Retiro del dueño: sale en caja, no es gasto.
- Gasto anulado: desaparece de las cifras y queda en la bitácora.
- Mes sin gastos fijos confirmados: «utilidad real» no se muestra; aparece el aviso.
- Punto de equilibrio con contribución ≤ 0: mensaje «con estos precios no hay equilibrio», sin división por cero.
- Permisos: solo el administrador autorizado ve sueldos, gastos y Finanzas (403 a cualquier otro, también a otro rol `all`).

---

## 9. Decisiones para Camilo (con recomendación)

| # | Decisión | Recomendación | Estado (2026-12-30) |
|---|---|---|---|
| D-F1 | ¿Qué esquema tiene cada asesora hoy (básico, comisión, %)? | Dato de Camilo; se carga en F0/F1 | **Configurable**: Camilo lo carga en la ficha de cada asesora («Pago a la asesora») |
| D-F2 | ¿Contrato laboral o prestación de servicios? (define la carga prestacional) | Preguntar al contador el % exacto | **Configurable**: «Carga prestacional (%)» por asesora; el % lo da el contador |
| D-F3 | Lista de gastos fijos mensuales y su valor aproximado | Camilo la dicta una vez; queda como plantilla | **Configurable**: Finanzas › Configuración › Gastos fijos |
| D-F4 | ¿Desde qué mes arranca el registro de gastos? | 2027-01 (enero completo) | **Decidido por Camilo: enero de 2027** (`VENTASASESOR_FINANZAS_INICIO`, por defecto `2027-01`) |
| D-F5 | ¿Cuándo una deuda se da por perdida (castigo)? | Solo manual, con motivo, más de 90 días y sin pagos; reversible si el cliente paga | **Abierta**: no hay castigo automático; hoy se registra a mano como pérdida «Dinero no recuperado» y la cartera de más de 60 días se muestra como riesgo |
| D-F6 | ¿Quién registra gastos? | Solo el administrador autorizado (sueldos y gastos son información sensible) | **Implementado así** (también en el backend) |
| D-F7 | ¿Los empaques van como costo por camiseta o como gasto del mes? | Costo directo por camiseta (ya existe la pantalla) | **Abierta**: existe la categoría «Empaques» para lo que no esté como costo directo; no registrar los dos |

---

## 10. Riesgos

- **Contar dos veces el costo de producción** si los pagos a talleres se restan como gasto además del costo estándar. Mitigado:
  compras de inventario solo en caja (§5.1).
- **El costo estándar no es el costo real completo** (Doc. 19/22): si la tela, el corte o la confección suben, la ganancia bruta
  queda sobreestimada hasta que se actualicen los costos.
- **Datos incompletos dan falsa tranquilidad**: por eso «sin registrar» en vez de $ 0 y el cierre de mes (F5).
- **Sueldos visibles**: acceso restringido y sin exponerlos en tableros de asesoras.
- La comisión estimada con acuerdos configurados agrega tiempo de carga al tablero (Doc. 37 §7); si pasa de 3 s se guarda por
  mes.

---

## 11. Implementado (2026-12-30) — todo configurable, control desde enero de 2027

Rama `feat/finanzas-ceo` (worktree `lpz-envio-prod`, sobre producción `2bd4160c92`). **Sin desplegar.** Solo paquete
`ByLopez/VentasAsesor`; Webkul sin cambios.

### 11.1 Dónde está cada cosa

| Pantalla | Ruta | Para qué |
|---|---|---|
| Administración › **Finanzas del mes** | `admin/ventas-asesor/finanzas?mes=AAAA-MM` | Las 4 preguntas, la cascada «de lo que entra a lo que sobra», a dónde se va cada $ 100, punto de equilibrio, lo que deja cada asesora, pérdidas y riesgos, caja del mes |
| Administración › **Gastos** | `admin/ventas-asesor/finanzas/gastos?mes=AAAA-MM` | Gastos fijos del mes (registrar, marcar pagado, no aplica, anular), otros gastos, pérdidas y compras, uso del presupuesto por categoría, anulados |
| Finanzas › **Configuración** | `admin/ventas-asesor/finanzas/configuracion` | Paso 1-2-3; resumen del pago de cada asesora (con su comisión); plantillas de gastos fijos; categorías (tipo, presupuesto, activa) |
| Ventas Asesor › Asesores › ficha › **Pago a la asesora** | `admin/ventas-asesor/asesores?asesor=ID&pago_mes=AAAA-MM#pago` | Cómo se le paga (esquema e historial), cuenta del mes (se le debe, pagado, saldo, cuánto cuesta, cuánto deja), pagos con comprobante |

Acceso: **solo el administrador autorizado** (rol `credito.rol_administrador_id`, tipo `all`), comprobado en el controlador y en
cada servicio; otro rol `all` recibe 403. Las rutas se agregaron a claves ACL existentes (`ventas_asesor.rentabilidad.view` /
`.configurar`), sin claves nuevas.

### 11.2 Datos (migración `2026_12_30_000001_create_bylopez_va_finanzas_tables`)

- `bylopez_va_asesor_esquemas_pago`: versiones por asesora (tipo, básico, auxilio, carga %, otros pagos fijos, frecuencia,
  vigente desde/hasta, activo, motivo, quién). Nunca se borra: una corrección **reemplaza** desde su fecha y deja historial.
- `bylopez_va_asesor_abonos`: pagos a la asesora (fecha, mes al que corresponde, concepto, valor, medio, referencia, comprobante,
  nota). Idempotentes por formulario; se **anulan con motivo**, no se borran.
- `bylopez_va_fin_categorias`: 32 categorías sembradas (fijo, personal, variable, financiero, impuestos, pérdida, inventario,
  inversión, retiro), editables y desactivables; presupuesto mensual opcional.
- `bylopez_va_fin_gastos_fijos`: plantillas (categoría, valor estimado, día de pago, cada 1/2/3/6/12 meses, desde/hasta).
- `bylopez_va_fin_gastos`: gastos del mes (pagado o por pagar), con soporte, anulación con motivo y `clave_fijo` única para que un
  gasto fijo no se registre dos veces en el mismo mes.

### 11.3 Reglas que quedaron en código

- **Esquema de pago**: solo comisión, básico + comisión, solo básico o sin pago. Rige desde el 1.º del mes en curso o después
  (máximo un año adelante); motivo obligatorio. El básico, el auxilio y los otros pagos fijos se **prorratean por días**; la carga
  prestacional es % del básico y es costo de la empresa (no se le paga a la asesora).
- **Comisión**: una sola fuente, el acuerdo de «Comisiones». Nunca retroactiva: si la fecha ya pasó, rige desde hoy. Si ya hay
  un cambio de comisión programado **después**, se rechaza con la fecha exacta («programa este pago desde esa fecha o
  después»); si el programado empieza **en la misma fecha** y aún no rige, se cancela y se reprograma.
- **Pagos a la asesora**: todos abonan a lo que se le debe, **menos el bono** (`CONCEPTOS_EXTRA`): es plata extra, suma a lo que
  se le debe y a lo que cuesta (línea «Bonos de asesoras» y fijos del punto de equilibrio). Las comisiones pagadas por
  Liquidaciones se suman solas.
- **Gastos fijos sin registrar** cuentan por su valor estimado y la utilidad sale **«estimada»** (también si hay asesoras sin
  configurar o el mes está en curso). «No aplica» con motivo los saca del mes.
- **Una pérdida sin pagar** (robo, daño, dinero no recuperado) resta de la utilidad pero **no** es deuda «por pagar»; se marca
  pagada solo si salió plata (una multa).
- **Gastos del mes** = pagado + por pagar + estimado + pérdidas sin pagar (solo tipos de resultado). Las compras de tela,
  talleres y mercancía, los equipos, el abono a capital y el retiro del dueño son **solo caja**: no restan de la utilidad (el
  costo de la camiseta ya está en «costo de las camisetas vendidas»).
- **Entra** = ventas del mes (mismas reglas del Tablero gerencial: pedidos válidos, hora de Bogotá) + envíos cobrados.
  **Sale** = costo congelado + comisión + básico y fijos + carga + bonos + transporte asumido + gastos fijo, personal, variable,
  financiero e impuestos. **Pierdo** = devoluciones asumidas + defectuosas dadas por perdidas (al costo) + pérdidas
  registradas. **Sobra** = Entra − Sale − Pierdo.
- **Caja** (por la fecha en que se movió la plata) = recaudado − (pagos a asesoras + liquidaciones + gastos pagados, incluidos
  los de solo caja). Se muestra aparte de la utilidad; nunca se mezclan.
- **Punto de equilibrio** = fijos (básico, carga y bonos de asesoras + gastos fijos y de personal) ÷ % que queda de cada venta
  después de costo, comisión, transporte, variables, financieros e impuestos. Estados: ok, sin fijos, sin margen, sin ventas.
- Los meses **antes de enero de 2027** se ven pero no reciben registros; se registra hasta dos meses adelante.

### 11.3 bis Leer el comprobante en cada pago de Finanzas (2026-12-30)

Registrar un gasto, «Marcar pagado» y registrar un pago a una asesora usan **el mismo lector global de comprobantes** y **el mismo
registro global** que Cartera, Comisiones y Corte y Confección. No se duplicó lógica: Finanzas solo se conecta a las dos piezas.

- **Lectura** (`LecturaComprobanteFinanzasService`, ruta `finanzas/comprobante/leer`, mismo permiso que configurar): el archivo
  se lee en el servidor (OCR Tesseract local; no sale de él) y **solo propone**: valor, fecha, cómo se pagó (Nequi, DaviPlata o
  transferencia; Bold queda sin elegir), referencia y a quién. No guarda nada mientras se lee. Todo queda editable; lo llenado
  se marca en verde y lo dudoso en ámbar. Sin lector en el servidor o sin datos legibles lo dice y el formulario funciona igual.
- **Un archivo, un movimiento de dinero en todo el sistema**: ámbitos nuevos `fin_gasto` y `fin_pago_asesora` en
  `ComprobanteFinancieroService`. Se avisa **antes de guardar** (con enlace al pago original y el botón deshabilitado) y el
  servidor lo vuelve a decidir al guardar, con el cerrojo del archivo tomado y dentro de la transacción (misma barrera que el
  resto: un archivo usado en un pago de taller o de cliente tampoco entra aquí). Un comprobante ya usado **no llena** el
  formulario con datos de otro pago.
- **Anular libera el comprobante** (liberación administrativa del registro global: permiso propio, administrador autorizado,
  motivo y operación ya inactiva) para registrarlo de nuevo bien; el aviso de «Anular» lo dice y el mensaje final confirma si
  quedó libre. Si no procede, sigue bloqueado y se libera después; la anulación no se deshace.
- **Misma referencia en otro pago**: aviso suave (no bloquea) si la referencia leída ya está en un gasto, un pago a asesora o un
  pago de comisión: es el mismo pago con otro pantallazo.
- Sin migración nueva: la huella vive en `bylopez_va_comprobantes_huellas`, que ya existe en producción.
- **Límites que se asumen**: un gasto guarda **un solo soporte** (si ya tiene la factura, el comprobante del pago no se adjunta
  y «Marcar pagado» solo compara el valor); y un pago a un taller registrado en Corte y Confección **no puede repetirse en
  Finanzas con el mismo archivo** (Finanzas no importa pagos a prestadores): usar un solo registro por pago.
- Ventanas de tabla («Marcar pagado», «Anular», «Editar»): ya no heredan la alineación a la derecha ni `white-space: nowrap`
  de la celda donde viven (`.fz-form`, `.fz-titulo-modal`); antes los textos largos se salían del panel.

### 11.4 Verificación

- `Fin38FinanzasTest` 7/7 (238 aserciones): versiones y prorrateo del esquema, corrección que reemplaza, comisión en su
  acuerdo; pagos idempotentes, anulación y bono; gastos fijos (estimado, registrar, no duplicar, anular, no aplica, bimestral,
  límites); cifras del mes (entra, sale, pierdo, sobra, caja, solo caja, estimada/real, punto de equilibrio); pantallas y
  permisos (otro rol `all` y rol personalizado: 403); **comprobantes** (un archivo no respalda dos pagos ni uno de otro módulo,
  anular libera, «marcar pagado» no deja nada a medias, un solo soporte por gasto) y **lectura** (solo el administrador, propone
  los datos, avisa antes si el archivo ya se usó, referencia repetida, sin lector o sin datos).
- Regresión del registro global: `ComprobantesGlobalTest` 9/9, `PagosDuplicadosTest` 12/12, `D10InterfazAclComprobanteTest` 6/6,
  `MenuAdministracionTest` 2/2. `PagoComprobanteTest` 8/9: la que falla (`un segundo abono tiene soporte propio…`) cuenta **todos**
  los eventos de evidencia de la base y falla por dos eventos de diciembre de 2026 que ya estaban en `lpz_cf_envio`; no toca
  Finanzas (se corre en una base exclusiva o con ids por corrida).
- Revisión visual real (Chrome headless contra la base demo, con el lector Tesseract del equipo y comprobantes de prueba): gasto
  nuevo, «Marcar pagado» (valor fijo), pago a asesora (leído y bloqueado por archivo repetido), pérdida, «Anular», modo oscuro y
  390 px; sin errores de consola ni desborde.
- Regresión: `Tab37TablerosGerencialesTest` 5/5, `Asesor01IdentidadTest` 3/3, `AclYMenuConfiguracionTest` 8 verdes + 4 fallos
  **preexistentes** (tamaño/árbol de la ACL y 3 rutas de reembolso sin mapear; no los causa este cambio).
- Revisión visual en una base demo local con datos de ejemplo de diciembre de 2026 (control adelantado a 2026-12 solo ahí): 1440
  y 390 px, sin errores de consola ni desborde horizontal de la página.

### 11.5 Cómo lo hacen otras empresas (lo que se aplicó)

- Separar **resultado** (utilidad) de **caja** y revisar el flujo de caja cada mes: [Alegra — finanzas para negocios](https://blog.alegra.com/colombia/finanzas-para-negocios-en-colombia/),
  [Alegra — flujo de caja para pymes](https://blog.alegra.com/colombia/flujo-de-caja-para-pymes-en-colombia/).
- Categorizar gastos, presupuesto mensual y comparar **presupuesto contra real**, con soporte de cada gasto: [Sage — cómo controlar los gastos](https://www.sage.com/es-es/blog/como-controlar-los-gastos-de-tu-empresa/).
- Medir las **pérdidas de mercancía** (faltantes, daños, robo) aparte del gasto: [Shopify — retail shrinkage](https://www.shopify.com/retail/retail-shrinkage).
- **Punto de equilibrio** = costos fijos ÷ margen de contribución: [Pipedrive](https://www.pipedrive.com/es/blog/punto-de-equilibrio), [HubSpot](https://blog.hubspot.es/sales/punto-equilibrio-empresa).

### 11.5 bis Diseño visual (2026-12-30)

Solo presentación: ninguna regla de negocio ni cifra cambió (las pruebas de Finanzas siguen iguales).

- **Colores con significado:** entra = azul, sale = ámbar, sobra = verde, pierdo/falta = rojo (solo para alertas reales), configurar = violeta.
- **Finanzas del mes:** frase principal «De cada $ 100 que entran, te quedan $ X», barra «¿A dónde se va cada peso?», **un solo panel de pendientes**
  con botón «Resolver», las cuatro preguntas como tarjetas, el detalle en grupos y las asesoras en tarjetas.
- **Gastos y Configuración:** gastos fijos con medidor («Llevas 3 de 6 pagados») y estado con icono y color; la configuración como tres pasos numerados.
- **Ficha de la asesora:** tres cifras en tarjetas de color (se le debe, pagado, saldo por pagar) con barra de avance.
- **Celular (390 px):** las tablas se vuelven tarjetas con los datos rotulados en dos columnas; los grupos largos se pliegan (casilla CSS, sin JavaScript);
  en computador todo queda abierto. Sin desborde horizontal.
- **Modo oscuro** por variables CSS (`--fz-*`). Iconos SVG en `partials/icono.blade.php`.
- **Trampa de Blade:** no mezclar `@php(...)` en una línea con un bloque `@php ... @endphp` posterior en el mismo archivo: Blade toma todo lo que queda en
  medio como PHP crudo y la vista falla con «unexpected token endif». Usar siempre la forma de bloque.
- **Verificación:** Chrome headless a 1440 y 390 px, claro y oscuro, mes con datos, mes futuro y mes anterior al control; sin errores de consola.
- **Rendimiento (no es del diseño):** `FinanzasMesService::mes()` reutiliza el motor de Tableros. En una base de desarrollo con 1.082 pedidos en el mes tarda
  ~16 s (SQL ~4 s; el resto es PHP del motor); con las decenas o pocos cientos de pedidos de un mes real es corto. Si el volumen crece, conviene
  guardar un resumen de la parte de ventas del mes.

### 11.6 Pendiente

- Desplegar con OK de Camilo: pruebas (respaldo + migración con `--path`) → producción (respaldo + migración con `--path`) → develop.
  El lector de comprobantes necesita Tesseract en el servidor (ya lo usa Cartera); si falta, Finanzas lo avisa y sigue funcionando.
- Estilo (Pint) fuera de alcance y **anterior** a este cambio: `Http/routes.php` y `Resources/lang/{es,en}/app.php` ya incumplían
  el estilo en el commit previo; no se tocaron.
- Al arrancar enero: configurar el pago de las 2 asesoras activas, los gastos fijos y los presupuestos (Configuración).
- F0 sigue vigente: en producción hay 0 acuerdos de comisión y 0 costos directos, así que la comisión y los costos por camiseta
  salen en $ 0 hasta configurarlos.
- F5 (cierre de mes con foto congelada y exportación al contador) y D-F5/D-F7 sin hacer.
