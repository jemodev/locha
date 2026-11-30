# Spec 001 — Libreta de gastos en Bs y USD (Locha)

> Estado: borrador para revisión · Fecha: 2026-11-30 · Alcance: MVP
> Convenciones de implementación: `AGENTS.md` y `.ai/docs/` (no se repiten aquí).

## 1. Objetivo

Permitir al owner anotar en segundos cada gasto diario en bolívares o dólares, convertido a USD con la tasa oficial del BCV del día, y consultar totales por mes y por renglón que no cambian cuando cambia la tasa.

## 2. Actor

| Actor | Descripción |
|---|---|
| `owner` | Único usuario de la aplicación (modelo `User` existente, Fortify). Entra con email y clave, anota, edita, borra y exporta sus gastos. No existe registro público: el owner se crea por seeder/comando. |

No hay roles ni otros usuarios. Toda ruta de la aplicación (salvo la pantalla Clave) exige sesión autenticada.

## 3. Glosario y entidades

### 3.1 `Category` (renglón)

| Campo | Regla |
|---|---|
| `name` | Obligatorio, único. |
| `slug` | Obligatorio, único, derivado de `name`. |

Renglones precargados por seeder (en este orden):

| name | slug |
|---|---|
| Mercado | `mercado` |
| Comida fuera | `comida-fuera` |
| Vehículo | `vehiculo` |
| Servicios | `servicios` |
| Salud | `salud` |
| Hogar | `hogar` |
| Ocio | `ocio` |
| Educación | `educacion` |
| Otros | `otros` |

No hay pantalla para crear, editar ni borrar renglones en este MVP.

### 3.2 `Expense` (gasto)

| Campo | Tipo / precisión | Regla |
|---|---|---|
| `amount` | decimal(15,2) | Obligatorio, > 0. Monto en la moneda original. |
| `currency` | enum `VES` \| `USD` | Obligatorio. |
| `exchange_rate` | decimal(15,4) | Obligatorio, > 0. Bs por USD aplicados a este gasto. |
| `rate_source` | enum `bcv` \| `fallback` \| `manual` | Obligatorio. Origen de `exchange_rate`. |
| `amount_usd` | decimal(15,2) | Calculado y guardado al crear/editar (reglas RN-3 y RN-4). Nunca lo envía el cliente como valor de confianza. |
| `category_id` | FK → `Category` | Obligatorio. |
| `payment_method` | enum (ver 3.4) | Obligatorio. |
| `spent_on` | date | Obligatorio. No puede ser posterior a hoy (zona `America/Caracas`). |
| `notes` | string, nullable | Opcional, máx. 500 caracteres. |
| `client_uuid` | uuid, único | Obligatorio. Generado por el cliente; identifica el gasto de forma idempotente (RN-7). |

### 3.3 `ExchangeRate` (tasa diaria cacheada)

| Campo | Tipo / precisión | Regla |
|---|---|---|
| `date` | date, única | Fecha de vigencia de la tasa. |
| `rate` | decimal(15,4) | Bs por USD, > 0. La tasa publicada (8 decimales) se redondea a 4. |
| `source` | enum `bcv` \| `fallback` | Fuente que la proporcionó. Las tasas manuales NO se guardan en esta tabla. |

### 3.4 `payment_method` (enum fijo, no editable desde la app)

| Valor técnico | Etiqueta |
|---|---|
| `cash` | Efectivo |
| `mobile_payment` | Pago móvil |
| `card` | Tarjeta |
| `transfer` | Transferencia |
| `usdt_binance` | USDT (Binance) |

### 3.5 Fuentes de tasa

| Fuente | `source` | Uso |
|---|---|---|
| BCV (bcv.org.ve) | `bcv` | Primaria. |
| DolarApi (ve.dolarapi.com, cotización "oficial") | `fallback` | Respaldo cuando el BCV falla. |
| Owner | `manual` | Solo cuando ambas fallan o el owner sobrescribe. |

## 4. Historias de usuario

**HU-1 — Clave y Recordarme.** Como owner, quiero entrar con mi email y clave, y marcar "Recordarme", para que la app instalada abra directo en Anotar sin pedirme la clave cada vez.

**HU-2 — Anotar.** Como owner, quiero escribir un monto grande, elegir Bs o $ y ver al instante su equivalente a la tasa del día, para registrar un gasto con un solo botón "Guardar".

**HU-3 — Renglón y método de pago.** Como owner, quiero elegir el renglón y el método de pago con botones, para clasificar el gasto sin escribir.

