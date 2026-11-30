# Plan 001 — Libreta de gastos en Bs y USD (Locha)

> Spec: `spec.md` · Convenciones: `AGENTS.md` y `.ai/docs/` · Fecha: 2026-11-30
> Proceso: tarea a tarea, **una tarea, un commit**, cerrada solo con `composer qa` en verde.

## 1. Visión de conjunto

Se construye de abajo hacia arriba: acceso → modelo de dominio → tasas → creación de gastos → lectura/edición → PWA y modo sin conexión. Cada tarea deja la app funcionando y es revertible por sí sola (migraciones con `down()` simétrico).

## 2. Decisiones transversales

| Tema | Decisión |
|---|---|
| Dependencias nuevas (aprobadas) | `vite-plugin-pwa`, `idb`, `pestphp/pest-plugin-browser`. Cada una se instala en la primera tarea que la necesita. |
| Zona horaria | `config/app.php` → `timezone = America/Caracas` ("hoy" y meses). |
| Resolución de tasa | Única, en servidor. El cliente envía `rate_mode` = `auto` \| `last_known` \| `manual` (+ `exchange_rate` solo si `manual`). `auto` → RN-6 (si la fecha es hoy, obtención bajo demanda RN-5); `last_known` → último `ExchangeRate` conservando su `source`; `manual` → `rate_source = manual`. Mismo camino para el formulario online y la sincronización offline (RN-7). |
| `amount_usd` | Nunca se acepta del cliente (CA-2.5). Lo calcula `ExpenseAmountService` (RN-3/RN-4) con BcMath, half-up a 2 decimales. |
| Tasa propuesta por fecha | Prop `Inertia::optional()` recargada con partial reload (`only: ['proposedRate']`). Sin JSON en rutas Inertia. |
| Sincronización offline | Endpoint JSON dedicado (no Inertia) con Resource; reutiliza FormRequest y Action de creación. |
| Formato venezolano (RN-9) | Un helper TS `resources/js/lib/money.ts` (parse/format); un formateador PHP solo para el CSV. |
| HTTP externo | `Illuminate\Http\Client\Factory` inyectado, timeouts en `config/services.php`, `Http::fake()` con ok / 5xx / `failedConnection()` (CA-T.5). |
| Rutas en el front | Wayfinder (`@/actions`, `@/routes`). |
| Cierre de tarea | `composer qa` en verde (+ `npm run types` y `npm run build` si se toca frontend) → commit Conventional Commits. |

## 3. Bloques y orden

| Bloque | Tareas | Cubre |
|---|---|---|
| A. Acceso | T01–T02 | HU-1, RN-11 |
| B. Modelo de dominio | T03–T06 | §3 (Category, ExchangeRate, Expense, enums) |
| C. Tasas | T07–T08 | RN-5, HU-8 (backend) |
| D. Crear gasto | T09–T13 | HU-2, HU-3, HU-5, HU-8 (UI), RN-1/3/4/6 |
| E. Leer, exportar, editar | T14–T19 | HU-4, HU-6, HU-7, HU-11, CA-T.x |
| F. PWA y sin conexión | T20–T22 | HU-9, HU-10, RN-7 |

## 4. Grafo de dependencias

```
T01 → T02
T03 → T04 → T06
T03 → T05 → T06
T05 → T07 → T08
T06 + T08 → T09 → T10 → T11 → T12 → T13
T11 → T14 → T15
T14 → T16 → T19
T13 + T14 → T17 → T18
T12 → T20
T10 → T21 → T22 (requiere T20)
```

El orden numérico T01…T22 respeta este grafo; se ejecuta secuencialmente.

## 5. Tareas

| ID | Commit | Bloque |
|---|---|---|
| T01 | `feat(auth): disable public registration` | A |
| T02 | `feat(auth): add owner creation command` | A |
| T03 | `feat(expenses): add domain enums and business timezone` | B |
| T04 | `feat(expenses): add Category model and seeder` | B |
| T05 | `feat(rates): add ExchangeRate model` | B |
| T06 | `feat(expenses): add Expense model` | B |
| T07 | `feat(rates): fetch rates from BCV and DolarApi` | C |
| T08 | `feat(rates): resolve today's rate on demand` | C |
| T09 | `feat(expenses): calculate USD amount` | D |
| T10 | `feat(expenses): add create expense action` | D |
| T11 | `feat(expenses): expose record screen endpoints` | D |
| T12 | `feat(ui): add record expense screen` | D |
| T13 | `feat(ui): add date and rate override on record screen` | D |
| T14 | `feat(expenses): add monthly expenses list` | E |
| T15 | `feat(expenses): export month to CSV` | E |
| T16 | `feat(expenses): add monthly summary` | E |
| T17 | `feat(expenses): edit expense` | E |
| T18 | `feat(expenses): delete expense` | E |
| T19 | `feat(ui): add desktop two-column layout` | E |
| T20 | `feat(pwa): make app installable with offline shell` | F |
| T21 | `feat(expenses): add idempotent sync endpoint` | F |
| T22 | `feat(pwa): add offline expense queue` | F |

## 6. Verificación final

Tras T22: suite completa (incluye navegador), `composer qa` + skill `qa` (Sonar con 0 issues). Manual: instalabilidad Lighthouse (CA-9.2) y botón Borrar rojo al final (CA-7.3).
