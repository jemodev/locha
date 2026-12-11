<?php

declare(strict_types=1);

use App\Models\Category;
use Database\Seeders\CategorySeeder;

it('seeds the nine categories with the spec names and slugs in order', function (): void {
    $this->seed(CategorySeeder::class);

    expect(Category::query()->ordered()->pluck('name', 'slug')->all())->toBe([
        'mercado' => 'Mercado',
        'comida-fuera' => 'Comida fuera',
        'vehiculo' => 'Vehículo',
        'servicios' => 'Servicios',
        'salud' => 'Salud',
        'hogar' => 'Hogar',
        'ocio' => 'Ocio',
        'educacion' => 'Educación',
        'otros' => 'Otros',
    ]);
});

it('keeps exactly nine categories when seeded twice', function (): void {
    $this->seed(CategorySeeder::class);
    $this->seed(CategorySeeder::class);

    expect(Category::query()->count())->toBe(9);
});
