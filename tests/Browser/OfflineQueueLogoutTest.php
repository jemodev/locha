<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('clears pending offline expenses on logout while keeping the cached rate', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();

    $alice = User::factory()->create(['password' => 'SecretPass123!']);
    $bob = User::factory()->create(['password' => 'SecretPass123!']);

    $this->actingAs($alice);

    $page = visit('/');
    $page->assertSee('36,5000')
        ->assertSee('Totales del mes por renglón');

    $page->offline();

    $page->assertSee('Sin conexión')
        ->fill('amount', '0')
        ->click('Mercado')
        ->select('#desktop-method', 'cash')
        ->click('Guardar en el teléfono')
        ->assertSeeIn('[data-test="pending-sync-count"]', '1 gasto por sincronizar');

    $page->online();

    $page->assertSeeIn('[data-test="pending-expense-status"]', 'Rechazado')
        ->click('@sidebar-menu-button')
        ->click('@logout-button')
        ->assertPathIs('/login');

    $pendingCount = $page->script('async function() {
        return await new Promise(function (resolve, reject) {
            const req = indexedDB.open("locha-offline", 1);
            req.onerror = function () { reject(req.error); };
            req.onsuccess = function () {
                const tx = req.result.transaction("pendingExpenses", "readonly");
                const count = tx.objectStore("pendingExpenses").count();
                count.onsuccess = function () { resolve(count.result); };
                count.onerror = function () { reject(count.error); };
            };
        });
    }');

    $cachedRate = $page->script('async function() {
        return await new Promise(function (resolve, reject) {
            const req = indexedDB.open("locha-offline", 1);
            req.onerror = function () { reject(req.error); };
            req.onsuccess = function () {
                const tx = req.result.transaction("meta", "readonly");
                const get = tx.objectStore("meta").get("lastKnownRate");
                get.onsuccess = function () { resolve(get.result ? get.result.value.rate : null); };
                get.onerror = function () { reject(get.error); };
            };
        });
    }');

    expect($pendingCount)->toBe(0)
        ->and($cachedRate)->toBe('36.5000')
        ->and(Expense::query()->count())->toBe(0);

    $page->fill('email', $bob->email)
        ->fill('password', 'SecretPass123!')
        ->click('@login-button')
        ->assertPathIs('/')
        ->assertMissing('[data-test="pending-sync-count"]')
        ->assertMissing('[data-test="offline-banner"]')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(0);
});
