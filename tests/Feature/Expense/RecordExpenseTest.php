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
    $this->get(route('expenses.record'))->assertRedirect(route('login'));
});

it('shows the record screen with categories, payment methods and today rate', function (): void {
    $this->seed(CategorySeeder::class);
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>36,50000000</strong></div>'),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.record'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/record')
            ->has('categories.data', 9)
            ->has('paymentMethods', 5)
            ->where('todayRate.data.rate', '36.5000')
            ->where('todayRate.data.source', 'bcv')
            ->where('lastKnownRate', null));
});

it('serves the cached rate of today without any http request', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.record'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('todayRate.data.rate', '36.5000'));
    Http::assertNothingSent();
});

it('shows the last known rate when both sources fail', function (): void {
    ExchangeRate::factory()->fallback()->create(['date' => '2026-12-01', 'rate' => '35.0000']);
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.record'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('todayRate', null)
            ->where('lastKnownRate.data.rate', '35.0000')
            ->where('lastKnownRate.data.date', '2026-12-01')
            ->where('lastKnownRate.data.source', 'fallback'));
    $this->assertDatabaseCount('exchange_rates', 1);
});

it('shows null rates when both sources fail without stored rates', function (): void {
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.record'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('todayRate', null)
            ->where('lastKnownRate', null));
});

it('proposes the effective rate for a date on partial reload', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => hash_file('xxh128', public_path('build/manifest.json')),
            'X-Inertia-Partial-Component' => 'expenses/record',
            'X-Inertia-Partial-Data' => 'proposedRate',
        ])
        ->get(route('expenses.record', ['date' => '2026-12-05']))
        ->assertOk()
        ->assertJsonPath('props.proposedRate.data.rate', '36.5000')
        ->assertJsonPath('props.proposedRate.data.source', 'bcv')
        ->assertJsonMissingPath('props.categories');
    Http::assertNothingSent();
});

it('proposes null for a date that is not a plain Y-m-d date', function (string $date): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => hash_file('xxh128', public_path('build/manifest.json')),
            'X-Inertia-Partial-Component' => 'expenses/record',
            'X-Inertia-Partial-Data' => 'proposedRate',
        ])
        ->get(route('expenses.record', ['date' => $date]))
        ->assertOk()
        ->assertJsonPath('props.proposedRate', null);
})->with([
    'iso datetime' => ['2026-12-05T01:00:00.000Z'],
    'rolled over date' => ['2026-12-32'],
]);

it('proposes null for a date before every stored rate', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => hash_file('xxh128', public_path('build/manifest.json')),
            'X-Inertia-Partial-Component' => 'expenses/record',
            'X-Inertia-Partial-Data' => 'proposedRate',
        ])
        ->get(route('expenses.record', ['date' => '2026-12-01']))
        ->assertOk()
        ->assertJsonPath('props.proposedRate', null);
});

it('defers month totals and recent expenses on the first load', function (): void {
    Http::fake();
    Expense::factory()->create(['spent_on' => now()->toDateString()]);

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.record'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->missing('monthTotals')
            ->missing('recentExpenses'));
});

it('provides month totals and recent expenses on partial reload', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $user = User::factory()->create();
    $expense = Expense::factory()->for($user)->create([
        'spent_on' => now()->toDateString(),
        'amount_usd' => '6.73',
        'category_id' => Category::query()->where('slug', 'mercado')->first()->id,
    ]);

    $this->actingAs($user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => hash_file('xxh128', public_path('build/manifest.json')),
            'X-Inertia-Partial-Component' => 'expenses/record',
            'X-Inertia-Partial-Data' => 'monthTotals,recentExpenses',
        ])
        ->get(route('expenses.record'))
        ->assertOk()
        ->assertJsonPath('props.monthTotals.data.0.name', 'Mercado')
        ->assertJsonPath('props.monthTotals.data.0.total', '6.73')
        ->assertJsonPath('props.recentExpenses.data.0.id', $expense->id)
        ->assertJsonPath('props.recentExpenses.data.0.category.name', 'Mercado');
});

it('scopes record screen month totals and recent expenses to the authenticated user', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $market = Category::query()->where('slug', 'mercado')->first();
    $aliceExpense = Expense::factory()->for($alice)->create([
        'spent_on' => now()->toDateString(),
        'amount_usd' => '6.73',
        'category_id' => $market->id,
    ]);
    Expense::factory()->for($bob)->create([
        'spent_on' => now()->toDateString(),
        'amount_usd' => '50.00',
        'category_id' => $market->id,
    ]);

    $this->actingAs($alice)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => hash_file('xxh128', public_path('build/manifest.json')),
            'X-Inertia-Partial-Component' => 'expenses/record',
            'X-Inertia-Partial-Data' => 'monthTotals,recentExpenses',
        ])
        ->get(route('expenses.record'))
        ->assertOk()
        ->assertJsonCount(1, 'props.monthTotals.data')
        ->assertJsonPath('props.monthTotals.data.0.total', '6.73')
        ->assertJsonCount(1, 'props.recentExpenses.data')
        ->assertJsonPath('props.recentExpenses.data.0.id', $aliceExpense->id);
});

it('shares today rate with the other screens of the layout', function (string $route): void {
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->get(route($route))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('todayRate.data.rate', '36.5000'));
})->with(['expenses.index', 'expenses.month']);
