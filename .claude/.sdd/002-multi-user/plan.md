# Plan 002 — Registro abierto con datos aislados y email (Locha)

> Spec: `spec.md` · Convenciones: `AGENTS.md` y `.ai/docs/` · Fecha: 2026-12-13
> Proceso: tarea a tarea, **una tarea, un commit**, cerrada solo con `composer qa` en verde.

## 1. Visión de conjunto

Primero se aíslan los datos y después se abre la puerta: ningún commit habilita el registro mientras exista una consulta o escritura de gastos sin acotar por usuario. Orden: aislamiento → registro → email → cola offline. Cada tarea deja la app funcionando y es revertible por sí sola.

## 2. Decisiones transversales

| Tema | Decisión |
|---|---|
| Propiedad del gasto | `user_id` viene siempre de `$request->user()` en el `toDto()` del FormRequest; nunca del payload (RN-12). |
| Acotar lecturas | Scope `ExpenseBuilder::forUser(User)` (`.ai/docs/architecture/filters.md` / `authorization.md`). Services y Actions de lectura reciben el `User` como parámetro; sin `auth()` dentro del dominio. |
| Autorizar escrituras | `ExpensePolicy` (`update`, `delete`) con `Expense::isOwnedBy(User)`. Rutas sin payload → middleware `can`; `update` → `authorize()` de `UpdateExpenseRequest`. |
| Idempotencia | Índice único `(user_id, client_uuid)`; búsqueda en `CreateExpenseAction` por ambos campos (RN-15). |
| Migración de datos | Una sola migración: agrega `user_id` nullable → asigna al primer usuario → NOT NULL + FK + índice compuesto. Falla si hay gastos sin usuarios (RN-20). `down()` simétrico. Riesgo item 1: respaldo antes de producción. |
| Registro | Fortify `Features::registration()` + `App\Actions\Fortify\CreateNewUser` (contrato `CreatesNewUsers`), pantalla `auth/register.tsx`. |
| Anti-bots | Sin dependencias: honeypot + marca de tiempo cifrada (`Crypt`) validadas en `CreateNewUser`, y `RateLimiter` `register` (3/hora por IP) aplicado a `POST /register`. |
| Tope de usuarios | `config/locha.php` → `max_users` (`LOCHA_MAX_USERS`, por defecto 100). `env()` solo en `config/`. |
| Email | Driver `resend` de Laravel Mail (dependencia `resend/resend-php`, **requiere aprobación**). Sin capa propia (RN-22). Tests con `Notification::fake()`; nunca se llama a Resend. |
| Cola offline | `clear()` en `resources/js/lib/offline-queue.ts`, llamado desde el cierre de sesión (RN-21). |
| Cierre de tarea | `composer qa` en verde (+ `npm run types` y `npm run build` si se toca frontend) → commit Conventional Commits. |

## 3. Bloques y orden

| Bloque | Tareas | Cubre |
|---|---|---|
| A. Aislamiento de datos | T01–T04 | HU-12, HU-15, RN-12–15, RN-20 |
| B. Registro abierto | T05–T07 | HU-13, HU-14, RN-16–18 |
| C. Email | T08–T09 | HU-16, HU-17, RN-19, RN-22–24 |
| D. Offline | T10 | RN-21 |

## 4. Grafo de dependencias

```
T01 → T02
T01 → T03
T01 → T04
T02 + T03 + T04 → T05 → T06
T05 → T07
T08 → T09 (requiere T05)
T10 (independiente; se cierra al final)
```

El orden numérico T01…T10 respeta este grafo; se ejecuta secuencialmente. **T05 no se empieza hasta cerrar T02–T04**: abrir el registro antes del aislamiento expone los gastos.

## 5. Tareas

| ID | Commit | Bloque |
|---|---|---|
| T01 | `feat(expenses): add expense ownership` | A |
| T02 | `feat(expenses): assign new expenses to the current user` | A |
| T03 | `feat(expenses): scope expense reads to the current user` | A |
| T04 | `feat(expenses): authorize expense edit and delete` | A |
| T05 | `feat(auth): enable user registration` | B |
| T06 | `feat(auth): protect registration against bots` | B |
| T07 | `feat(auth): cap registered users` | B |
| T08 | `chore(mail): configure Resend mailer` | C |
| T09 | `test(auth): cover email verification and password reset` | C |
| T10 | `feat(pwa): clear offline queue on logout` | D |

## 6. Verificación final

Tras T10: suite completa (incluye navegador), `composer qa` + skill `qa` (Sonar con 0 issues).

Antes de activar en producción (manual):
1. Respaldo de la base (migración de T01, riesgo item 1).
2. Dominio verificado en Resend (SPF y DKIM), `MAIL_MAILER=resend`, `RESEND_API_KEY`, `MAIL_FROM_ADDRESS`.
3. CA-16.4: el email de verificación llega a una casilla real y no cae en spam.
4. `LOCHA_MAX_USERS` definido.
