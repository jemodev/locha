<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('queues expenses in IndexedDB while offline and syncs them automatically when back online', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $page = visit('/');
    $page->assertSee('36,5000')
        ->assertSee('Totales del mes por renglón');

    $page->offline();

    $page->assertSee('Sin conexión')
        ->assertSee('Guardar en el teléfono')
        ->fill('amount', '245,60')
        ->click('Mercado')
        ->select('#desktop-method', 'cash')
        ->click('Guardar en el teléfono')
        ->assertSeeIn('[data-test="pending-sync-count"]', '1 gasto por sincronizar');

    $page->fill('amount', '10')
        ->click('[aria-label="Dólares"]')
        ->click('Comida fuera')
        ->select('#desktop-method', 'mobile_payment')
        ->click('Guardar en el teléfono')
        ->assertSeeIn('[data-test="pending-sync-count"]', '2 gastos por sincronizar')
        ->assertCount('[data-test="pending-expense-item"]', 2);

    $storedItems = $page->script('async function() {
        return await new Promise(function (resolve, reject) {
            const req = indexedDB.open("locha-offline", 1);
            req.onerror = function () { reject(req.error); };
            req.onsuccess = function () {
                const tx = req.result.transaction("pendingExpenses", "readonly");
                const getAll = tx.objectStore("pendingExpenses").getAll();
                getAll.onsuccess = function () {
                    const sorted = getAll.result.sort(function (a, b) { return a.created_at - b.created_at; });
                    resolve(sorted.map(function (item) {
                        return { client_uuid: item.client_uuid, rate_mode: item.rate_mode };
                    }));
                };
                getAll.onerror = function () { reject(getAll.error); };
            };
        });
    }');

    expect($storedItems)->toBeArray()->toHaveCount(2);
    expect($storedItems[0]['rate_mode'])->toBe('auto');
    expect($storedItems[1]['rate_mode'])->toBe('auto');
    expect(Expense::query()->count())->toBe(0);

    $page->online();

    $page->assertMissing('[data-test="offline-banner"]')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(2);

    $this->assertDatabaseHas('expenses', [
        'client_uuid' => $storedItems[0]['client_uuid'],
        'amount' => 245.60,
        'currency' => 'VES',
        'exchange_rate' => 36.5000,
        'rate_source' => 'bcv',
        'amount_usd' => 6.73,
    ]);

    $this->assertDatabaseHas('expenses', [
        'client_uuid' => $storedItems[1]['client_uuid'],
        'amount' => 10.00,
        'currency' => 'USD',
        'exchange_rate' => 36.5000,
        'rate_source' => 'bcv',
        'amount_usd' => 10.00,
    ]);

    $remaining = $page->script('async function() {
        return await new Promise(function (resolve, reject) {
            const req = indexedDB.open("locha-offline", 1);
            req.onerror = function () { reject(req.error); };
            req.onsuccess = function () {
                const tx = req.result.transaction("pendingExpenses", "readonly");
                const getAll = tx.objectStore("pendingExpenses").getAll();
                getAll.onsuccess = function () { resolve(getAll.result.length); };
                getAll.onerror = function () { reject(getAll.error); };
            };
        });
    }');

    expect($remaining)->toBe(0);
});

it('marks a queued expense as rejected on 422 without retrying in a loop', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $page = visit('/');
    $page->assertSee('36,5000')
        ->assertSee('Totales del mes por renglón');

    $page->offline();

    $page->fill('amount', '0')
        ->click('Mercado')
        ->select('#desktop-method', 'cash')
        ->click('Guardar en el teléfono')
        ->assertSeeIn('[data-test="pending-sync-count"]', '1 gasto por sincronizar');

    $page->online();

    $page->assertSeeIn('[data-test="pending-expense-status"]', 'Rechazado')
        ->assertPresent('[data-test="pending-expense-error"]')
        ->assertMissing('[data-test="pending-sync-count"]')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(0);

    $page->click('@dismiss-pending-expense')
        ->assertMissing('[data-test="offline-banner"]');
});

it('disables Mes, CSV, Editar and Borrar with Requiere conexión when offline', function (): void {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    $expense = Expense::factory()->for($user)->create([
        'spent_on' => now()->toDateString(),
    ]);
    Http::fake();
    $this->actingAs($user);

    $page = visit('/');
    $page->assertSee('Totales del mes por renglón');
    $page->offline();
    $page->assertSeeIn('[data-test="nav-requires-online"]', 'Requiere conexión');

    $page->online();
    $page->navigate('/expenses');
    $page->assertSee('CSV');

    $page->offline();
    $page->assertSeeIn('[data-test="header-export-csv"]', 'Requiere conexión')
        ->assertSeeIn('[data-test="edit-expense"]', 'Requiere conexión');

    $page->online();
    $page->navigate("/expenses/{$expense->id}/edit");
    $page->assertSee('Guardar cambios');

    $page->offline();
    $page->assertSeeIn('[data-test="update-expense"]', 'Requiere conexión')
        ->assertSeeIn('[data-test="delete-expense"]', 'Requiere conexión')
        ->assertNoJavascriptErrors();
});
