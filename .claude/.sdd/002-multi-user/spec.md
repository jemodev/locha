# Spec 002 — Registro abierto con datos aislados y email (Locha)

> Estado: borrador para revisión · Fecha: 2026-12-13 · Alcance: abrir la app a usuarios puntuales (50–100)
> Convenciones de implementación: `AGENTS.md` y `.ai/docs/` (no se repiten aquí).
> **Reemplaza** de la spec 001: §2 (actor único), §8.4 (`Expense` sin `user_id`), RN-11 y CA-1.5 (registro deshabilitado). El resto de la spec 001 sigue vigente; donde dice "owner" se lee "usuario autenticado" respecto de sus propios gastos.

## 1. Objetivo

Abrir el registro de Locha para que cualquier persona cree su cuenta, de forma que cada usuario vea, exporte, edite y borre **solo sus propios gastos**, con el registro protegido contra bots, con un tope de usuarios, y con verificación de email y recuperación de clave enviadas por Resend.

## 2. Actores

| Actor | Descripción |
|---|---|
| `owner` | Usuario existente creado con `owner:create`. Usa la app como cualquier usuario. Sus gastos actuales pasan a ser suyos. |
| `usuario` | Persona que se registró. Usa la app igual que el owner, sobre sus propios gastos. |
| `visitante` | Sin sesión. Puede registrarse mientras haya cupo. |

No hay roles: owner y usuario tienen los mismos permisos sobre sus datos.

## 3. Entidades

### 3.1 `Expense` (cambio)

| Campo | Regla |
|---|---|
| `user_id` | Nuevo. Obligatorio, FK a `users`, borrado en cascada con el usuario. |
| `client_uuid` | Deja de ser único global: único por `(user_id, client_uuid)`. |

### 3.2 Sin cambios

`Category` y `ExchangeRate` siguen siendo globales y compartidos: los renglones son fijos (spec 001 §10) y la tasa del BCV es la misma para todos.

## 4. Historias de usuario

**HU-12 — Aislamiento.** Como usuario, quiero ver solo mis gastos en Anotar, Gastos, Mes y CSV, y que nadie más pueda verlos, editarlos ni borrarlos.

**HU-13 — Registrarme.** Como visitante, quiero crear mi cuenta con nombre, email y clave, y usar la app tras verificar mi email.

**HU-14 — Registro sin bots.** Como owner, quiero que el registro rechace envíos automatizados, para no llenar la app de cuentas falsas.

**HU-15 — Conservar mis gastos.** Como owner, quiero que los gastos que ya registré queden asignados a mi cuenta al aplicar este cambio.

**HU-16 — Verificar mi email.** Como usuario recién registrado, quiero recibir un email para verificar mi cuenta, y poder pedir que me lo reenvíen, antes de usar la app.

**HU-17 — Recuperar mi clave.** Como usuario, quiero pedir un enlace por email para restablecer mi clave si la olvido.

## 5. Reglas de negocio

- **RN-12 — Propiedad.** Todo `Expense` pertenece a un usuario. Se asigna al usuario autenticado al crearlo (formulario y sincronización offline); nunca se acepta `user_id` desde el cliente.
- **RN-13 — Lectura acotada.** Toda consulta de gastos (lista de Anotar, Gastos, totales por renglón, Mes y CSV) se filtra por el usuario autenticado.
- **RN-14 — Escritura autorizada.** Editar, actualizar y borrar un gasto exige que pertenezca al usuario autenticado; si no, responde 403 y el gasto no cambia.
- **RN-15 — Idempotencia por usuario.** La idempotencia de `client_uuid` (RN-7) se evalúa dentro del usuario: reenviar un `client_uuid` propio devuelve el gasto existente sin modificarlo; un `client_uuid` que existe en otro usuario nunca expone ni modifica ese gasto.
- **RN-16 — Registro abierto.** El registro de Fortify se habilita en `/register` con nombre, email, clave y confirmación de clave.
- **RN-17 — Protección anti-bots.** Todo envío de registro pasa tres barreras, sin dependencias nuevas ni servicios externos:
  1. **Honeypot:** un campo oculto que una persona no ve ni llena; si llega con valor, se rechaza.
  2. **Tiempo mínimo:** el formulario lleva la marca de tiempo (firmada por el servidor) de cuándo se mostró; un envío en menos de 3 segundos, sin marca o con marca alterada se rechaza.
  3. **Throttle:** como máximo 3 registros por IP por hora.

  Un rechazo por honeypot o tiempo responde con un error genérico y no crea usuario ni revela qué barrera falló.
