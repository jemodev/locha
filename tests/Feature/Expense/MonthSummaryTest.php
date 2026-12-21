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

it('compares a closed month against the full previous month with daily totals isolated by user', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $alice = User::factory()->create();
    $bob = User::factory()->create();

    $this->travelTo('2026-12-21 12:00:00');

    Expense::factory()->for($alice)->create(['amount_usd' => '40.00', 'spent_on' => '2026-10-10']);
    Expense::factory()->for($alice)->create(['amount_usd' => '10.00', 'spent_on' => '2026-10-25']);
    Expense::factory()->for($alice)->create(['amount_usd' => '30.00', 'spent_on' => '2026-11-03']);
    Expense::factory()->for($alice)->create(['amount_usd' => '30.00', 'spent_on' => '2026-11-03']);
    Expense::factory()->for($alice)->create(['amount_usd' => '15.00', 'spent_on' => '2026-11-18']);
    Expense::factory()->for($bob)->create(['amount_usd' => '999.00', 'spent_on' => '2026-10-15']);
    Expense::factory()->for($bob)->create(['amount_usd' => '888.00', 'spent_on' => '2026-11-03']);

    $this->actingAs($alice)
        ->get(route('expenses.month', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('total', '75.00')
            ->where('comparison.current_period_total', '75.00')
            ->where('comparison.previous_total', '50.00')
            ->where('comparison.difference', '25.00')
            ->where('comparison.percentage_change', 50)
            ->where('comparison.is_partial', false)
            ->where('comparison.is_future', false)
            ->where('comparison.previous_start', '2026-10-01')
            ->where('comparison.previous_end', '2026-10-31')
            ->where('comparison.current_end', '2026-11-30')
            ->where('comparison.expense_count', 3)
            ->has('dailyTotals', 30)
            ->where('dailyTotals.2.date', '2026-11-03')
            ->where('dailyTotals.2.total', '60.00')
            ->where('dailyTotals.2.count', 2)
            ->where('dailyTotals.17.date', '2026-11-18')
            ->where('dailyTotals.17.total', '15.00')
            ->where('dailyTotals.17.count', 1)
            ->where('dailyTotals.0.total', '0.00')
            ->where('dailyTotals.0.count', 0),
        );
});

it('compares the current month-to-date against the same days of the previous month and clamps shorter months', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();

    $this->travelTo('2026-03-31 12:00:00');

    // February 2026 has 28 days
    Expense::factory()->for($user)->create(['amount_usd' => '40.00', 'spent_on' => '2026-02-28']);
    Expense::factory()->for($user)->create(['amount_usd' => '30.00', 'spent_on' => '2026-03-10']);

    $this->actingAs($user)
        ->get(route('expenses.month', ['month' => '2026-03']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('comparison.is_partial', true)
            ->where('comparison.current_end', '2026-03-31')
            ->where('comparison.previous_start', '2026-02-01')
            ->where('comparison.previous_end', '2026-02-28')
            ->where('comparison.previous_total', '40.00')
            ->where('comparison.current_period_total', '30.00')
            ->where('comparison.difference', '-10.00')
            ->where('comparison.percentage_change', -25),
        );

    // Mid-month comparison: 2026-12-10 compares 2026-12-01..10 vs 2026-11-01..10 (ignores 2026-11-25)
    $this->travelTo('2026-12-10 12:00:00');
    Expense::factory()->for($user)->create(['amount_usd' => '20.00', 'spent_on' => '2026-11-05']);
    Expense::factory()->for($user)->create(['amount_usd' => '80.00', 'spent_on' => '2026-11-25']);
    Expense::factory()->for($user)->create(['amount_usd' => '10.00', 'spent_on' => '2026-12-04']);

    $this->actingAs($user)
        ->get(route('expenses.month', ['month' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('comparison.is_partial', true)
            ->where('comparison.previous_start', '2026-11-01')
            ->where('comparison.previous_end', '2026-11-10')
            ->where('comparison.previous_total', '20.00')
            ->where('comparison.current_period_total', '10.00')
            ->where('comparison.difference', '-10.00')
            ->where('comparison.percentage_change', -50),
        );
});

it('returns null percentage_change for zero baseline and future empty months', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();

    $this->travelTo('2026-12-21 12:00:00');

    Expense::factory()->for($user)->create(['amount_usd' => '25.00', 'spent_on' => '2026-12-05']);

    // Base zero: previous month (November) has 0.00
    $this->actingAs($user)
        ->get(route('expenses.month', ['month' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('comparison.previous_total', '0.00')
            ->where('comparison.current_period_total', '25.00')
            ->where('comparison.difference', '25.00')
            ->where('comparison.percentage_change', null),
        );

    // Future empty month (January 2027)
    $this->actingAs($user)
        ->get(route('expenses.month', ['month' => '2027-01']))
        ->assertOk()
        ->assertInertia(fn (Assert $page): Assert => $page
            ->where('comparison.is_future', true)
            ->where('comparison.percentage_change', null)
            ->where('comparison.expense_count', 0),
        );
});
