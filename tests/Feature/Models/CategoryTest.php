<?php

declare(strict_types=1);

use App\Models\Category;

it('orders categories with equal positions by id', function (): void {
    $first = Category::factory()->create(['position' => 5]);
    $second = Category::factory()->create(['position' => 5]);

    expect(Category::query()->ordered()->pluck('id')->all())->toBe([$first->id, $second->id]);
});
