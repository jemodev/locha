<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateSource;
use App\Models\Category;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Expense>
 */
class ExpenseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'amount' => fake()->randomFloat(2, 1, 10000),
            'currency' => Currency::Ves,
            'exchange_rate' => fake()->randomFloat(4, 1, 200),
            'rate_source' => RateSource::Bcv,
            'amount_usd' => function (array $attributes): string {
                $amount = (float) $attributes['amount'];

                if ($attributes['currency'] === Currency::Usd) {
                    return number_format($amount, 2, '.', '');
                }

                return number_format($amount / (float) $attributes['exchange_rate'], 2, '.', '');
            },
            'category_id' => Category::factory(),
            'payment_method' => PaymentMethod::Cash,
            'spent_on' => fake()->date(),
            'notes' => null,
            'client_uuid' => (string) Str::uuid(),
        ];
    }

    public function ves(): static
    {
        return $this->state(fn (array $attributes): array => [
            'currency' => Currency::Ves,
        ]);
    }

    public function usd(): static
    {
        return $this->state(fn (array $attributes): array => [
            'currency' => Currency::Usd,
        ]);
    }
}
