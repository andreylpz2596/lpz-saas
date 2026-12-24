# 37 — Tableros gerenciales (CEO / dueño del negocio)

Fecha: 2026-12-23. Pedido de Camilo: «dos dashboards para el CEO, el administrador y el dueño del negocio: camisetas vendidas,
facturación, ganancia neta, ganancia por grupo de cliente; y otro de productos y clientes (lo que más se vende, clientes con más
ventas)». Autorizó todo sin preguntas.

## 1. Auditoría previa (qué existe y qué se reutiliza)

| Fuente | Qué aporta | Decisión |
|---|---|---|
| `orders` / `order_items` (línea raíz `parent_id IS NULL`, hijo = variante con la talla) | unidades, precio, descuento, cancelado, reembolsado, fecha | base de todas las cifras de venta |
| `bylopez_va_costos_venta` (`autoridad_comision = 1`) | costo ESTÁNDAR congelado al confirmar cada línea (COM-01) | costo de las prendas; en producción el 100 % de las líneas lo tiene |
| `PanelMensualService` (Doc. 23 R4) | definición vigente de ventas netas, costo vendido, comisión estimada y contribución | el tablero usa LAS MISMAS reglas (estados excluidos, fecha de creación del pedido en hora Bogotá, comisión una vez por línea) |
| `bylopez_va_comision_lineas` + `UmbralMensualService::distribucion` | comisión estimada / habilitada por línea | se descuenta de la ganancia; hoy da $ 0 (sin acuerdos configurados) |
| `bylopez_lg_cuenta_movimientos` (`servicio`, `costo_devolucion`) | lo que ByLopez asumió de transporte y devoluciones | se descuenta de la ganancia neta |
| `bylopez_va_order_attributions` | asesora (`advisor_id`), canal (`ecommerce` = autoservicio del cliente frecuente, `tienda_fisica` = venta con asesora) | ventas por asesora y canal |
| `customers.customer_group_id` + `customer_groups` | grupo de precio del cliente | ganancia por grupo (grupo ACTUAL del cliente: los pedidos no guardan el grupo) |
| `CarteraConsultaService::saldosDePedidos` (mismas reglas que Clientes morosos) | saldo pendiente real por pedido | «Por cobrar hoy» y antigüedad de la cartera |
| `bylopez_va_pagos` confirmados (sin `credito_cliente`, que no es dinero) | dinero recibido | «Recaudado en el periodo» |
| `product_inventories` − `product_ordered_inventories` | stock disponible por variante | «Se están agotando» |

No hay registro de gastos fijos (arriendo, nómina, servicios): la «ganancia neta» del tablero es la **ganancia neta de las
ventas** y lo dice en pantalla. Nunca se inventan cifras: lo que no existe se muestra como tal.

## 2. Definiciones (una sola fuente, `TableroGerencialService`)

- **Pedidos válidos:** todos menos `canceled`, `closed` (reembolsado completo) y `fraud`. Fecha = creación del pedido en hora Bogotá.
- **Camisetas vendidas:** Σ (`qty_ordered − qty_canceled − qty_refunded`) de las líneas raíz.
- **Facturación (ventas de prendas):** Σ precio × unidades netas − descuento proporcional. El envío cobrado se muestra aparte.
- **Costo de las prendas:** Σ costo estándar congelado × unidades netas.
- **Ganancia bruta:** facturación − costo de las prendas.
- **Ganancia neta de ventas:** ganancia bruta − comisiones (estimadas o habilitadas, una vez por línea) − transporte y devoluciones
  asumidos por ByLopez. Margen neto = ganancia neta / facturación.
- **Comparación:** cada indicador se compara contra el periodo anterior de la misma duración («este mes» contra el mes anterior
  hasta el mismo día). Solo si ese periodo anterior cae **entero** dentro de los datos: producción vende desde el 2026-11-16, así
  que diciembre contra 1–24 de noviembre (9 días con ventas) saldría «▲ 434 %»; en ese caso se muestra «Sin periodo anterior
  completo». Desde enero de 2027 ya compara contra diciembre.
- **Grupo de cliente:** grupo actual del cliente (aviso en pantalla).
- **Por cobrar hoy:** saldo de Cartera de los pedidos en Cartera (desde la fecha de corte), sin reembolsos por revisar; antigüedad por
  días desde el pedido (0–15, 16–30, 31–60, más de 60).

