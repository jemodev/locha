# Services

Lógica reutilizada desde varios contextos. Un Service NO es el cajón
de sastre de siempre: se extrae cuando la reutilización **existe**,
no antes.

## Cuándo (y cuándo no)

| Situación | Usa |
|---|---|
| Lógica de escritura de un caso de uso | Action (siempre) |
| Lógica compleja compartida por varias Actions | Service inyectado en ellas |
| Listado con filtrado variable (Pipeline) | `Filter{Dominio}Service` (desde el primer consumidor) |
| Lectura compuesta consumida desde varios contextos (web + API + export) | Service |
| ¿Dudas entre Action y Service? | Action |

Excepción explícita — **filtrado**: el Pipeline de filtros vive
SIEMPRE en un `Filter{Dominio}Service` desde el primer consumidor (no
hay ViewModels; el controller y el componente Livewire no pueden
alojar la query). El resto de Services se extraen cuando la
reutilización exista — ese es el momento, ni uno antes.

## Reglas

- Ubicación: `app/Services/{Dominio}/` (o `app/Services/` si es transversal).
- `final readonly class`, sufijo `Service` (hay arch test).
- Dependencias por constructor, nunca Facades. Sin estado mutable.
- Un Service = una responsabilidad. Retorna tipos claros (Builder,
  colección, DTO…), **nunca** una Response.

## Ejemplo: servicio de filtrado compartido

```php
<?php

declare(strict_types=1);

namespace App\Services\Order;

use App\Enums\Filters\OrderFilters;
use App\Filters\Filter;
use App\Models\Order;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pipeline\Pipeline;

final readonly class FilterOrdersService
{
    /**
     * @param  array<string, mixed>  $filters
     * @return Builder<Order>
     */
    public function apply(array $filters): Builder
    {
        $pipes = collect($filters)
            ->map(fn (mixed $value, string $key): Filter => OrderFilters::from($key)->create($value))
            ->values()
            ->all();

        return app(Pipeline::class)
            ->send(Order::query())
            ->through($pipes)
            ->thenReturn();
    }
}
```

Controllers, componentes Livewire o tablas Filament lo inyectan y
cada uno decide su salida: paginar + Resource (API/Inertia), paginar
para Blade, `#[Computed]` en Livewire. El filtrado se escribe y se
testea UNA vez.

## ❌ Incorrecto

```php
// Service prematuro (que no sea de filtrado): un solo consumidor →
// esa lógica era una Action o un scope del Builder

// Cajón de sastre
final readonly class OrderService
{
    public function create(...) {}   // esto es una Action
    public function filter(...) {}
    public function export(...) {}   // responsabilidades mezcladas
}

// Service con Facades o que retorna una Response
```

## Verificación

`composer test:arch`: todo `App\Services` es final, readonly y con
sufijo `Service`.