- **RN-18 — Tope de usuarios.** El registro se cierra cuando la cantidad de usuarios alcanza `LOCHA_MAX_USERS` (por defecto, 100). Con el cupo lleno, `GET /register` muestra "Registro cerrado" y `POST /register` no crea usuario.
- **RN-19 — Email verificado.** Las rutas de la app siguen exigiendo email verificado (`verified`, como hoy). Al registrarse, el usuario recibe el email de verificación de Fortify y, hasta verificar, solo ve la pantalla de verificación, que permite reenviarlo (con throttle). El owner existente ya está verificado (`owner:create`).
- **RN-22 — Proveedor de email.** El envío usa el mailer de Laravel con el driver `resend` en producción (`MAIL_MAILER=resend`, `RESEND_API_KEY` en `config/services.php`). No se crea una capa propia de envío: Laravel Mail ya abstrae el proveedor, y cambiarlo es cambiar `MAIL_MAILER`. En local y tests se usa `log`/`array`; ningún test llama a Resend.
- **RN-23 — Recuperación de clave.** "Olvidé mi clave" (Fortify `resetPasswords`, ya activo) envía el enlace por el mismo mailer. La respuesta no revela si el email existe.
- **RN-24 — Remitente.** Los emails salen desde una dirección del dominio verificado en Resend (`MAIL_FROM_ADDRESS`), con nombre `Locha`.
- **RN-20 — Migración de datos existentes.** Los gastos existentes se asignan al primer usuario (el owner). Si hay gastos y no existe ningún usuario, la migración falla sin cambiar nada.
- **RN-21 — Cola offline por usuario.** Al cerrar sesión se vacía la cola de pendientes del dispositivo, para que los pendientes de un usuario no se sincronicen con la sesión de otro.

## 6. Criterios de aceptación

### HU-12 — Aislamiento
- **CA-12.1** Dados gastos de A y de B en noviembre 2026, cuando A abre Gastos de noviembre, entonces ve solo los suyos.
- **CA-12.2** Dado el mismo escenario, cuando A abre Mes y Anotar, entonces los totales por renglón y del mes suman solo sus `amount_usd`.
- **CA-12.3** Dado el mismo escenario, cuando A exporta el CSV de noviembre, entonces el archivo contiene solo sus gastos.
- **CA-12.4** Dado un gasto de B, cuando A pide editarlo, actualizarlo o borrarlo, entonces responde 403 y el gasto de B no cambia.
- **CA-12.5** Cuando A guarda un gasto (formulario o sincronización), entonces se crea con `user_id = A`, aunque el payload incluya otro `user_id`.
- **CA-12.6** Dado un gasto de B con `client_uuid = X`, cuando A sincroniza un gasto con `client_uuid = X`, entonces se crea un gasto nuevo de A y la respuesta no contiene datos del gasto de B.
- **CA-12.7** Dado un gasto propio de A con `client_uuid = X`, cuando A reenvía `X`, entonces no se crea otro ni se modifica (RN-7 se mantiene).

### HU-13 — Registrarme
- **CA-13.1** Cuando un visitante envía nombre, email nuevo, clave válida y confirmación, pasando las barreras de RN-17, entonces se crea el usuario, queda autenticado y llega a la pantalla de verificación de email (HU-16).
- **CA-13.2** Cuando el email ya existe o la clave no cumple las reglas, entonces se muestran los errores de validación y no se crea usuario.
- **CA-13.3** La pantalla Clave enlaza a la de registro, y la de registro enlaza a Clave.

