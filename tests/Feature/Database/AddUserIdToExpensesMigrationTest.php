<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

const ADD_USER_ID_EXPENSES_MIGRATION = 'database/migrations/2026_12_13_114201_add_user_id_to_expenses_table.php';

function insertLegacyExpenseWithoutUserId(int $categoryId, ?string $clientUuid = null): void
{
    DB::table('expenses')->insert([
        'amount' => '100.00',
        'currency' => 'VES',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '2.74',
        'category_id' => $categoryId,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-05',
        'notes' => null,
        'client_uuid' => $clientUuid ?? (string) Str::uuid(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

it('assigns existing expenses to the first user when migrating up', function (): void {
    Artisan::call('migrate:rollback', ['--path' => ADD_USER_ID_EXPENSES_MIGRATION]);
    expect(Schema::hasColumn('expenses', 'user_id'))->toBeFalse();

    $owner = User::factory()->create();
    $secondUser = User::factory()->create();
    $category = Category::factory()->create();
    insertLegacyExpenseWithoutUserId($category->id);
    insertLegacyExpenseWithoutUserId($category->id);

    Artisan::call('migrate', ['--path' => ADD_USER_ID_EXPENSES_MIGRATION]);

    expect(Schema::hasColumn('expenses', 'user_id'))->toBeTrue()
        ->and(Expense::query()->count())->toBe(2)
        ->and(Expense::query()->where('user_id', $owner->id)->count())->toBe(2)
        ->and(Expense::query()->where('user_id', $secondUser->id)->count())->toBe(0);
});

it('fails without changing data when expenses exist and there are no users', function (): void {
    Artisan::call('migrate:rollback', ['--path' => ADD_USER_ID_EXPENSES_MIGRATION]);

    $category = Category::factory()->create();
    $uuid = (string) Str::uuid();
    insertLegacyExpenseWithoutUserId($category->id, $uuid);

    expect(fn (): int => Artisan::call('migrate', ['--path' => ADD_USER_ID_EXPENSES_MIGRATION]))
        ->toThrow(RuntimeException::class);

    expect(Schema::hasColumn('expenses', 'user_id'))->toBeFalse()
        ->and(DB::table('expenses')->count())->toBe(1)
        ->and(DB::table('expenses')->value('client_uuid'))->toBe($uuid);
});

it('restores the previous schema on down when client_uuids are unique', function (): void {
    $expense = Expense::factory()->create();

    Artisan::call('migrate:rollback', ['--path' => ADD_USER_ID_EXPENSES_MIGRATION]);

    expect(Schema::hasColumn('expenses', 'user_id'))->toBeFalse()
        ->and(DB::table('expenses')->count())->toBe(1);

    expect(fn () => insertLegacyExpenseWithoutUserId($expense->category_id, $expense->client_uuid))
        ->toThrow(QueryException::class);
});

it('fails down without deleting data when duplicate client_uuids exist across users', function (): void {
    $uuid = (string) Str::uuid();
    Expense::factory()->create(['client_uuid' => $uuid]);
    Expense::factory()->create(['client_uuid' => $uuid]);

    expect(fn (): int => Artisan::call('migrate:rollback', ['--path' => ADD_USER_ID_EXPENSES_MIGRATION]))
        ->toThrow(RuntimeException::class);

    expect(Schema::hasColumn('expenses', 'user_id'))->toBeTrue()
        ->and(Expense::query()->count())->toBe(2);
});
