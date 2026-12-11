<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;

it('seeds the owner and the categories', function (): void {
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(1);
    expect(Category::query()->count())->toBe(9);
});

it('does not duplicate the owner when seeded again', function (): void {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(User::query()->count())->toBe(1);
});