**HU-4 — Total del mes.** Como owner, quiero ver el total del mes en USD, la proporción por renglón y el detalle por renglón, para saber en qué se me va el dinero.

**HU-5 — Cambiar fecha o tasa al anotar.** Como owner, quiero un ícono de calendario que me deje cambiar la fecha o la tasa de un gasto nuevo, para anotar gastos atrasados sin estorbar el registro normal.

**HU-6 — Editar.** Como owner, quiero editar un gasto (incluida su fecha y su tasa, con opción de escribirla a mano), para corregir errores; el USD se recalcula solo en ese gasto.

**HU-7 — Borrar.** Como owner, quiero borrar un gasto tras confirmarlo, para eliminar registros equivocados.

**HU-8 — Tasa sin fuentes.** Como owner, quiero que, si el BCV y el respaldo fallan, se me ofrezca la última tasa conocida o escribir una a mano, para no quedarme sin poder anotar.

**HU-9 — PWA instalable.** Como owner, quiero instalar la app en mi teléfono y escritorio, para abrirla como una app nativa.

**HU-10 — Registro sin conexión.** Como owner, quiero anotar gastos sin conexión y que se sincronicen solos al volver la señal, sin duplicarse, y ver cuántos y cuáles faltan por sincronizar.

**HU-11 — Exportar CSV.** Como owner, quiero exportar a CSV los gastos del mes que estoy viendo, para analizarlos fuera de la app.

## 5. Pantallas (referencia)

| # | Pantalla | HU |
|---|---|---|
| 0 | Clave: email, clave, "Recordarme". | 1 |
| 1 | Anotar (inicio): monto grande, cambio Bs/$, equivalente a la tasa del día visible siempre en la cabecera, botones de renglón y de método de pago, botón "Guardar", ícono de calendario (fecha/tasa). | 2, 3, 5 |
| 2 | Gastos: lista del mes navegable agrupada por día, con la tasa del día en el encabezado del grupo; etiqueta "PAGADO EN $" en gastos con `currency = USD`; botón CSV siempre visible. | 11 |
| 3 | Mes: total del mes en USD, barra de proporción por renglón, lista por renglón y nota de por qué los meses pasados no cambian. | 4 |
| 4 | Editar: todos los campos del gasto, fecha, tasa del BCV de ese día e interruptor de tasa manual; "Borrar" abajo, en rojo, con confirmación. | 6, 7 |
| 5 | Sin conexión / sin tasa: aviso con el número de gastos pendientes; si fallan las dos fuentes, ofrecer última tasa conocida o tasa manual; lista de gastos pendientes en el dispositivo. | 8, 10 |
| 6 | Escritorio: misma app; formulario a la izquierda; a la derecha totales por renglón y tabla con Bs, tasa y USD. En ancho menor se apila. | 2, 4 |

## 6. Reglas de negocio

- **RN-1 — Snapshot inmutable.** Todo gasto guarda `amount`, `currency`, `exchange_rate`, `rate_source` y `amount_usd`. `amount_usd` nunca se recalcula después, salvo que el owner edite ese gasto.
- **RN-2 — Totales sobre lo guardado.** Los totales (mes, renglón) son la suma de `amount_usd` guardados; un cambio de tasa no altera meses pasados.
- **RN-3 — Gasto en USD.** Si `currency = USD`, `amount_usd = amount` y la tasa se guarda solo como referencia. Un pago `usdt_binance` se registra con `currency = USD` y se valora 1 USDT = 1 USD.
- **RN-4 — Gasto en VES.** Si `currency = VES`, `amount_usd = amount / exchange_rate`, redondeado a 2 decimales (half-up).
- **RN-5 — Obtención de la tasa del día.** La tasa se obtiene solo bajo demanda: cuando se necesita la tasa de hoy (zona `America/Caracas`) y no existe `ExchangeRate` para hoy, se consulta el BCV; si falla, DolarApi (`source = fallback`). La tasa obtenida se cachea en `ExchangeRate` y no se vuelve a consultar ese día. Si fallan ambas, no se crea `ExchangeRate` y el owner elige entre la última tasa conocida (conserva el `source` de esa tasa) o una manual (`rate_source = manual`). Toda llamada externa tiene timeout explícito; el error del tercero nunca se muestra crudo.
- **RN-6 — Tasa propuesta por fecha.** Elegir o cambiar la fecha de un gasto propone la tasa vigente para esa fecha: el `ExchangeRate` más reciente con `date ≤ spent_on` (en fines de semana y feriados rige la última publicada). Si no existe ninguno, se exige tasa manual. El owner siempre puede sobrescribirla a mano (`rate_source = manual`).
- **RN-7 — Registro sin conexión.** Un gasto creado sin conexión se guarda en el dispositivo (IndexedDB) y se sincroniza automáticamente al volver la conexión. El dispositivo muestra un equivalente estimado con la última tasa conocida en el dispositivo; al sincronizar, el servidor aplica RN-6 sobre `spent_on`, salvo que el owner haya escrito una tasa manual, que se respeta. `client_uuid` hace la sincronización idempotente: reenviar un gasto ya recibido no crea otro ni lo modifica. Solo la creación funciona sin conexión; editar, borrar, ver Mes y exportar requieren conexión.
- **RN-8 — CSV.** El CSV exporta los gastos del mes visible en Gastos, ordenados por `spent_on`, con columnas: fecha, renglón, método de pago, monto, moneda, tasa, fuente de tasa y USD.
- **RN-9 — Formato venezolano.** Montos y tasas se muestran con coma decimal y punto de miles (`1.245,60`; tasa `36,5000`). La entrada de montos y tasas en pantalla acepta coma decimal.
- **RN-10 — Borrado definitivo.** Borrar un gasto lo elimina físicamente tras confirmación explícita. (Consecuencia aceptada: si un `client_uuid` borrado vuelve a sincronizarse desde un dispositivo, se recrea.)
- **RN-11 — Sin registro público.** El registro de usuarios de Fortify queda deshabilitado; el owner se crea por seeder/comando.

