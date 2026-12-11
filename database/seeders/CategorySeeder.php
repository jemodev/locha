<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

final class CategorySeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $now = now();

        $categories = collect([
            'Mercado',
            'Comida fuera',
            'Vehículo',
            'Servicios',
            'Salud',
            'Hogar',
            'Ocio',
            'Educación',
            'Otros',
        ])->map(fn (string $name, int $index): array => [
            'name' => $name,
            'slug' => Str::slug($name),
            'position' => $index + 1,
            'created_at' => $now,
            'updated_at' => $now,
        ])->all();

        Category::query()->upsert($categories, ['slug'], ['name', 'position', 'updated_at']);
    }
}
