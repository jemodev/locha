# Models organizados: Concerns / Builder / Model final

Los modelos NO acumulan cientos de líneas mezclando configuración,
relaciones, scopes y lógica. Se organizan en tres piezas con
ubicaciones fijas. Para un modelo recién nacido y pequeño basta el
modelo; en cuanto crece, se extraen las piezas en este orden:
**Concerns → Builder → Model limpio**.

> No se usan modelos Base abstractos: la configuración de Eloquent
> vive en el propio modelo final.

## Pieza 1: Concerns — atributos y relaciones

`app/Models/Concerns/{Model}/HasAttributes.php` (solo accessors) y
`HasRelations.php` (solo relaciones):

```php
<?php

declare(strict_types=1);

namespace App\Models\Concerns\Order;

use App\Models\OrderItem;
use App\Models\User;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

trait HasRelations
{
    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<OrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }
}
```

## Pieza 2: Builder — scopes con autocompletado

`app/Models/Builders/{Model}Builder.php` extiende `Builder`; cada
scope es un método tipado que retorna `self`:

```php
<?php

declare(strict_types=1);

namespace App\Models\Builders;

use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Order>
 */
final class OrderBuilder extends Builder
{
    public function pending(): self
    {
        return $this->where('status', 'pending');
    }

    public function forUser(User $user): self
    {
        return $this->whereBelongsTo($user);
    }

    public function recentFirst(): self
    {
        return $this->orderByDesc('created_at');
    }
}
```

## Pieza 3: Model final — configuración + lógica del dominio

`app/Models/{Model}.php`: configuración de Eloquent (fillable, hidden,
casts) visible arriba, usa sus Concerns, conecta su Builder y contiene
solo los helpers esenciales del dominio:

```php
<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Builders\OrderBuilder;
use App\Models\Concerns\Order\HasAttributes;
use App\Models\Concerns\Order\HasRelations;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property string $status
 * @property numeric-string $total
 * @property string|null $notes
 * @property Carbon|null $shipped_at
 */
#[UseEloquentBuilder(OrderBuilder::class)]
final class Order extends Model
{
    use HasAttributes;
    /** @use HasFactory<\Database\Factories\OrderFactory> */
    use HasFactory;
    use HasRelations;

    protected $fillable = [
        'user_id', 'status', 'total', 'notes', 'shipped_at',
    ];

    protected $hidden = [
        'billing_address',
    ];

    public function canBeCancelled(): bool
    {
        return in_array($this->status, ['pending', 'processing'], true);
    }

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    protected function casts(): array
    {
        return [
            'total' => 'decimal:2',
            'shipped_at' => 'datetime',
        ];
    }
}
```

Si la versión de Laravel no soporta `#[UseEloquentBuilder]`, usa
`public function newEloquentBuilder($query): OrderBuilder { return new OrderBuilder($query); }`.

Uso: `Order::query()->pending()->forUser($user)->recentFirst()` — con
autocompletado completo del Builder.

**Tip Larastan**: documenta las columnas como `@property` en el modelo
— PHPStan nivel 8 lo necesita para tipar `$order->total` (y de regalo:
autocompletado en el IDE).

## Reglas

- Modelo y Builder son `final` (hay arch test).
- Asignación masiva explícita siempre — atributo `#[Fillable([...])]`
  (forma moderna) o propiedad `$fillable`; nunca `$guarded = []`.
- `casts()` como método, no propiedad.
- Relaciones y accessors SIEMPRE con return types y generics.
- Accessors que NO disparen queries (N+1 disfrazado).
- Eager loading (`with()`) en cualquier relación que se lea en listados.
- Los helpers de dominio (`canBeCancelled()`, `isOwnedBy()`) son la
  única fuente de verdad que consumen Policies y Actions.
- Las escrituras orquestadas viven en Actions, no en el modelo.

## Migraciones

- `down()` SIEMPRE implementado y simétrico.
- Nada destructivo (drop/truncate/change con pérdida) sin aprobación explícita.
- `foreignId()->constrained()` para FKs; índices en columnas de WHERE/ORDER BY/JOIN.
- Cada modelo nace con su factory y su migración.

## ❌ Incorrecto

```php
class Order extends Model
{
    protected $guarded = [];            // mass assignment abierto

    public function getTotalAttribute()  // accessor con query: N+1
    {
        return $this->items()->sum('price');
    }

    // + 300 líneas de scopes, relaciones y helpers mezclados
}
```