## 7. Criterios de aceptación

Formato: *Dado / Cuando / Entonces*. Todos verificables con tests automatizados (feature, unit o navegador) salvo los marcados (manual).

### HU-1 — Clave y Recordarme
- **CA-1.1** Dado un visitante sin sesión, cuando abre cualquier ruta de la app, entonces es redirigido a la pantalla Clave.
- **CA-1.2** Dado el owner, cuando envía email y clave correctos con "Recordarme" marcado, entonces queda autenticado, se emite la cookie de recordar sesión y llega a Anotar.
- **CA-1.3** Dada una sesión recordada, cuando la sesión de navegador expira y el owner vuelve a abrir la app, entonces entra directo a Anotar sin pedir la clave.
- **CA-1.4** Cuando se envían credenciales incorrectas, entonces se muestra un error de validación genérico y no se autentica.
- **CA-1.5** Cuando se pide la ruta de registro (`/register`, GET o POST), entonces responde 404 y no se crea ningún usuario.

### HU-2 — Anotar
- **CA-2.1** Dada la tasa de hoy `36,5000` (bcv), cuando el owner guarda `245,60` en Bs, entonces se crea un `Expense` con `amount = 245.60`, `currency = VES`, `exchange_rate = 36.5000`, `rate_source = bcv`, `amount_usd = 6.73`.
- **CA-2.2** Dada la misma tasa, cuando guarda `10` en $, entonces `amount_usd = 10.00`, `exchange_rate = 36.5000` y `currency = USD`.
- **CA-2.3** Mientras el owner escribe el monto, el equivalente calculado se actualiza en pantalla, y la tasa del día está visible en la cabecera en todo momento.
- **CA-2.4** Cuando se intenta guardar con monto vacío, 0 o negativo, sin renglón o sin método de pago, entonces no se crea el gasto y se muestra el error del campo.
- **CA-2.5** Cuando el cliente envía un `amount_usd` arbitrario, entonces el servidor lo ignora y guarda el calculado por RN-3/RN-4.
- **CA-2.6** Tras guardar, el formulario queda listo para un nuevo gasto con fecha de hoy y se muestra confirmación.

### HU-3 — Renglón y método de pago
- **CA-3.1** Anotar muestra un botón por cada uno de los 9 renglones del seeder y uno por cada uno de los 5 métodos de pago.
- **CA-3.2** Cuando se envía un `category_id` inexistente o un `payment_method` fuera del enum, entonces responde con error de validación.
- **CA-3.3** Ejecutar el seeder dos veces no duplica renglones.

### HU-4 — Total del mes
- **CA-4.1** Dados gastos en noviembre con `amount_usd` 6,73 + 10,00 + 3,27, cuando el owner abre Mes de noviembre, entonces el total es `20,00` USD.
- **CA-4.2** El total por renglón es la suma de `amount_usd` de ese renglón en el mes, y la barra muestra la proporción de cada renglón sobre el total.
- **CA-4.3** Dado un mes cerrado, cuando se cachea una tasa nueva o distinta, entonces su total no cambia.
- **CA-4.4** Un mes sin gastos muestra total `0,00` y un estado vacío, sin errores.
- **CA-4.5** La pantalla incluye la nota explicativa de por qué los meses pasados no cambian.

