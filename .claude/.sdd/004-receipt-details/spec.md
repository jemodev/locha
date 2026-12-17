# Spec 004 — Detalle de productos y comprobante de compra

## Objetivo

Permitir que el usuario revise y conserve los productos y la imagen privada de una factura escaneada sin dividir la compra en varios gastos.

Esta especificación extiende [003 — Escanear factura con IA](../003-receipt-scan/spec.md). Sustituye el uso de los productos exclusivamente en `notes`, la política de imagen efímera tras guardar y el aviso anterior (RN-27, RN-33 y CA-18.6). Se mantienen las demás reglas de escaneo, revisión, acceso y límites.

## Actores e historias de usuario

**Usuario autenticado y verificado con acceso al escaneo**

- **HU-21.** Quiero revisar, agregar, editar y quitar productos antes de guardar para corregir la lectura de la factura.
- **HU-22.** Quiero consultar el comprobante y corregir los productos desde el detalle de mis gastos sin volver a escanear.
- **HU-23.** Quiero saber si el detalle no coincide con el total pagado y poder registrar igualmente el importe correcto.

## Entidades

| Entidad | Información que conserva |
|---|---|
| `Expense` | Gasto existente con su propietario, monto oficial, moneda y una sola categoría. Puede existir sin factura. |
| `Receipt` | Comprobante de un único gasto. Conserva la referencia privada a la imagen en Cloudflare R2. Como máximo uno por gasto. |
| `ReceiptItem` | Producto de una factura: descripción (`description`), cantidad (`quantity`), precio unitario (`unit_price`), descuento de la línea si aplica (`discount`) e importe final de la línea (`line_total`). |

## Reglas de negocio

- **RN-34 — Una sola compra.** Una factura genera un solo `Expense`. Sus productos se guardan como datos estructurados en la base de datos, no solo como texto en `notes`. No tienen categoría propia ni generan gastos adicionales. Todos los importes del detalle usan la moneda del gasto.
- **RN-35 — Revisión.** El escaneo presenta los productos junto con los datos del gasto en Anotar. El usuario puede agregar, modificar o quitar líneas antes de confirmar y después desde el detalle. Solo se conservan los cambios confirmados. Editar productos no modifica la imagen original.
- **RN-36 — Conciliación.** Se suman los importes finales de las líneas, sin restar dos veces los descuentos. Si la suma difiere del monto del gasto, se muestran ambos valores y la diferencia en la misma moneda. El aviso se actualiza al editar y no bloquea el guardado. No se ajustan automáticamente el monto ni las líneas. Solo el monto del gasto revisado por el usuario cuenta en reportes y exportaciones.
- **RN-37 — Conservación.** Antes de escanear se informa que la imagen se envía a un proveedor de IA y se conservará de forma privada al guardar. La aplicación guarda automáticamente la foto procesada según RN-28 en Cloudflare R2 solo al confirmar el gasto. Cancelar o fallar la lectura no deja un comprobante almacenado. La imagen no se incluye en registros de actividad ni en la base de datos.
- **RN-38 — Privacidad y eliminación.** Solo el propietario del gasto puede consultar su comprobante y gestionar sus productos. La imagen no tiene acceso público. Eliminar el gasto elimina también su factura, sus productos y la imagen de R2.

## Criterios de aceptación

| ID | Resultado verificable |
|---|---|
| CA-21.1 | Al escanear una factura con varios productos, se presenta cada línea con sus cinco campos. Antes de confirmar no hay gasto, productos persistidos ni imagen en R2. Al cancelar, siguen sin existir. |
| CA-21.2 | Si el usuario corrige una cantidad, quita una línea y agrega otra antes de guardar, al reabrir aparece únicamente el detalle confirmado, con una sola categoría y una imagen privada. |
| CA-22.1 | Desde el detalle, el propietario puede abrir la imagen, agregar, editar y eliminar productos. Al guardar y recargar se ven los cambios, la misma foto y el mismo monto oficial, sin otro escaneo. |
| CA-22.2 | Otro usuario no puede ver la factura ni modificar sus líneas aunque conozca sus identificadores. Una solicitud anónima a la imagen tampoco permite verla. |
| CA-22.3 | Tras eliminar el gasto, no quedan registros asociados de factura o productos ni el objeto en R2. Los gastos anteriores sin factura se pueden consultar y editar como antes. |
| CA-23.1 | Para 2 unidades de USD 5 con USD 1 de descuento total de línea, el importe final es USD 9. Con otra línea de USD 3 y un gasto de USD 12 no aparece advertencia. |
| CA-23.2 | Si el gasto anterior es de USD 13, se muestran USD 12 en productos, USD 13 de gasto y USD 1 de diferencia. Se permite guardar y el reporte mensual contabiliza USD 13 una sola vez. Al corregir el detalle hasta USD 13 desaparece el aviso. |

## Fuera de alcance

División del gasto, categorías por producto, administración de nuevas categorías, catálogo de productos, análisis de precios, reconstrucción de facturas antiguas a partir de notas y enlaces públicos. Siguen fuera de alcance el escaneo sin conexión, los PDF y el guardado sin revisión de la spec 003.

## Proceso y versionado

El desarrollo posterior se realiza tarea por tarea. Cada tarea termina únicamente con `composer qa` en verde en Laravel Herd (sin Sail) y un único commit reversible según Conventional Commits. Una tarea, un commit.
