# Plan 003 — Escanear factura con IA (Locha)

> Spec: `spec.md` · Convenciones: `AGENTS.md` y `.ai/docs/` · Fecha: 2026-12-14
> Proceso: tarea a tarea, **una tarea, un commit**, cerrada solo con `composer qa` en verde.

## 1. Visión de conjunto

Primero el contrato (puerto + DTOs), después el adaptador de Gemini, después el caso de uso y el endpoint, y al final la UI. Cada capa se prueba sin red: el adaptador con `Http::fake()`, todo lo demás con un fake de `ReceiptExtractor` (CA-20.3). La IA nunca guarda: el endpoint devuelve un JSON de prellenado y el guardado sigue siendo `StoreExpenseRequest` → `CreateExpenseAction` (RN-26).

Flujo:

```
record.tsx ─(JPEG ≤1600px, useHttp)→ POST /expenses/receipts/scan  [auth, verified, throttle:receipt-scans]
  → ScanReceiptRequest (image, mimes, max) → toDto(): ScanReceiptData (bytes en memoria)
  → ScanReceiptController → ScanReceiptAction
      → ReceiptExtractor::extract(ReceiptImageData): ReceiptData   ← GeminiReceiptExtractor (Http + timeout)
      → normaliza: renglón por nombre → category_id|null, fecha futura/vacía → hoy, notes ≤ 500
  → ScannedReceiptResource (JSON) → setData() del formulario de Anotar
ReceiptUnreadableException → 422 "No pudimos leer la factura. Anótala a mano."
```

## 2. Decisiones transversales

| Tema | Decisión |
|---|---|
| Modelo | `gemini-3.1-flash-lite` por defecto (`GEMINI_MODEL`). Verificado en https://aistudio.google.com/docs/pricing (2026-12-14): imagen $0.25/M tokens, salida $1.50/M tokens, con capa gratuita. `gemini-2.5-flash-lite` ($0.10/$0.40) queda como alternativa más barata y legacy. |
| Costo | ≈ 1.1k tokens de imagen (1600 px) + ~400 de prompt + ~500 de salida ≈ **$0.0011 por escaneo**. Peor caso: 100 usuarios × 20/día × 30 días = 60k escaneos ≈ **$66/mes**; uso real esperado muy por debajo. |
| Capa gratuita | Google puede usar los datos de la capa gratuita para mejorar sus productos. En producción usar una key de pago para que el aviso de RN-33 sea cierto. Decisión del owner antes de activar. |
| Ubicación del puerto | Carpeta nueva `app/Receipts/` (**requiere aprobación**, regla "no crear carpetas base"): `ReceiptExtractor` (interface), `ReceiptPrompt` (instrucciones + esquema JSON compartidos por los adaptadores) y `Extractors/GeminiReceiptExtractor`. No encaja en `app/Services` (arch test exige sufijo `Service`) ni en `app/Actions` (no es una Action). |
| Contrato | `ReceiptExtractor::extract(ReceiptImageData $image): ReceiptData`. `ReceiptImageData` lleva bytes, mime y los nombres de renglones existentes (para el prompt), así los adaptadores no tocan la BD. |
| Validación de la salida | `ReceiptData::fromExtraction(array)` (factoría estática del DTO, reutilizada por todo adaptador): sin `total` positivo → `ReceiptUnreadableException`; `currency` fuera de `Currency` → lectura fallida; `payment_method` fuera del enum → `null`; `confidence` distinto de `high` → `low`. |
| Normalización de dominio | `ScanReceiptAction`: renglón por nombre exacto (sin distinguir mayúsculas) → `category_id` o `null` (CA-19.2); fecha `null` o futura → hoy en `America/Caracas` (CA-19.4); `notes` = `{merchant} — {item1}, {item2}, …` recortado a 500 (`max:500` de `ValidatesExpenseFields`). |
| Selección de proveedor | Binding único en `AppServiceProvider::register()` con `match (config('locha.receipts.provider'))`; proveedor desconocido → `InvalidArgumentException` al resolver. Sin factory ni Strategy (RN-31). |
| HTTP | `Illuminate\Http\Client\Factory` inyectado, `timeout()` + `connectTimeout()` desde `config/services.php`, mismo patrón que `FetchBcvRateAction`. Sin dependencias nuevas. Key en header `x-goog-api-key`, nunca en la URL (no termina en logs). |
| Imagen efímera | El FormRequest lee el archivo con `$file->get()`; nunca `store()`. Los logs del adaptador registran solo status/motivo, nunca el body ni la imagen (RN-27). |
| Errores | `ReceiptUnreadableException` mapeada en `bootstrap/app.php` a 422 JSON `{ message }` (mismo sitio que `RateUnavailableException`). El error del proveedor nunca llega al cliente. |
| Tope | `RateLimiter::for('receipt-scans')` en `AppServiceProvider::boot()`: `Limit::perDay(config('locha.receipts.daily_limit'))->by(user id)` con respuesta 429 "Llegaste al límite de escaneos de hoy". Cuenta toda petición que pasa el middleware, incluidas las fallidas (RN-32). shortcut: ventana móvil de 24 h, no día calendario; se cambia si el owner lo pide. |
| Frontend | Inertia v3 `useHttp` (petición independiente, no es visita Inertia); compresión con `canvas` (sin dependencias); botón deshabilitado con `useOnlineStatus` (RN-25). |
| Cierre de tarea | `vendor/bin/pint --dirty --format agent` → tests de la tarea → `composer qa` en verde (+ `npm run types` y `npm run build` si se toca frontend) → commit Conventional Commits. |

