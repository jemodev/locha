<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\PendingReceiptImageDeletion;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<PendingReceiptImageDeletion>
 */
class PendingReceiptImageDeletionFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'image_key' => 'receipts/'.Str::uuid()->toString().'.jpg',
        ];
    }
}
