# Plan 004 — Detalle de productos y comprobante de compra

[Spec 004](spec.md) · [Escaneo base 003](../003-receipt-scan/spec.md) · 12 tareas · Una tarea, un commit.

## Visión de conjunto

La compra sigue siendo un solo gasto con una categoría. El escaneo devuelve un borrador: Anotar conserva en memoria el JPEG procesado y permite revisar los productos. Solo al confirmar se almacena la foto privada en R2 y se vincula el detalle al gasto. El propietario puede consultar la imagen y modificar los productos desde la edición existente.

La suma de los importes finales se compara con el monto revisado, sin descontar dos veces ni ajustar valores. La diferencia informa, no bloquea. Mes y CSV siguen usando únicamente el monto oficial. No se reconstruyen facturas desde notas ni se agregan categorías por producto.

## Bloques y orden

Ejecutar de T01 a T12. La columna de dependencias indica requisitos técnicos mínimos; cada tarea incluye sus pruebas. T11 y T12 comprueban cruces entre flujos ya probados.

| Bloque | Tarea | Depende de |
|---|---|---|
| 1. Dominio | [T01 — Factura opcional y productos](tasks/T01.md) | — |
| 1. Dominio | [T02 — Extracción de los cinco campos](tasks/T02.md) | [T01](tasks/T01.md) |
| 2. Almacenamiento | [T03 — Almacenamiento privado en R2](tasks/T03.md) | — |
| 2. Almacenamiento | [T04 — Eliminación del comprobante](tasks/T04.md) | [T01](tasks/T01.md), [T03](tasks/T03.md) |
| 3. Backend | [T05 — Confirmación del gasto con factura](tasks/T05.md) | [T01](tasks/T01.md), [T02](tasks/T02.md), [T03](tasks/T03.md), [T04](tasks/T04.md) |
| 3. Backend | [T06 — Consulta privada desde el gasto](tasks/T06.md) | [T01](tasks/T01.md), [T03](tasks/T03.md), [T05](tasks/T05.md) |
| 3. Backend | [T07 — Actualización exclusiva de productos](tasks/T07.md) | [T05](tasks/T05.md), [T06](tasks/T06.md) |
| 4. Frontend | [T08 — Editor compartido y conciliación](tasks/T08.md) | [T02](tasks/T02.md), [T07](tasks/T07.md) |
| 4. Frontend | [T09 — Comprobante en el detalle del gasto](tasks/T09.md) | [T06](tasks/T06.md), [T07](tasks/T07.md), [T08](tasks/T08.md) |
| 4. Frontend | [T10 — Revisión y confirmación en Anotar](tasks/T10.md) | [T05](tasks/T05.md), [T08](tasks/T08.md), [T09](tasks/T09.md) |
| 5. Integración | [T11 — Recorrido completo de compra y conciliación](tasks/T11.md) | [T09](tasks/T09.md), [T10](tasks/T10.md) |
| 5. Integración | [T12 — Privacidad y eliminación de extremo a extremo](tasks/T12.md) | [T04](tasks/T04.md), [T06](tasks/T06.md), [T07](tasks/T07.md), [T10](tasks/T10.md), [T11](tasks/T11.md) |

## Decisiones de integración

- **Escaneo:** mantener el puerto y los adaptadores de 003, los permisos, el límite y la compresión. Sustituir el aviso y la política de imagen efímera tras confirmar. Sin PDF, enlaces públicos ni escaneos en la cola offline.
- **Persistencia:** FormRequest autorizado → `toDto()` → Controller → Action. La BD no puede revertir R2. Antes de habilitar el alta, preparar la limpieza de objetos. Al confirmar, reservar una clave, subir fuera de la transacción de negocio y vincular la foto al guardar la compra. Si falla, recuperar la clave para limpieza. No publicar gastos parciales.
- **Privacidad:** autorizar lecturas por propietario, sin confundir titularidad con permiso para nuevos escaneos. Cargar Resources solo en el detalle. Al borrar gasto o cuenta, conservar la clave hasta verificar que el objeto desapareció.
- **Interfaz:** construir primero el editor común y probarlo sobre un gasto existente; después activarlo en Anotar. Editar líneas no recalcula el gasto ni sustituye la imagen.
- **Prerequisito de T03:** confirmar por separado la incorporación del adaptador S3. El QA usa dobles locales, no credenciales ni servicios externos reales.

## Cierre por tarea

Seguir [arquitectura](../../../.ai/docs/architecture/), [Pest](../../../.ai/docs/testing/pest.md), [pruebas de arquitectura](../../../.ai/docs/testing/arch-tests.md) y [pipeline de QA](../../../.ai/docs/qa/pipeline.md). En Laravel Herd, sin Sail, ejecutar primero la prueba enfocada y observar el fallo antes de implementar cuando sea reproducible. Incluir pruebas y cambios del mismo comportamiento en el mismo commit.

No avanzar sin verificar criterios, `composer qa` en verde y el análisis local de Sonar sin incidencias abiertas. Si una comprobación falla o no está disponible, la tarea sigue abierta. Revisar el diff y crear un único commit convencional reversible por tarea. No incluir cambios ajenos, imágenes reales ni secretos.