## 3. Bloques y orden

| Bloque | Tareas | Cubre |
|---|---|---|
| A. Contrato | T01 | RN-29, RN-31 (puerto), §3.2 |
| B. Adaptador | T02 | RN-31, RN-27 (logs), CA-18.3, CA-20.2, CA-20.3 |
| C. Caso de uso y endpoint | T03–T05 | RN-26, RN-27, RN-32, CA-18.2, CA-18.4, CA-18.6, CA-19.1–19.4, CA-20.1 |
| D. Interfaz | T06 | RN-25, RN-28, RN-33, CA-18.1, CA-18.5, CA-19.5 |

## 4. Grafo de dependencias

```
T01 → T02
T01 → T03 → T04 → T05
T04 → T06
```

El orden numérico T01…T06 respeta el grafo; se ejecuta secuencialmente. T02 y T03 son independientes entre sí.

## 5. Tareas

| ID | Commit | Bloque |
|---|---|---|
| T01 | `feat(receipts): add receipt extraction contract` | A |
| T02 | `feat(receipts): add Gemini receipt extractor` | B |
| T03 | `feat(receipts): add scan receipt action` | C |
| T04 | `feat(receipts): add receipt scan endpoint` | C |
| T05 | `feat(receipts): cap daily receipt scans` | C |
| T06 | `feat(receipts): scan receipt from record screen` | D |

## 6. Verificación final

Tras T06: suite completa (incluye navegador), `composer qa` + skill `qa` (Sonar con 0 issues).

Antes de activar en producción (manual):
1. Aprobar la carpeta `app/Receipts/` (se pide en T01).
2. `GEMINI_API_KEY` de pago (ver "Capa gratuita"), `LOCHA_RECEIPT_PROVIDER=gemini`, `LOCHA_RECEIPT_DAILY_LIMIT`.
3. CA-20.4: escanear una factura real de un mercado venezolano y comparar el total con el impreso. Probar también una con total en Bs y en USD (CA-19.3 real).
4. Revisar en logs de producción que no aparezca ni la imagen ni el body del proveedor.

Riesgo: item 2 (datos a un tercero, API key), item 5 (proveedor externo y config de producción), item 6 parcial (calidad de lectura: mitigada por RN-26 y CA-20.4).
