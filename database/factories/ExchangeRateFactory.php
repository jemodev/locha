<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\RateSource;
use App\Models\ExchangeRate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ExchangeRate>
 */
class ExchangeRateFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => fake()->unique()->date(),
            'rate' => fake()->randomFloat(4, 1, 200),
            'source' => RateSource::Bcv,
        ];
    }

    public function bcv(): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => RateSource::Bcv,
        ]);
    }

    public function fallback(): static
    {
        return $this->state(fn (array $attributes): array => [
            'source' => RateSource::Fallback,
        ]);
    }
}
