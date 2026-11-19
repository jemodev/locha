# Arquitectura y convenciones del proyecto

Stack: Inertia (React) · Laravel Herd (sin Sail): `composer …` / `php artisan …` directos. **Escritura**: FormRequest → `toDto()` → Controller → Action `__invoke(DTO)` · **Lectura**: Controller → scopes del Builder o `Filter{Dominio}Service` → `Inertia::render()` con props vía Resource. Sin ViewModels ni modelos Base.

Convención completa en `.ai/docs/architecture/` — **léela ANTES de crear la pieza**: controllers.md · actions.md + services.md (Action, transacciones, Service) · dtos.md (DTO, toDto(), Rules) · models.md (Concerns/Builder, migraciones) · filters.md + authorization.md (filtros, Policies) · resources.md + inertia.md (Resources, pages, forms, props) · background.md + external-services.md (comandos, jobs, notificaciones, HTTP). Tests y QA: `.ai/docs/testing/pest.md` · `arch-tests.md` · `.ai/docs/qa/pipeline.md`.

Reglas duras (arch tests + Pint): `declare(strict_types=1)`, `final` por defecto, DTOs `readonly`, sin Facades en negocio, `env()` solo en `config/`, early return. Nada terminado sin `composer qa` en verde; cierre importante con la skill `qa` (incluye Sonar).
