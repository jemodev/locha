<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Actions\Owner\CreateOwnerAction;
use App\DataTransferObjects\Owner\CreateOwnerData;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

final class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(CreateOwnerAction $createOwner): void
    {
        $this->call(CategorySeeder::class);

        if (User::query()->exists()) {
            return;
        }

        $createOwner(new CreateOwnerData(
            name: 'Owner',
            email: 'owner@locha.test',
            password: 'password',
        ));
    }
}
