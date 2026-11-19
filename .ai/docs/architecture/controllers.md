# Controllers

Los controllers son finales, thin, y SOLO coordinan: validar (vía
FormRequest), delegar (Action para escribir; Builder/Service para leer)
y responder. Cero lógica de negocio, cero queries construidas a mano.

> En proyectos Filament, los Resources/Pages de `app/Filament` NO son
> controllers: siguen `.ai/docs/architecture/filament.md`.

## Reglas

- Ubicación: `app/Http/Controllers/{Dominio}/` (API: `app/Http/Controllers/Api/{Dominio}/`).
- Clase `final`. Return types siempre (`View`, `RedirectResponse`,
  `JsonResponse`, `JsonResource`, `Inertia\Response`).
- **Invocables** (`__invoke()`) para acciones que no son CRUD.
- **Resource controllers** (index, create, store, show, edit, update,
  destroy) para CRUD. Máximo 5-7 métodos: si crece, se divide.
- Escritura: `FormRequest` → `toDto()` → Action. El controller nunca
  toca `validated()` ni monta arrays.
- Lectura simple: encadena **scopes con nombre** del Builder del
  dominio (`Order::query()->forUser($user)->recentFirst()->paginate()`).
  Nunca `where()`/`join()` crudos en el controller: si necesitas uno,
  es un scope nuevo.
- Lectura con filtros variables: delega en un `Filter{Dominio}Service`
  (ver services.md y filters.md); el controller solo pagina.
- Salida de lectura según stack: API → Resource; Inertia → props
  vía Resource; Blade → variables planas.
- Nada de `Illuminate\Database\Eloquent\Builder` importado en el
  controller (hay arch test).
- Autorización vía Policy/FormRequest, no `if` manuales repetidos.

## Escritura

```php
<?php

declare(strict_types=1);

namespace App\Http\Controllers\Order;

use App\Actions\Order\CreateOrderAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Order\StoreOrderRequest;
use Illuminate\Http\RedirectResponse;

final class StoreOrderController extends Controller
{
    public function __invoke(StoreOrderRequest $request, CreateOrderAction $createOrder): RedirectResponse
    {
        $order = $createOrder($request->toDto());

        return redirect()->route('orders.show', $order);
    }
}
```

## Lectura (API)

```php
final class OrderController extends Controller
{
    public function index(IndexOrderRequest $request, FilterOrdersService $filterOrders): AnonymousResourceCollection
    {
        $orders = $filterOrders->apply($request->filters())
            ->recentFirst()
            ->paginate(15);

        return OrderResource::collection($orders);
    }

    public function show(Order $order): OrderResource
    {
        return new OrderResource($order->load('items'));
    }
}
```

## Lectura (Inertia)

```php
public function index(Request $request): Response
{
    return Inertia::render('Orders/Index', [
        'orders' => OrderResource::collection(
            Order::query()->forUser($request->user())->recentFirst()->paginate(15),
        ),
    ]);
}
```

## Respuestas API

- Status codes semánticos: 201 al crear, 204 al borrar, 422 en
  validación (FormRequest lo hace solo), 403/404 vía
  Policy/ModelBinding.
- Nunca retornar modelos o arrays a pelo en API: Resources.

## ❌ Incorrecto

```php
class OrderController extends Controller
{
    public function store(Request $request)            // sin FormRequest
    {
        $data = $request->all();                        // sin validar ni tipar
        $order = Order::create($data);                  // query + mass assignment
        Mail::to($order->user)->send(new OrderMail());  // lógica de negocio

        return $order;                                  // modelo a pelo
    }

    public function index(Request $request)
    {
        return Order::where('status', $request->status) // where crudo: es un scope/filtro
            ->get();                                    // sin paginar, sin Resource
    }
}
```
