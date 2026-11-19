# API Resources (lectura)

Capa de salida de lectura para API e Inertia. Un Resource decide QUÉ
campos salen y con qué forma; nunca consulta.

> No se usan ViewModels en este proyecto. La lectura se compone con
> scopes del Builder (simple) o un Service de filtrado (variable), y
> la forma de salida la da el Resource.

## Reglas

- Ubicación: `app/Http/Resources/{Dominio}/`. Clase `final`, sufijo
  `Resource` (hay arch test).
- Solo da forma: `toArray()` mapea atributos y relaciones YA cargadas.
  Relaciones con `whenLoaded()`; nunca disparar queries (N+1).
- Nunca exponer campos internos (ids foráneos crudos que el cliente no
  usa, tokens, timestamps irrelevantes, columnas `hidden`).
- Colecciones paginadas: `XResource::collection($paginator)` — conserva
  `meta` y `links`.
- Campos condicionales con `when()` / `mergeWhen()`; permisos visibles
  con la Policy (`$request->user()?->can('update', $this->resource)`).
- Inertia: las props se pasan como Resources para que el contrato
  front ↔ back sea explícito y tipable en TS.

## Ejemplo

```php
<?php

declare(strict_types=1);

namespace App\Http\Resources\Order;

use App\Models\Order;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Order
 */
final class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => $this->status,
            'total' => $this->total,
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'items' => OrderItemResource::collection($this->whenLoaded('items')),
            'can' => [
                'cancel' => $request->user()?->can('cancel', $this->resource) ?? false,
            ],
        ];
    }
}
```

## Cuando la respuesta mezcla varios tipos de datos

Sin ViewModel: el controller compone un array de Resources, cada uno
con su origen (scope o Service). Si el ensamblado crece (más de 3-4
claves o lógica de composición), extrae un `{Pantalla}Service` de
lectura que devuelva un DTO y conviértelo en Resource.

```php
return Inertia::render('Dashboard', [
    'recentOrders' => OrderResource::collection(Order::query()->forUser($user)->recentFirst()->limit(5)->get()),
    'totalOrders' => Order::query()->forUser($user)->count(),
]);
```

## ❌ Incorrecto

```php
public function toArray(Request $request): array
{
    return [
        'items_count' => $this->items()->count(),   // query dentro del Resource
        'user' => $this->user,                      // modelo a pelo, sin Resource ni whenLoaded
        ...parent::toArray($request),               // expone todo
    ];
}
```
