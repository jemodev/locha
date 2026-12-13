<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('downloads the month csv from a plain anchor without inertia errors', function (): void {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-11-01', 'rate' => '36.5000']);
    Expense::factory()->for($user)->create(['spent_on' => '2026-11-03']);
    Http::fake();
    $this->actingAs($user);

    $page = visit('/expenses?month=2026-11')->on()->mobile();

    $page->assertAttribute('[data-test="export-csv"]', 'download', '')
        ->assertAttributeContains('[data-test="export-csv"]', 'href', '/expenses/csv?month=2026-11')
        ->click('@export-csv')
        ->assertNoJavascriptErrors();
});

it('keeps the selected period when switching between expenses and the monthly summary', function (): void {
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2025-04-01', 'rate' => '36.5000']);
    Expense::factory()->for($user)->create(['spent_on' => '2025-04-03']);
    Http::fake();
    $this->actingAs($user);

    $page = visit('/expenses?month=2025-04')->on()->mobile();

    $page->click('nav:not(header nav) a[href^="/month"]')
        ->assertSee('Gastos por categoría')
        ->assertAttributeContains('[data-test="export-csv"]', 'href', 'month=2025-04')
        ->click('nav:not(header nav) a[href^="/expenses"]')
        ->assertAttributeContains('[data-test="export-csv"]', 'href', 'month=2025-04')
        ->assertNoJavascriptErrors();
});
