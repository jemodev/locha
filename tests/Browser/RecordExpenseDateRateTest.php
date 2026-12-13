<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('proposes the effective rate for a past date chosen in the sheet', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $page = visit('/')->on()->mobile();

    $page->click('@date-rate-trigger')
        ->fill('sheet_spent_on', '2026-12-05')
        ->assertSeeIn('[data-test="sheet-proposed-rate"]', '36,5000')
        ->assertSeeIn('[data-test="sheet-proposed-rate"]', 'BCV')
        ->click('@sheet-close')
        ->fill('amount', '245,60')
        ->click('Mercado')
        ->click('Efectivo')
        ->click('Guardar gasto')
        ->assertSee('Gasto guardado.')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseHas('expenses', [
        'spent_on' => '2026-12-05',
        'exchange_rate' => 36.5000,
        'rate_source' => 'bcv',
        'amount_usd' => 6.73,
    ]);
});

it('stores a manual rate entered in the sheet', function (): void {
    $this->seed(CategorySeeder::class);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $page = visit('/')->on()->mobile();

    $page->click('@date-rate-trigger')
        ->click('@sheet-manual-toggle')
        ->fill('sheet_exchange_rate', '40,0000')
        ->click('@sheet-close')
        ->fill('amount', '245,60')
        ->click('Mercado')
        ->click('Efectivo')
        ->click('Guardar gasto')
        ->assertSee('Gasto guardado.')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseHas('expenses', [
        'exchange_rate' => 40.0000,
        'rate_source' => 'manual',
        'amount_usd' => 6.14,
    ]);
});

it('requires a manual rate for a date before every stored rate', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);
    $this->actingAs(User::factory()->create());

    $page = visit('/')->on()->mobile();

    $page->click('@date-rate-trigger')
        ->fill('sheet_spent_on', '2026-11-01')
        ->click('@sheet-close')
        ->assertButtonDisabled('Guardar gasto')
        ->assertNotPresent('[data-test="use-last-known"]')
        ->assertMissing('[data-test="sheet-close"]')
        ->click('@use-manual-rate')
        ->fill('sheet_exchange_rate', '38,0000')
        ->click('@sheet-close')
        ->assertButtonEnabled('Guardar gasto')
        ->fill('amount', '380,00')
        ->click('Mercado')
        ->click('Efectivo')
        ->click('Guardar gasto')
        ->assertSee('Gasto guardado.')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseHas('expenses', [
        'spent_on' => '2026-11-01',
        'exchange_rate' => 38.0000,
        'rate_source' => 'manual',
        'amount_usd' => 10.00,
    ]);
});

it('saves with the original source when using the last known rate', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->fallback()->create(['date' => '2026-12-01', 'rate' => '35.0000']);
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);
    $this->actingAs(User::factory()->create());

    $page = visit('/')->on()->mobile();

    $page->assertSeeIn('[data-test="no-rate-notice"]', '35,0000')
        ->assertSeeIn('[data-test="no-rate-notice"]', '2026-12-01')
        ->click('@use-last-known')
        ->assertSee('Tasa del 2026-12-01')
        ->fill('amount', '350,00')
        ->assertSeeIn('[data-test="usd-equivalent"]', '10,00')
        ->click('Mercado')
        ->click('Efectivo')
        ->click('Guardar gasto')
        ->assertSee('Gasto guardado.')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseHas('expenses', [
        'exchange_rate' => 35.0000,
        'rate_source' => 'fallback',
        'amount_usd' => 10.00,
    ]);
});
