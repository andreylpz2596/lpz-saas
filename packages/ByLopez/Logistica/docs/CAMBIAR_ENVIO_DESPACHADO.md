# Cambiar envío después de despachar

Fecha: 2026-12-11 · Rama `feat/cambiar-envio-despachado` (base `develop` 65a4257b5a).
Origen: pedido 00000471 en producción. Decía domicilio local con Jeison (guía GI-000061, domicilio $ 16.000, total $ 71.500), pero salió por Inter Rapidísimo. Después de «Despachar» no había cómo cambiarlo.

## 1. Reglas aprobadas por Camilo (2026-12-11)

| Regla | Decisión |
|---|---|
| ¿Qué se cambia? | Quién lleva el pedido: otra transportadora u otro domiciliario. Junto con eso, su guía y su flete. |
| ¿Quién? | La asesora en **sus** pedidos y el administrador. Requiere el permiso `logistica.guias.corregir` y alcance sobre el pedido. |
| ¿Hasta cuándo? | **Hasta que haya entrega.** Bloquean: pedido cancelado, cerrado o fraude; entrega, retorno, devolución recibida o validación confirmada; unidades defectuosas; recaudo o movimiento de cuenta liquidado. |
| Local → transportadora nacional | **«Como los nacionales»**: el domicilio sale del pedido y de la factura, y el cliente paga el flete a la transportadora al recibir. El recaudo baja en la misma diferencia. La guía de la transportadora puede quedar **pendiente** y agregarse después con «Agregar guía». |
| Nacional → domiciliario | Se escribe el domicilio que paga el cliente (obligatorio, puede ser 0). Se suma al pedido y a la factura. Se genera una guía interna GI y ByLopez paga el flete (tarifa de la zona). |
| Misma clase (Jeison → Brian) | El tipo y el cobro al cliente no cambian. La GI se conserva y el flete toma la tarifa del nuevo domiciliario. |
| Motivo | Siempre obligatorio. Queda en el historial. |

## 2. Qué NO cambia

Prendas, cantidades, inventario, Shipment (solo su texto: número, `carrier_code` y `carrier_title`), el estado del pedido y los pagos.

## 3. Cuándo NO se puede cambiar el cobro

Estos casos aplican solo cuando cambia el tipo de envío:

- Factura pagada: `COBRO_ENVIO_PEDIDO_PAGADO`.
- Pagos o aplicaciones de Cartera mayores al total nuevo: `COBRO_ENVIO_SUPERA_PAGADO`.
- `COBRO_ENVIO_NO_AJUSTABLE` en cualquiera de estos casos:
  - el pedido tiene reembolso;
  - el envío tiene impuesto o descuento;
  - el pedido tiene más de una factura;
  - Cartera marca «requiere revisión».
- Varias guías en el pedido: `ENVIO_TIPO_CON_VARIAS_GUIAS`. El cobro es del pedido entero. Solo se puede cambiar dentro de la misma clase.

## 4. Esquema (migración `2026_12_11_100024_cambio_envio_en_guia_correcciones`, aditiva)

`bylopez_lg_guia_correcciones` cambia así:

- `tipo` admite el valor `cambio_envio`.
- `numero_nuevo` admite NULL (para pasar a una guía pendiente).
- Columna nueva `detalle` (JSON) con la foto del antes y el después: transportadora, guía, método, cobro, total, recaudo, flete, pagador y zona.
- CHECK `bylggc_cambio_chk` redefinido:
  - `correccion` e `incorporacion` siguen igual;
  - `cambio_envio` exige `detalle`.

Las filas existentes no cambian. `down()` se detiene si hay filas `cambio_envio`.

## 5. Código

| Pieza | Qué hace |
|---|---|
| `CambiarEnvioService` (Logistica) | `contexto()` alimenta la ventana; `cambiar()` aplica el cambio en una transacción. Primero bloquea el pedido y luego la guía. Reutiliza `CondicionDespacho::resolver` (la misma regla del despacho) para pagador, zona, tarifa y costo. Usa el consecutivo GI. Escribe el historial `cambio_envio` y actualiza el texto del Shipment. Al final llama a `GeneradorMovimientosCuenta::sincronizarEnvio`, que revierte la cuenta de la transportadora anterior. |
| `Guia::cambiandoEnvio()` | Ventana auditada del modelo: solo dentro de ella cambian la transportadora y su guía. Fuera de ella la guía sigue inmutable. |
| Contrato `CobroEnvioPedido` | `CobroEnvioBagisto` (Logistica) ajusta el método, el título y el envío del pedido, más el total del pedido y de la factura. `CobroEnvioConCartera` (VentasAsesor) le agrega la verificación de Cartera. |
| Contrato `AlcancePedidoLogistica` | Logistica: todo pedido. VentasAsesor (`AlcancePedidoDelAsesor`): la regla «ver registro de» de la atribución. |
| Rutas (VentasAsesor) | `GET`/`POST admin/ventas-asesor/pedidos/{pedido}/guias/{guia}/cambiar-envio`. En la ACL van con `ventas_asesor.pedidos.view_own`, y el servicio exige además `guias.corregir`. |
| Ventana `logistica::admin.guias.cambiar-envio` | Tres pasos: quién lleva el pedido, guía y flete, motivo. Antes de guardar muestra el **antes → después** del total y del recaudo. Si el envío ya no se puede cambiar, lo explica. El botón «Cambiar envío» aparece en cada guía del detalle del pedido. |

La comisión se reevalúa sola al guardar la guía (listener existente).

## 6. Pruebas (`Log23CambiarEnvioTest`, base exclusiva `lpz_cf_envio`)

- **CE-1:** local con Jeison → Inter con guía pendiente. Total 116.000 → 100.000 en pedido y factura; recaudo 116.000 → 100.000; historial; inventario intacto.
- **CE-2:** Jeison → Brian. Conserva la GI, el total no cambia y el flete pasa a 12.000. Repetir lo mismo da `CAMBIO_ENVIO_SIN_CAMBIOS`.
- **CE-3:** nacional → Jeison. Exige el cobro; «12.000» se lee como 12.000 (puntos de miles); GI nueva.
- **CE-4:** cancelado o liquidado bloquean.
- **CE-5:** factura pagada o pagos mayores al total nuevo impiden quitar el domicilio; dentro de la misma clase sí se permite.
- **CE-6:** varias guías; motivo obligatorio.
- **CE-7:** asesora: sus pedidos sí, uno ajeno o sin permiso → 403. El detalle muestra el botón.
- **CE-8:** con la entrega registrada ya no se cambia.

## 7. Pendiente

- Corregir el pedido 471 en producción con esta opción, cuando esté desplegada y aprobada.
- La ventana solo está en el detalle del pedido (Ventas). Falta agregarla al drawer «Ver envío» de Despachos si se pide.
