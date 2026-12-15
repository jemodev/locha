# Spec 003 — Escanear factura con IA (Locha)

> Estado: borrador para revisión · Fecha: 2026-12-14 · Alcance: anotar un gasto a partir de la foto de una factura
> Convenciones de implementación: `AGENTS.md` y `.ai/docs/` (no se repiten aquí).
> **Extiende** HU-2 (Anotar) de la spec 001. No reemplaza nada: el guardado sigue siendo el de siempre y RN-1..RN-24 siguen vigentes.

## 1. Objetivo

Que el usuario, desde Anotar, tome una foto de la factura de una compra (por ejemplo, el mercado) y una IA lea el total, la moneda, la fecha, el comercio y los productos, y **prellene** el formulario de Anotar. El usuario revisa, corrige si hace falta y guarda con el flujo existente (`StoreExpenseRequest` → `CreateExpenseAction`). El costo por escaneo debe ser el menor posible y estar acotado.

## 2. Actores

| Actor | Descripción |
|---|---|
| `usuario` | Usuario autenticado y con email verificado (spec 002). Escanea facturas para anotar sus propios gastos. |

## 3. Entidades

### 3.1 Sin cambios

`Expense`, `Category` y `ExchangeRate` no cambian. Una factura produce **un solo gasto** por su total; los productos se resumen en `notes`.

### 3.2 Resultado de extracción (no se persiste)

Lo que devuelve la IA, validado por el servidor y enviado al cliente para prellenar el formulario:

| Campo | Regla |
|---|---|
| `total` | Monto final pagado (IVA incluido). Decimal positivo; obligatorio para considerar la lectura exitosa. |
| `currency` | `VES` o `USD` (RN-30). |
| `spent_on` | Fecha de la factura. Si no se lee o es futura, queda la fecha de hoy. |
| `merchant` | Nombre del comercio, si se lee. |
| `category_id` | Renglón sugerido, **solo** de la lista existente de `Category`; si no coincide, vacío. |
| `payment_method` | Método sugerido, **solo** del enum `PaymentMethod`, si la factura lo muestra; si no, vacío. |
| `items[]` | Descripción y monto de cada producto. Solo se usa para armar `notes`. |
| `confidence` | `high` · `low`. Con `low` se muestra el aviso "Revisa los datos con cuidado". |

`notes` se arma como: `{merchant} — {producto 1}, {producto 2}, …` recortado al largo máximo de `notes`.

## 4. Historias de usuario

**HU-18 — Escanear factura.** Como usuario, quiero tomar una foto de la factura desde Anotar, para no tener que escribir el monto, la fecha ni el detalle de la compra.

**HU-19 — Revisar antes de guardar.** Como usuario, quiero ver lo que leyó la IA en el formulario de Anotar y poder corregirlo antes de guardar, para que un error de lectura no termine en mis gastos.

**HU-20 — Costo acotado.** Como owner, quiero que la cantidad de escaneos por usuario esté limitada y que el proveedor de IA sea barato e intercambiable, para que el gasto mensual en IA sea predecible.

## 5. Reglas de negocio

- **RN-25 — Solo con conexión.** Escanear requiere conexión. Sin conexión el botón "Escanear factura" se deshabilita; la cola offline (RN-7) no aplica a escaneos.
- **RN-26 — Revisión obligatoria.** La IA nunca guarda un gasto: solo prellena el formulario de Anotar. Guardar pasa por la validación y el cálculo actuales (RN-1..RN-6: tasa por fecha, `amount_usd`, etc.).
- **RN-27 — Imagen efímera.** La foto se procesa en memoria y se descarta. No se guarda en disco, en almacenamiento ni en la base de datos, y no se escribe en logs.
- **RN-28 — Compresión en el cliente.** Antes de subirla, la app redimensiona la foto a ~1600 px en su lado mayor y la convierte a JPEG, para reducir tokens y costo. El servidor valida que sea imagen (`jpeg`, `png`, `webp`) y su tamaño máximo.
- **RN-29 — Salida estructurada.** Se le pide a la IA un JSON con esquema fijo (§3.2). El servidor valida cada campo; un renglón o método de pago fuera de las listas existentes se descarta y queda vacío para que el usuario lo elija. Un JSON inválido o sin `total` es una lectura fallida.
- **RN-30 — Moneda.** Si la factura muestra el total en Bs y en USD, se toma el total en Bs (`VES`), para que RN-4/RN-6 calculen `amount_usd` con la tasa del BCV de la fecha. Si solo muestra USD, `currency = USD`.
- **RN-31 — Proveedor intercambiable (puerto + adaptador).** El dominio depende solo del contrato `ReceiptExtractor::extract(imagen): ReceiptData` (`ReceiptData` es un DTO `readonly`). Cada proveedor es un adaptador que traduce su API a ese contrato (por ejemplo `GeminiReceiptExtractor`; más adelante `AnthropicReceiptExtractor`).
  - El adaptador activo se elige **una vez** en el contenedor (`AppServiceProvider`) según `config('locha.receipts.provider')`. Cambiar de proveedor es cambiar `.env`, sin tocar Actions ni controllers.
  - No hay Strategy en tiempo de ejecución ni factory propia: no existe el caso de elegir proveedor por request. Si aparece (por ejemplo, respaldo ante caída), se agrega un adaptador compuesto que envuelve a dos con el mismo contrato.
  - Proveedor, modelo y API key en `config/locha.php` / `config/services.php` (`env()` solo en `config/`).
  - La llamada usa el cliente `Http` de Laravel con timeout explícito (mismo patrón que `app/Actions/Rates/FetchBcvRateAction.php`), **sin dependencias nuevas**.
  - Todo error del proveedor (timeout, 4xx/5xx, respuesta inválida) se traduce a `ReceiptUnreadableException`; el error del tercero nunca se muestra crudo.