### HU-5 — Cambiar fecha o tasa al anotar
- **CA-5.1** Dados `ExchangeRate` del viernes `36,5000` y ninguno del sábado, cuando el owner elige el sábado como fecha, entonces se propone `36,5000` con el `source` de esa tasa.
- **CA-5.2** Cuando el owner sobrescribe la tasa a mano y guarda, entonces `rate_source = manual` y `amount_usd` usa esa tasa.
- **CA-5.3** Cuando elige una fecha anterior a todo `ExchangeRate` guardado, entonces el formulario exige tasa manual.
- **CA-5.4** Cuando elige una fecha futura, entonces se rechaza con error de validación.
- **CA-5.5** Sin tocar el calendario, el gasto se guarda con fecha de hoy y la tasa de hoy.

### HU-6 — Editar
- **CA-6.1** Dado un gasto VES de `245,60` a `36,5000`, cuando el owner cambia la tasa a mano a `40,0000`, entonces `amount_usd = 6.14` y `rate_source = manual`.
- **CA-6.2** Cuando cambia la fecha, entonces se propone la tasa vigente de la nueva fecha (RN-6) y, al guardar, `amount_usd` se recalcula con la tasa final.
- **CA-6.3** Editar un gasto no modifica `amount_usd` de ningún otro gasto.
- **CA-6.4** Cuando se edita monto, moneda, renglón, método o notas, entonces `amount_usd` se recalcula según RN-3/RN-4 con la tasa del gasto.

### HU-7 — Borrar
- **CA-7.1** Cuando el owner pulsa "Borrar", entonces se pide confirmación; si cancela, el gasto sigue existiendo.
- **CA-7.2** Cuando confirma, entonces el gasto se elimina de la base de datos y deja de contar en listas, totales y CSV.
- **CA-7.3** El botón "Borrar" aparece al final de Editar y en rojo. (manual/visual)

### HU-8 — Tasa sin fuentes
- **CA-8.1** Dado que el BCV responde error 5xx o falla la conexión y DolarApi responde bien, cuando se necesita la tasa de hoy, entonces se cachea un `ExchangeRate` de hoy con `source = fallback`.
- **CA-8.2** Dado que ambas fuentes fallan (5xx o conexión), cuando el owner abre Anotar, entonces ve el aviso de sin tasa con dos opciones: usar la última tasa conocida (mostrando su valor y fecha) o escribir una manual; no se crea `ExchangeRate` de hoy.
- **CA-8.3** Cuando elige la última conocida, entonces el gasto guarda esa tasa y su `source` original; cuando escribe una manual, `rate_source = manual`.
- **CA-8.4** Con la tasa de hoy ya cacheada, no se realiza ninguna petición HTTP externa al abrir Anotar.
- **CA-8.5** Ningún mensaje al owner muestra el error crudo de la fuente externa.

### HU-9 — PWA instalable
- **CA-9.1** La app sirve un web app manifest válido (nombre, íconos, `display: standalone`, `start_url` que apunta a Anotar) y registra un service worker.
- **CA-9.2** Lighthouse marca la app como instalable en Chrome móvil y escritorio. (manual)
- **CA-9.3** Sin conexión, la app instalada abre la pantalla Anotar desde caché.

### HU-10 — Registro sin conexión
- **CA-10.1** Sin conexión, guardar un gasto lo almacena en IndexedDB con su `client_uuid` y el aviso muestra el número de pendientes (p. ej. "2 gastos por sincronizar"), con la lista de pendientes.
- **CA-10.2** Al volver la conexión, los pendientes se envían automáticamente; los aceptados por el servidor se eliminan de IndexedDB y el contador baja.
- **CA-10.3** Cuando el servidor recibe dos veces el mismo `client_uuid`, entonces existe un único `Expense` y la segunda respuesta es exitosa (idempotente) sin modificar el gasto.
- **CA-10.4** Un pendiente sin tasa manual se guarda con la tasa vigente de su `spent_on` según RN-6; uno con tasa manual conserva esa tasa y `rate_source = manual`.
- **CA-10.5** Si el servidor rechaza un pendiente por validación, queda en la lista marcado con el error y no se reintenta en bucle.
- **CA-10.6** Sin conexión, las acciones Editar, Borrar, Mes y CSV indican que requieren conexión.