### HU-14 — Registro sin bots
- **CA-14.1** Cuando el envío trae el honeypot con valor, entonces no se crea usuario y se muestra el error genérico.
- **CA-14.2** Cuando el envío llega antes de 3 segundos desde que se mostró el formulario, sin marca de tiempo o con la marca alterada, entonces no se crea usuario y se muestra el error genérico.
- **CA-14.3** Cuando una IP hace un cuarto registro dentro de la misma hora, entonces responde 429 y no se crea usuario.
- **CA-14.4** Dado que hay `LOCHA_MAX_USERS` usuarios, cuando un visitante abre `/register`, entonces ve "Registro cerrado"; y cuando envía el formulario, no se crea usuario.

### HU-16 — Verificar mi email
- **CA-16.1** Cuando un visitante se registra (CA-13.1), entonces se envía una notificación de verificación a su email y, al abrir Anotar, es redirigido a la pantalla de verificación.
- **CA-16.2** Cuando abre el enlace firmado de verificación, entonces `email_verified_at` queda asignado y entra a Anotar.
- **CA-16.3** Cuando pide reenviar la verificación, entonces se envía otra notificación; un exceso de pedidos responde 429.
- **CA-16.4** Con `MAIL_MAILER=resend` y `RESEND_API_KEY` configurada, el email de verificación llega a una casilla real y no cae en spam. (manual, en producción)

### HU-17 — Recuperar mi clave
- **CA-17.1** Cuando un usuario pide recuperar la clave con su email, entonces se envía la notificación de restablecimiento.
- **CA-17.2** Cuando se pide con un email que no existe, entonces la respuesta es la misma que en CA-17.1 y no se envía nada.
- **CA-17.3** Cuando abre el enlace y envía una clave nueva válida, entonces puede entrar con la clave nueva y no con la anterior.

### HU-15 — Conservar mis gastos
- **CA-15.1** Dados gastos existentes y un único usuario, cuando se ejecuta la migración, entonces todos los gastos quedan con ese `user_id`.
- **CA-15.2** Dados gastos existentes y ningún usuario, cuando se ejecuta la migración, entonces falla y los datos no cambian.
- **CA-15.3** El `down()` de la migración elimina `user_id` y restaura el índice único global de `client_uuid`. (Si al revertir hay `client_uuid` repetidos entre usuarios, el `down()` falla sin borrar datos.)

### Offline
- **CA-21.1** Dados pendientes en la cola del dispositivo, cuando el usuario cierra sesión, entonces la cola queda vacía. (navegador)

## 7. Supuestos (pendientes de confirmación)

1. Honeypot + tiempo mínimo + throttle es suficiente para 50–100 usuarios. Si aparecen bots que lo pasan, se agrega Cloudflare Turnstile (gratis, requiere claves y una llamada HTTP de verificación).
2. Tope por defecto: 100 usuarios, incluido el owner.
3. Una cuenta sin verificar ocupa cupo de `LOCHA_MAX_USERS`. No se borran cuentas sin verificar automáticamente.
4. Vaciar la cola al cerrar sesión es aceptable: si hay pendientes sin sincronizar, se pierden. (Alternativa: bloquear el cierre de sesión mientras haya pendientes.)
5. Al borrar una cuenta (ajustes del starter kit), sus gastos se borran en cascada.
6. Se agrega la dependencia `resend/resend-php` (driver oficial de Laravel). Requiere aprobación según `AGENTS.md`.
7. El dominio de envío se verifica en Resend (registros DNS SPF y DKIM) antes de activar el registro en producción.
8. Los emails se envían sin cola (síncronos) mientras el volumen sea bajo; si Resend falla, el registro igual crea la cuenta y el usuario puede reenviar la verificación.

## 8. Fuera de alcance

Emails propios de la app (resúmenes, avisos), plantillas de email personalizadas, capa propia de envío sobre Laravel Mail, seguimiento de entregas y rebotes, mailer de respaldo (`failover`), CAPTCHA de terceros, panel admin, roles, compartir gastos entre usuarios, renglones por usuario, lista de espera cuando el cupo está lleno.

## 9. Riesgo

- Migración sobre datos guardados (`expenses`): riesgo item 1. Se respalda la base antes de aplicar en producción.
- Dependencia nueva y configuración de producción (Resend, DNS): riesgo item 5.
- Autorización, acotado de consultas y registro público: riesgo item 2. Cada lectura y escritura de gastos lleva su test de aislamiento (CA-12.x) y cada barrera anti-bots su test (CA-14.x).
