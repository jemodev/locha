<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;

it('shows two columns on desktop and stacks on mobile', function (): void {
    $this->seed(CategorySeeder::class);
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Expense::factory()->create(['spent_on' => now()->toDateString()]);
    $this->actingAs(User::factory()->create());

    $desktop = visit('/');

    $desktop->assertVisible('[data-test="record-right-column"]')
        ->assertSee('Totales del mes por renglón')
        ->assertSee('Mercado')
        ->assertSee('Nuevo gasto')
        ->assertSee('Exportar CSV')
        ->assertVisible('#desktop-method')
        ->assertScript('document.querySelector("[data-test=save-expense]").getBoundingClientRect().bottom <= innerHeight', true)
        ->assertScript('getComputedStyle(document.querySelector("form")).backgroundColor', 'rgb(255, 255, 255)')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=save-expense]")).backgroundColor', 'rgb(14, 107, 83)')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=record-layout]")).gridTemplateColumns.split(" ").length', 2);

    $desktop->script('document.documentElement.classList.add("dark")');
    $desktop->assertScript('getComputedStyle(document.querySelector("main")).color', 'rgb(20, 32, 28)')
        ->assertScript('getComputedStyle(document.querySelector("main").parentElement).backgroundColor', 'rgb(244, 246, 245)')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=save-expense]")).backgroundColor', 'rgb(14, 107, 83)')
        ->assertScript('getComputedStyle(document.querySelector("header")).backgroundColor', 'rgb(20, 32, 28)');

    $mobile = visit('/')->on()->mobile();

    $mobile->assertScript('document.querySelector("[data-test=save-expense]").getBoundingClientRect().bottom <= document.querySelector("nav[aria-label=Principal]:not(header nav)").getBoundingClientRect().top', true);
    $mobile->assertVisible('[data-test="record-right-column"]')
        ->assertSee('Totales del mes por renglón')
        ->assertScript('getComputedStyle(document.querySelector("[data-test=record-layout]")).gridTemplateColumns.split(" ").length', 1);
});