### HU-11 — Exportar CSV
- **CA-11.1** Dada la vista Gastos en noviembre 2026, cuando el owner pulsa CSV, entonces descarga un archivo con solo los gastos de noviembre 2026, ordenados por fecha.
- **CA-11.2** El CSV tiene cabecera y estas columnas en orden: fecha, renglón, método de pago, monto, moneda, tasa, fuente de tasa, USD.
- **CA-11.3** Los números usan coma decimal (RN-9); separador de campos `;`; codificación UTF-8 con BOM (abre bien en Excel en español).
- **CA-11.4** Un mes sin gastos descarga un CSV solo con la cabecera.
- **CA-11.5** El botón CSV está visible en Gastos en móvil y escritorio.

### Transversales
- **CA-T.1** Gastos agrupa por día (más reciente primero) y cada grupo muestra la tasa vigente de ese día en el encabezado; los gastos `currency = USD` llevan la etiqueta "PAGADO EN $".
- **CA-T.2** Gastos navega mes a mes (por defecto, el mes actual) con controles anterior/siguiente.
- **CA-T.3** En escritorio se ve el formulario a la izquierda y totales por renglón + tabla (Bs, tasa, USD) a la derecha; por debajo del breakpoint se apila. (navegador)
- **CA-T.4** Todos los montos y tasas mostrados cumplen RN-9.
- **CA-T.5** Toda petición a BCV/DolarApi en tests usa `Http::fake()` cubriendo respuesta correcta, 5xx y fallo de conexión.

## 8. Supuestos confirmados

Confirmados por el owner el 2026-11-30; forman parte de la spec.

1. Zona horaria de negocio: `America/Caracas`; "hoy" y los meses se calculan en esa zona.
2. Un pago `usdt_binance` se registra como `currency = USD` a 1:1 (no se introduce la moneda USDT).
3. En Editar son modificables todos los campos del gasto, no solo fecha y tasa.
4. `Expense` no lleva `user_id`: con usuario único, el acceso se protege por autenticación.
5. Las funciones existentes del starter kit (2FA, passkeys, verificación de email, páginas de ajustes) se mantienen sin cambios y no forman parte de esta spec.
6. Cuando ambas fuentes fallan y se usa la última tasa conocida, el gasto conserva el `source` de esa tasa (no `manual`).

## 9. Decisiones tomadas en la elaboración

| Tema | Decisión |
|---|---|
| Renglones precargados | Mercado, Comida fuera, Vehículo, Servicios, Salud, Hogar, Ocio, Educación, Otros. |
| `payment_method` | Efectivo, Pago móvil, Tarjeta, Transferencia, USDT (Binance). |
| Fuente de respaldo | DolarApi (ve.dolarapi.com). |
| Precisión | Montos decimal(15,2); tasas decimal(15,4). |
| Registro de usuarios | Deshabilitado. |
| Pantalla Clave | Email + clave + Recordarme (login estándar de Fortify). |
| Fecha sin tasa guardada | Última tasa vigente (`date ≤ spent_on`); si no hay, manual. |
| Obtención de la tasa | Solo bajo demanda, sin scheduler. |
| Tasa de gastos offline | La resuelve el servidor al sincronizar (salvo manual). |
| Rango de Gastos/CSV | Mes navegable. |
| Borrado | Definitivo (hard delete). |
| Formato CSV | Separador `;`, coma decimal, UTF-8 con BOM (CA-11.3). |

## 10. Fuera de alcance

Multiusuario y roles, Filament y panel admin, gráficas avanzadas, presupuestos y alertas de gasto, ingresos, gastos recurrentes, adjuntar recibos, notificaciones, API pública, otras monedas además de VES y USD. Además: gestión de renglones desde la app, scheduler de tasas, histórico de tasas desde fuentes externas, edición/borrado sin conexión y recuperación de gastos borrados.

## 11. Proceso y versionado

- Desarrollo **tarea a tarea**: una tarea se toma solo cuando la anterior está cerrada.
- Una tarea está **terminada** solo cuando `composer qa` (Laravel Herd, sin Sail) está en verde y la tarea tiene su commit.
- **Una tarea, un commit**, con mensaje en Conventional Commits (`feat:`, `fix:`, `test:`, `chore:`…).
- **Trabajo reversible**: migraciones con `down()` simétrico, nada destructivo sin aprobación explícita, cada commit deja la app funcionando y puede revertirse de forma aislada.
- Esta spec no incluye plan ni tareas; se derivan en un paso posterior.
