<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('shows two columns on desktop and stacks on mobile', function (): void {
    $this->seed(CategorySeeder::class);
    Http::fake();
    Expense::factory()->create(['spent_on' => now()->toDateString()]);
    $this->actingAs(User::factory()->create());

    $desktop = visit('/');

    $desktop->assertVisible('[data-test="record-right-column"]')
        ->assertSee('Totales del mes por renglón')
        ->assertSee('Mercado')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=record-layout]")).gridTemplateColumns.split(" ").length', 2);

    $mobile = visit('/')->on()->mobile();

    $mobile->assertVisible('[data-test="record-right-column"]')
        ->assertSee('Totales del mes por renglón')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=record-layout]")).gridTemplateColumns.split(" ").length', 1);
});