## 3. Entregables

1. **Tablero gerencial** (`admin/ventas-asesor/tableros`): periodo (este mes, mes anterior, últimos 7/30/90 días, este año, todo,
   personalizado); indicadores (camisetas, facturación, ganancia neta y margen, pedidos y ticket promedio, clientes que compraron,
   por cobrar hoy) con variación; tendencia de facturación y ganancia; «de la facturación a la ganancia»; ganancia por grupo de
   cliente; ventas por asesora y canal; dinero (recaudado, por cobrar, antigüedad).
2. **Productos y clientes** (`admin/ventas-asesor/tableros/productos-clientes`): por categoría (Hombre / Mujer / Niño / Crop top),
   colores, tallas, productos más vendidos con ganancia, margen y stock; «se están agotando» (días de inventario al ritmo de los
   últimos 30 días); mejores clientes (facturación, prendas, ganancia, última compra, deuda); clientes nuevos y recurrentes;
   clientes que dejaron de comprar.

## 4. Seguridad

Solo el **administrador autorizado** (`AutorizacionVentasAsesor::esAdministradorAutorizado`, rol `ventasasesor.credito.rol_administrador_id`):
el controlador responde 403 a cualquier otro (también a otro rol `all`), y el menú vive en «Administración», que ya se oculta a los
demás. Solo lectura: ninguna escritura.

## 5. Plan de trabajo

1. Auditoría de datos y reglas (hecho, §1).
2. Servicio `Services/Tableros/TableroGerencialService` + `Support/Tableros/PeriodoTablero`.
3. Controlador `TablerosController`, rutas y menú «Administración › Tablero gerencial / Productos y clientes».
4. Vistas (estilos en `@push('styles')`, barras en CSS/SVG sin librerías, responsive).
5. Pruebas Pest: cifras (unidades netas, facturación, costo, ganancia, grupos, top), permisos (403 a otro rol `all`), páginas 200.
6. Prueba visual en navegador (escritorio y celular).
7. Despliegue: pruebas → producción (respaldo previo, sin migraciones) → develop.

## 6. Validación con datos reales (producción, solo lectura, 2026-12-24)

Servicio ejecutado en el servidor sin escribir nada ni crear sesiones (archivos temporales borrados al terminar):

| Periodo | Camisetas | Facturación | Costo | Ganancia bruta | Asumido | Ganancia neta | Margen |
|---|---|---|---|---|---|---|---|
| Noviembre (16–30) | 4.304 | $ 31.134.900 | $ 22.082.600 | $ 9.052.300 | $ 84.000 | $ 8.968.300 | 28,8 % |
| Diciembre (1–24) | 8.863 | $ 66.592.300 | $ 46.087.500 | $ 20.504.800 | $ 62.000 | $ 20.442.800 | 30,7 % |
| Últimos 90 días | 13.167 | $ 97.727.200 | $ 68.170.100 | $ 29.557.100 | $ 146.000 | $ 29.411.100 | 30,1 % |

- Noviembre coincide peso a peso con `PanelMensualService` (ventas netas y costo vendido).
- 565 pedidos, 184 clientes, 0 líneas sin costo; comisiones $ 0 (sin acuerdos configurados).
- Tiempo: 0,6–0,8 s por tablero; memoria pico 32 MB (recorrido por lotes, sin guardar las líneas).
- Alerta de inventario: 24 tallas agotadas que se venden y 47 que se agotan en menos de 15 días.

## 7. Pendientes conocidos

- Gastos fijos fuera del sistema: si se quieren en el tablero hace falta registrarlos (módulo nuevo).
- Devoluciones de posventa sin reembolso nativo no restan unidades (son pocas: 6 posventas a 2026-12-23).
- Grupo de cliente = el actual; si un cliente cambia de grupo, sus ventas pasadas se muestran en el nuevo.
- Cuando existan acuerdos de comisión, el cálculo de la comisión estimada (`UmbralMensualService::distribucion`) agrega tiempo
  (en la base de demostración con acuerdos: 6–11 s y ~130 MB a 90 días). Si se vuelve lento, guardar la comisión por línea en caché
  por asesora y mes.
- «Clientes nuevos» a 90 días = todos (la historia empieza el 2026-11-16); se vuelve útil con más meses de datos.
