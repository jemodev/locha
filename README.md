# Locha

**Cuaderno de gastos personal en Bolívares (Bs) y Dólares (USD)**, pensado para el día a día en Venezuela.

Locha te permite registrar gastos en segundos —incluso sin conexión—, convertirlos automáticamente a USD usando la tasa oficial del BCV, escanear recibos con IA y revisar tu consumo mensual desde el teléfono como una PWA instalable.

---

## Características principales

- **Registro rápido en Bs y USD**: captura gastos con monto, moneda, categoría, método de pago y notas.
- **Métodos de pago locales**: Efectivo, Pago móvil, Tarjeta, Transferencia y USDT (Binance).
- **Tasa de cambio automática**: consulta la tasa oficial del **BCV** con respaldo automático vía **DolarApi** y opción de ingresar una tasa manual. Cada gasto guarda su equivalente en USD.
- **PWA con soporte offline**: instalable en móvil y escritorio. Los gastos registrados sin conexión se encolan localmente en IndexedDB y se sincronizan de forma idempotente al recuperar internet.
- **Escaneo de recibos con IA** *(opcional / acceso premium)*: extrae monto, moneda, fecha, categoría y notas a partir de la foto de un recibo usando **Google Gemini** o un proveedor compatible con **OpenAI**, con límite diario configurable.
- **Resumen mensual y exportación**: consulta y filtra el historial de gastos, revisa el consolidado mensual por categoría y exporta tus registros a **CSV**.
- **Autenticación y seguridad**: registro con verificación de correo y cupo configurable de usuarios, autenticación en dos pasos (**2FA / TOTP**) y soporte para **Passkeys (WebAuthn)** con Laravel Fortify.

---

## Stack tecnológico

| Capa | Tecnologías |
| --- | --- |
| **Backend** | PHP 8.4+ (`ext-bcmath`), Laravel 13, Laravel Fortify, Laravel Wayfinder, Resend |
| **Frontend** | React 19 (React Compiler), Inertia.js v3, TypeScript, Tailwind CSS v4, Radix UI |
| **Build & PWA** | Vite+ (`vite-plus`), `vite-plugin-pwa` (Workbox), IndexedDB (`idb`) |
| **Base de datos** | SQLite (por defecto en desarrollo), compatible con MySQL / PostgreSQL |
| **Calidad & Tests** | Pest v5 (Unit, Feature, Architecture, Browser con Playwright), Larastan, Pint, Rector |

---

## Requisitos previos

- **PHP** `>= 8.4` con extensión `bcmath`
- **Composer** `2.x`
- **Node.js** `>= 22` y **npm**
- *(Opcional)* **Laravel Herd** para servir el proyecto localmente sin configuración extra

---

## Instalación y puesta en marcha

1. **Clonar el repositorio:**

   ```bash
   git clone <url-del-repositorio>
   cd locha
   ```

2. **Ejecutar el setup inicial:**

   ```bash
   composer setup
   ```

   Este comando instala las dependencias de PHP y Node, copia `.env.example` a `.env`, genera `APP_KEY`, ejecuta las migraciones y compila los assets.

3. **Sembrar las categorías iniciales:**

   ```bash
   php artisan db:seed
   ```

4. **Iniciar el servidor de desarrollo:**

   ```bash
   composer dev
   ```

   Si usas Laravel Herd, también puedes acceder directamente mediante el dominio local configurado y ejecutar `npm run dev` para el HMR de Vite.

---

## Configuración relevante (`.env`)

Revisa [`.env.example`](.env.example) para la lista completa. Las variables propias de Locha son:

| Variable | Descripción | Valor por defecto |
| --- | --- | --- |
| `LOCHA_MAX_USERS` | Límite máximo de usuarios registrados | `100` |
| `LOCHA_RECEIPT_SCAN_ENABLED` | Habilita el escaneo de recibos con IA | `false` |
| `LOCHA_RECEIPT_PROVIDER` | Proveedor de IA para recibos (`gemini` u `openai`) | `gemini` |
| `LOCHA_RECEIPT_DAILY_LIMIT` | Límite diario de escaneos por usuario | `20` |
| `LOCHA_RECEIPT_MAX_KB` | Tamaño máximo de imagen de recibo en KB | `4096` |
| `GEMINI_API_KEY` | API key de Google Gemini (si el proveedor es `gemini`) | — |
| `OPENAI_API_KEY` | API key de OpenAI o endpoint compatible (si es `openai`) | — |
| `RESEND_API_KEY` | API key de Resend para envío de correos transaccionales | — |

---

## Comandos Artisan propios

- **Crear cuenta inicial de propietario** *(solo si aún no existen usuarios)*:

  ```bash
  php artisan owner:create
  ```

- **Gestionar acceso premium** *(habilita el escaneo de recibos con IA)*:

  ```bash
  php artisan user:premium usuario@ejemplo.com --days=30
  php artisan user:premium usuario@ejemplo.com --forever
  php artisan user:premium usuario@ejemplo.com --revoke
  ```

---

## Arquitectura del proyecto

El backend sigue un flujo explícito y tipado (`declare(strict_types=1)` y clases `final` por defecto):

- **Escritura**: `FormRequest` → `toDto()` → `Controller` → `Action::__invoke(DTO)`
- **Lectura**: `Controller` → scopes de `Eloquent Builder` / servicios de filtrado → `Inertia::render()` con `JsonResource`

Estructura principal:

```text
app/
├── Actions/              # Casos de uso (Expense, Rates, Receipts, User, Owner, Fortify)
├── Console/Commands/     # Comandos Artisan (owner:create, user:premium)
├── DataTransferObjects/  # DTOs readonly
├── Enums/                # Currency, PaymentMethod, RateMode, RateSource
├── Http/                 # Controllers, FormRequests, Resources
├── Models/               # Expense, Category, ExchangeRate, User + Builders & Concerns
├── Policies/             # Autorización por propietario y acceso premium
├── Receipts/             # Contrato y extractores IA (Gemini, OpenAI)
└── Services/             # Servicios de consulta y filtrado
resources/js/
├── pages/                # Vistas Inertia (expenses, auth, settings)
└── components/           # Componentes React y UI (Radix + Tailwind)
```

---

## Testing y calidad de código

| Comando | Qué ejecuta |
| --- | --- |
| `composer test:fast` | Suite de tests Pest (sin cobertura) |
| `composer test:arch` | Tests de arquitectura |
| `composer test` | Suite completa con cobertura (`coverage.xml`) |
| `composer qa` | Pipeline completo backend: Rector (`--dry-run`), Pint, PHPStan y Pest |
| `composer ci:check` | Verificación de CI: `npm run check`, `npm run types:check` y `composer test` |
| `npm run check` | Linter y formateo frontend (Vite+) |
| `npm run types:check` | Verificación de tipos TypeScript (`tsc --noEmit`) |

---

## Licencia

Este proyecto se distribuye bajo la licencia **MIT** (según lo declarado en [`composer.json`](composer.json)).
