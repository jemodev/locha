<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Receipt;
use App\Models\ReceiptItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReceiptItem>
 */
class ReceiptItemFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_id' => Receipt::factory(),
            'position' => 0,
            'description' => fake()->words(3, true),
            'quantity' => '1.000',
            'unit_price' => number_format(fake()->randomFloat(2, 1, 100), 2, '.', ''),
            'discount' => null,
            'line_total' => function (array $attributes): string {
                /** @var numeric-string $quantity */
                $quantity = (string) $attributes['quantity'];
                /** @var numeric-string $unitPrice */
                $unitPrice = (string) $attributes['unit_price'];
                $gross = bcmul($quantity, $unitPrice, 2);

                if ($attributes['discount'] === null) {
                    return $gross;
                }

                /** @var numeric-string $discount */
                $discount = (string) $attributes['discount'];

                return bcsub($gross, $discount, 2);
            },
        ];
    }
}
