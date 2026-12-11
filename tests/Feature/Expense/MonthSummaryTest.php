<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects guests to login', function (): void {
    $this->get(route('expenses.month'))->assertRedirect(route('login'));
});

it('totals the month in usd with per category proportions', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $market = Category::query()->where('slug', 'mercado')->first();
    $health = Category::query()->where('slug', 'salud')->first();
    Expense::factory()->create(['category_id' => $market->id, 'amount_usd' => '6.73', 'spent_on' => '2026-11-03']);
    Expense::factory()->create(['category_id' => $health->id, 'amount_usd' => '10.00', 'spent_on' => '2026-11-10']);
    Expense::factory()->create(['category_id' => $market->id, 'amount_usd' => '3.27', 'spent_on' => '2026-11-15']);

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.month', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/month')
            ->where('month', '2026-11')
            ->where('prevMonth', '2026-10')
            ->where('nextMonth', '2026-12')
            ->where('total', '20.00')
            ->has('categories.data', 2)
            ->where('categories.data.0.name', 'Mercado')
            ->where('categories.data.0.total', '10.00')
            ->where('categories.data.0.percentage', 50)
            ->where('categories.data.1.name', 'Salud')
            ->where('categories.data.1.total', '10.00')
            ->where('categories.data.1.percentage', 50));
});

it('keeps a closed month total when a new rate is cached', function (): void {
    Http::fake();
    $expense = Expense::factory()->create(['amount_usd' => '6.73', 'spent_on' => '2026-11-03']);
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get(route('expenses.month', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('total', '6.73'));

    ExchangeRate::factory()->create(['date' => '2026-12-01', 'rate' => '99.0000']);

    $this->actingAs($user)
        ->get(route('expenses.month', ['month' => '2026-11']))
        ->assertInertia(fn (Assert $page) => $page->where('total', '6.73'));
});

it('shows zero and an empty category list for an empty month', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.month', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('total', '0.00')
            ->has('categories.data', 0));
});

it('rejects an invalid month', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('expenses.month', ['month' => '2026-13']))
        ->assertInvalid(['month']);
});
