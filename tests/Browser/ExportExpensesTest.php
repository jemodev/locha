<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('downloads the month csv from a plain anchor without inertia errors', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-11-01', 'rate' => '36.5000']);
    Expense::factory()->create(['spent_on' => '2026-11-03']);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $page = visit('/expenses?month=2026-11')->on()->mobile();

    $page->assertAttribute('[data-test="export-csv"]', 'download', '')
        ->assertAttributeContains('[data-test="export-csv"]', 'href', '/expenses/csv?month=2026-11')
        ->click('@export-csv')
        ->assertNoJavascriptErrors();
});
