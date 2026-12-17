<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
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
    $user = User::factory()->create();
    $market = Category::query()->where('slug', 'mercado')->first();
    $health = Category::query()->where('slug', 'salud')->first();
    Expense::factory()->for($user)->create(['category_id' => $market->id, 'amount_usd' => '6.73', 'spent_on' => '2026-11-03']);
    Expense::factory()->for($user)->create(['category_id' => $health->id, 'amount_usd' => '10.00', 'spent_on' => '2026-11-10']);
    Expense::factory()->for($user)->create(['category_id' => $market->id, 'amount_usd' => '3.27', 'spent_on' => '2026-11-15']);

    $this->actingAs($user)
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

it('totals only the authenticated user expenses in the monthly summary', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $market = Category::query()->where('slug', 'mercado')->first();
    $health = Category::query()->where('slug', 'salud')->first();
    Expense::factory()->for($alice)->create(['category_id' => $market->id, 'amount_usd' => '12.50', 'spent_on' => '2026-11-03']);
    Expense::factory()->for($bob)->create(['category_id' => $market->id, 'amount_usd' => '99.00', 'spent_on' => '2026-11-04']);
    Expense::factory()->for($bob)->create(['category_id' => $health->id, 'amount_usd' => '40.00', 'spent_on' => '2026-11-05']);

    $this->actingAs($alice)
        ->get(route('expenses.month', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('total', '12.50')
            ->has('categories.data', 1)
            ->where('categories.data.0.name', 'Mercado')
            ->where('categories.data.0.total', '12.50')
            ->where('categories.data.0.percentage', 100));
});

it('keeps a closed month total when a new rate is cached', function (): void {
    Http::fake();
    $user = User::factory()->create();
    Expense::factory()->for($user)->create(['amount_usd' => '6.73', 'spent_on' => '2026-11-03']);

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

it('counts an expense with multiple receipt items once at its official amount alongside expenses without receipts', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $market = Category::query()->where('slug', 'mercado')->firstOrFail();
    $health = Category::query()->where('slug', 'salud')->firstOrFail();

    $withReceipt = Expense::factory()->for($user)->create([
        'category_id' => $market->id,
        'amount' => '13.00',
        'currency' => 'USD',
        'amount_usd' => '13.00',
        'spent_on' => '2026-11-05',
    ]);
    $receipt = Receipt::factory()->for($withReceipt)->create();
    ReceiptItem::factory()->for($receipt)->create(['position' => 0, 'line_total' => '9.00']);
    ReceiptItem::factory()->for($receipt)->create(['position' => 1, 'line_total' => '3.00']);

    Expense::factory()->for($user)->create([
        'category_id' => $health->id,
        'amount' => '7.00',
        'currency' => 'USD',
        'amount_usd' => '7.00',
        'spent_on' => '2026-11-06',
    ]);

    $this->actingAs($user)
        ->get(route('expenses.month', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('total', '20.00')
            ->has('categories.data', 2)
            ->where('categories.data.0.name', 'Mercado')
            ->where('categories.data.0.total', '13.00')
            ->where('categories.data.1.name', 'Salud')
            ->where('categories.data.1.total', '7.00'),
        );
});
