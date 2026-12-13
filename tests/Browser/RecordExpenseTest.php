<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('records an expense with live equivalent and confirmation', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $page = visit('/')->on()->mobile();

    $page->assertSee('36,5000')
        ->assertCount('[data-test="category-button"]', 9)
        ->assertCount('[data-test="payment-method-button"]', 5)
        ->fill('amount', '245,60')
        ->assertSeeIn('[data-test="usd-equivalent"]', '6,73')
        ->click('Mercado')
        ->click('Efectivo')
        ->click('Guardar gasto')
        ->assertSee('Gasto guardado.')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseHas('expenses', [
        'amount' => 245.60,
        'currency' => 'VES',
        'exchange_rate' => 36.5000,
        'rate_source' => 'bcv',
        'amount_usd' => 6.73,
        'spent_on' => now()->toDateString(),
    ]);
});

it('keeps the effective rate contract when both sources are down', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-01', 'rate' => '35.0000']);
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);
    $this->actingAs(User::factory()->create());

    $page = visit('/')->on()->mobile();

    $page->assertPresent('[data-test="use-last-known"]')
        ->click('@use-last-known')
        ->assertSee('Tasa del 2026-12-01')
        ->assertDontSee('Tasa de hoy');

    $page->click('@date-rate-trigger')
        ->fill('sheet_spent_on', '2026-12-05')
        ->assertSeeIn('[data-test="sheet-proposed-rate"]', 'Tasa del 2026-12-01')
        ->click('@sheet-close')
        ->assertSee('Tasa del 2026-12-01')
        ->assertMissing('[data-test="sheet-close"]');

    $page->click('@date-rate-trigger')
        ->fill('sheet_spent_on', '2026-11-01')
        ->assertSeeIn('[data-test="sheet-proposed-rate"]', 'Sin tasa para esta fecha')
        ->click('@sheet-close')
        ->assertNotPresent('[data-test="use-last-known"]')
        ->assertSee('Sin tasa disponible');
});
