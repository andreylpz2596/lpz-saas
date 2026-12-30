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

Estado: **solo plan**, nada implementado. Este documento audita lo que existe, valida cada punto contra producción y propone
el flujo de trabajo por fases.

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

| # | Decisión | Recomendación |
|---|---|---|
| D-F1 | ¿Qué esquema tiene cada asesora hoy (básico, comisión, %)? | Dato de Camilo; se carga en F0/F1 |
| D-F2 | ¿Contrato laboral o prestación de servicios? (define la carga prestacional) | Preguntar al contador el % exacto |
| D-F3 | Lista de gastos fijos mensuales y su valor aproximado | Camilo la dicta una vez; queda como plantilla |
| D-F4 | ¿Desde qué mes arranca el registro de gastos? | 2027-01 (enero completo); diciembre se puede cargar a mano si se quiere comparar |
| D-F5 | ¿Cuándo una deuda se da por perdida (castigo)? | Solo manual, con motivo, más de 90 días y sin pagos; reversible si el cliente paga |
| D-F6 | ¿Quién registra gastos? | Solo el administrador autorizado (sueldos y gastos son información sensible) |
| D-F7 | ¿Los empaques van como costo por camiseta o como gasto del mes? | Costo directo por camiseta (ya existe la pantalla) |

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
