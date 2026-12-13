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
    $expense = Expense::factory()->create();

    $this->get(route('expenses.edit', $expense))->assertRedirect(route('login'));
    $this->put(route('expenses.update', $expense), [])->assertRedirect(route('login'));
});

it('shows the edit screen with the expense and the catalog props', function (): void {
    Http::fake();
    $this->seed(CategorySeeder::class);
    $expense = Expense::factory()->create([
        'spent_on' => '2026-12-05',
        'category_id' => Category::query()->ordered()->first()->id,
    ]);

    $this->actingAs($expense->user)
        ->get(route('expenses.edit', $expense))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/edit')
            ->where('expense.data.id', $expense->id)
            ->where('expense.data.amount', $expense->amount)
            ->has('categories.data', 9)
            ->has('paymentMethods', 5));
});

it('updates the expense with a manual rate and redirects to the month list', function (): void {
    Http::fake();
    $expense = Expense::factory()->create([
        'amount' => '245.60',
        'currency' => 'VES',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '6.73',
        'spent_on' => '2026-12-05',
    ]);

    $response = $this->actingAs($expense->user)
        ->put(route('expenses.update', $expense), [
            'amount' => '245,60',
            'currency' => 'VES',
            'category_id' => $expense->category_id,
            'payment_method' => 'cash',
            'spent_on' => '2026-12-05',
            'notes' => null,
            'rate_mode' => 'manual',
            'exchange_rate' => '40,0000',
        ]);

    $response->assertRedirect(route('expenses.index', ['month' => '2026-12']));
    $response->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Gasto actualizado.']);
    $this->assertDatabaseHas('expenses', [
        'id' => $expense->id,
        'exchange_rate' => 40.0000,
        'rate_source' => 'manual',
        'amount_usd' => 6.14,
    ]);
});

it('forbids another user from editing or updating an expense', function (): void {
    Http::fake();
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create([
        'amount' => '245.60',
        'notes' => 'original',
        'spent_on' => '2026-12-05',
    ]);

    $this->actingAs($other)
        ->get(route('expenses.edit', $expense))
        ->assertForbidden();

    $this->actingAs($other)
        ->put(route('expenses.update', $expense), [
            'amount' => '999,00',
            'currency' => 'VES',
            'category_id' => $expense->category_id,
            'payment_method' => 'cash',
            'spent_on' => '2026-12-05',
            'notes' => 'tampered',
            'rate_mode' => 'manual',
            'exchange_rate' => '40,0000',
        ])
        ->assertForbidden();

    $this->assertDatabaseHas('expenses', [
        'id' => $expense->id,
        'user_id' => $owner->id,
        'amount' => 245.60,
        'notes' => 'original',
    ]);
});

it('rejects invalid fields', function (string $field, array $overrides): void {
    $expense = Expense::factory()->create(['spent_on' => '2026-12-05']);

    $payload = array_merge([
        'amount' => '245,60',
        'currency' => 'VES',
        'category_id' => $expense->category_id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-05',
        'notes' => null,
        'rate_mode' => 'auto',
    ], $overrides);

    $this->actingAs($expense->user)
        ->put(route('expenses.update', $expense), $payload)
        ->assertInvalid([$field]);
})->with([
    'zero amount' => ['amount', ['amount' => '0']],
    'unknown category' => ['category_id', ['category_id' => 999999]],
    'future date' => ['spent_on', ['spent_on' => '2027-01-01']],
    'manual without rate' => ['exchange_rate', ['rate_mode' => 'manual']],
    'missing spent_on' => ['spent_on', ['spent_on' => null]],
]);

it('proposes today rate on partial reload the same way the save resolves it', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-10', 'rate' => '35.0000']);
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>36,50000000</strong></div>'),
    ]);
    $expense = Expense::factory()->create(['spent_on' => '2026-12-10']);

    $this->actingAs($expense->user)
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => hash_file('xxh128', public_path('build/manifest.json')),
            'X-Inertia-Partial-Component' => 'expenses/edit',
            'X-Inertia-Partial-Data' => 'proposedRate',
        ])
        ->get(route('expenses.edit', ['expense' => $expense, 'date' => now()->toDateString()]))
        ->assertOk()
        ->assertJsonPath('props.proposedRate.data.rate', '36.5000');
    Http::assertSentCount(1);
});

it('returns 404 for an unknown expense', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('expenses.edit', ['expense' => 999999]))
        ->assertNotFound();

    $this->actingAs(User::factory()->create())
        ->put(route('expenses.update', ['expense' => 999999]), [])
        ->assertNotFound();
});

it('rejects with a generic error when the new date has no rate', function (): void {
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);
    $expense = Expense::factory()->create(['spent_on' => '2026-12-05']);

    $this->actingAs($expense->user)
        ->put(route('expenses.update', $expense), [
            'amount' => '245,60',
            'currency' => 'VES',
            'category_id' => $expense->category_id,
            'payment_method' => 'cash',
            'spent_on' => '2026-11-01',
            'notes' => null,
            'rate_mode' => 'auto',
        ])
        ->assertInvalid(['exchange_rate']);

    expect($expense->fresh()->exchange_rate)->toBe($expense->exchange_rate);
});