- **RN-32 — Tope de escaneos.** Como máximo `LOCHA_RECEIPT_DAILY_LIMIT` escaneos por usuario por día (por defecto 20), con `RateLimiter`. Al superarlo responde 429 con el mensaje "Llegaste al límite de escaneos de hoy". Las lecturas fallidas también cuentan.
- **RN-33 — Privacidad.** Junto al botón de escanear se informa que la foto se envía a un proveedor de IA externo para leerla y que no se guarda.

## 6. Criterios de aceptación

### HU-18 — Escanear factura
- **CA-18.1** Dada una factura legible, cuando el usuario la escanea, entonces el formulario de Anotar queda con monto, moneda, fecha, renglón sugerido y `notes` con el comercio y los productos.
- **CA-18.2** Cuando la IA devuelve un JSON inválido o sin `total`, entonces se muestra "No pudimos leer la factura. Anótala a mano." y el formulario no cambia.
- **CA-18.3** Cuando el proveedor no responde dentro del timeout o devuelve error, entonces se muestra el mismo mensaje de CA-18.2 y nunca el error del proveedor.
- **CA-18.4** Cuando se sube un archivo que no es imagen o supera el tamaño máximo, entonces responde con error de validación y no se llama al proveedor.
- **CA-18.5** Sin conexión, el botón "Escanear factura" está deshabilitado. (navegador)
- **CA-18.6** Después de un escaneo (exitoso o fallido), la imagen no existe en el almacenamiento ni en la base de datos.

### HU-19 — Revisar antes de guardar
- **CA-19.1** Cuando el escaneo es exitoso, entonces no se crea ningún `Expense` hasta que el usuario pulsa "Guardar".
- **CA-19.2** Cuando la IA sugiere un renglón o método de pago que no existe, entonces ese campo queda vacío.
- **CA-19.3** Cuando la factura muestra total en Bs y en USD, entonces el formulario queda con `currency = VES` y el total en Bs.
- **CA-19.4** Cuando la fecha leída es futura o no se lee, entonces queda la fecha de hoy.
- **CA-19.5** Cuando `confidence = low`, entonces se muestra el aviso "Revisa los datos con cuidado".

### HU-20 — Costo acotado
- **CA-20.1** Dado que el usuario ya hizo `LOCHA_RECEIPT_DAILY_LIMIT` escaneos hoy, cuando hace otro, entonces responde 429 con el mensaje de RN-32 y no se llama al proveedor.
- **CA-20.2** Cambiando `LOCHA_RECEIPT_PROVIDER` se usa el otro adaptador sin cambiar código fuera del adaptador.
- **CA-20.3** Ningún test llama al proveedor real: el adaptador se prueba con `Http::fake()` y el flujo con un fake de `ReceiptExtractor`.
- **CA-20.4** Con una factura real de un mercado venezolano, el total extraído coincide con el impreso. (manual, con API key real)

## 7. Supuestos (pendientes de confirmación)

1. **Modelo:** uno multimodal barato de gama "flash/lite". Candidatos: Gemini Flash-Lite (tiene capa gratuita) o Claude Haiku. El modelo exacto y su precio se verifican contra la documentación oficial al escribir el plan 003; no se fijan en esta spec.
2. **Costo por escaneo:** ≈ 1 imagen comprimida + ~500 tokens de salida. Con el tope de RN-32 y 50–100 usuarios, el costo mensual máximo queda acotado (cálculo en el plan).
3. **Llamada síncrona** (sin cola): la respuesta tarda unos segundos y se muestra un indicador de carga.
4. **Adaptador propio** con `Http` (≈1 clase por proveedor) en vez de un SDK multi-proveedor (por ejemplo, Prism): con 1–2 proveedores no compensa una dependencia nueva. Si se suman 3 o más, se reevalúa, y el SDK quedaría detrás del mismo contrato.
5. **Revisión manual** antes de guardar es aceptable. (Alternativa futura: guardado automático cuando `confidence = high`.)
6. Las facturas son impresas (fiscales o tickets) y fotografiadas con el teléfono; facturas escritas a mano pueden fallar y se anotan a mano.

## 8. Fuera de alcance

Bot de Telegram o WhatsApp, varios gastos por factura (división por renglón), tabla de productos o ítems, guardar las imágenes, OCR offline o en el dispositivo, lectura de PDF o facturas electrónicas, análisis de precios por producto, respaldo automático entre proveedores, guardado automático sin revisión.

## 9. Riesgo

- Envío de datos del usuario a un tercero y manejo de API key: riesgo item 2. Imagen efímera (RN-27), aviso de privacidad (RN-33) y key solo en `config/`.
- Proveedor externo y configuración de producción: riesgo item 5.
- La calidad de la extracción no la cubre un test automático: riesgo item 6 parcial. Se mitiga con revisión obligatoria (RN-26) y CA-20.4 manual.
