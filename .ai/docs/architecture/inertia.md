# Inertia: SPA con backend Laravel clásico

Inertia NO cambia la arquitectura del backend: rutas → Controller →
(FormRequest → `toDto()` → Action) para escribir, y Controller →
Builder/Service → **Resource como props** para leer. Lo único que
cambia es la salida: `Inertia::render()` en lugar de `view()`.

## Estructura

```
resources/js/
├── pages/{Dominio}/Index.{tsx|vue}   ← una page por respuesta Inertia
├── components/                       ← UI reutilizable (sin llamadas HTTP propias)
├── layouts/                          ← layouts persistentes
└── types/                            ← tipos TS de las props (espejo de los Resources)
resources/views/app.blade.php         ← única vista Blade (root de Inertia)
```

Respeta el casing del directorio que ya trae el proyecto
(`pages/` en los starter kits actuales, `Pages/` en instalaciones
antiguas). El nombre del componente en `Inertia::render()` debe
coincidir exactamente con la ruta del archivo.

## Reglas

- El controller devuelve `Inertia\Response` (lectura) o
  `RedirectResponse` (escritura). Nunca JSON en rutas Inertia.
- **Props siempre vía Resources** (ver resources.md): nunca modelos a
  pelo — exponen columnas ocultas y acoplan el front al esquema.
- Props caras o no siempre necesarias: `Inertia::defer()` /
  `Inertia::optional()`; no cargues todo en la primera visita.
- Datos compartidos (usuario autenticado, flash) solo en
  `HandleInertiaRequests::share()`, y el usuario también vía Resource.
- Formularios: `useForm` / `<Form>` hacen POST/PUT a la ruta →
  FormRequest valida → `toDto()` → Action → `redirect()->...->with('status', ...)`.
  Los errores de validación llegan solos a `form.errors`.
- Rutas en el front: Wayfinder si está instalado (`@/actions`, `@/routes`);
  si no, `route()` de Ziggy. Nunca URLs hardcodeadas.
- Permisos en UI: el Resource expone `can.*` calculado con la Policy;
  el front solo lo lee. Ninguna regla de negocio se duplica en JS.
- Tipos: cada Resource que llega como prop tiene su `type` en
  `resources/js/types/`.

## Ejemplo

```php
final class OrderController extends Controller
{
    public function index(IndexOrderRequest $request, FilterOrdersService $filterOrders): Response
    {
        return Inertia::render('orders/index', [
            'orders' => OrderResource::collection(
                $filterOrders->apply($request->filters())->recentFirst()->paginate(15)->withQueryString(),
            ),
            'filters' => $request->filters(),
        ]);
    }

    public function store(StoreOrderRequest $request, CreateOrderAction $createOrder): RedirectResponse
    {
        $order = $createOrder($request->toDto());

        return to_route('orders.show', $order)->with('status', 'Order created.');
    }
}
```

## Testing

```php
use Inertia\Testing\AssertableInertia as Assert;

it('lists the orders of the authenticated user', function (): void {
    $user = User::factory()->has(Order::factory()->count(3))->create();

    $this->actingAs($user)
        ->get(route('orders.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('orders/index')
            ->has('orders.data', 3)
        );
});
```

Interacciones críticas (formularios complejos, flujos multi-paso):
test de navegador Pest 4 (`visit()->...->assertNoJavascriptErrors()`).

## ❌ Incorrecto

```php
return Inertia::render('orders/index', [
    'orders' => Order::all(),                         // modelos a pelo, sin paginar
    'canEdit' => $request->user()->role === 'admin',  // regla duplicada fuera de la Policy
]);
```

```ts
// Fetch manual a una API desde una page Inertia para datos que
// deberían llegar como props
useEffect(() => { fetch('/api/orders').then(...) }, [])
```
