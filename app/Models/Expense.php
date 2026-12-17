<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateSource;
use App\Models\Builders\ExpenseBuilder;
use App\Models\Concerns\Expense\HasRelations;
use Database\Factories\ExpenseFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseEloquentBuilder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $user_id
 * @property numeric-string $amount
 * @property Currency $currency
 * @property numeric-string $exchange_rate
 * @property RateSource $rate_source
 * @property numeric-string $amount_usd
 * @property int $category_id
 * @property PaymentMethod $payment_method
 * @property Carbon $spent_on
 * @property string|null $notes
 * @property string $client_uuid
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Receipt|null $receipt
 */
#[Fillable([
    'user_id', 'amount', 'currency', 'exchange_rate', 'rate_source', 'amount_usd',
    'category_id', 'payment_method', 'spent_on', 'notes', 'client_uuid',
])]
#[UseEloquentBuilder(ExpenseBuilder::class)]
final class Expense extends Model
{
    /** @use HasFactory<ExpenseFactory> */
    use HasFactory;

    use HasRelations;

    public function isOwnedBy(User $user): bool
    {
        return $this->user_id === $user->id;
    }

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'currency' => Currency::class,
            'exchange_rate' => 'decimal:4',
            'rate_source' => RateSource::class,
            'amount_usd' => 'decimal:2',
            'payment_method' => PaymentMethod::class,
            'spent_on' => 'date:Y-m-d',
        ];
    }
}
