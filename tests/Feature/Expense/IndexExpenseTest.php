<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;

it('redirects guests to login', function (): void {
    $this->get(route('expenses.index'))->assertRedirect(route('login'));
});

it('lists only the requested month newest first with navigation months', function (): void {
    Http::fake();
    $user = User::factory()->create();
    $early = Expense::factory()->for($user)->create(['spent_on' => '2026-11-03']);
    $lateFirst = Expense::factory()->for($user)->create(['spent_on' => '2026-11-20']);
    $lateSecond = Expense::factory()->for($user)->create(['spent_on' => '2026-11-20']);
    Expense::factory()->for($user)->create(['spent_on' => '2026-12-01']);
    ExchangeRate::factory()->create(['date' => '2026-11-01', 'rate' => '36.5000']);

    $this->actingAs($user)
        ->get(route('expenses.index', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('expenses/index')
            ->where('month', '2026-11')
            ->where('prevMonth', '2026-10')
            ->where('nextMonth', '2026-12')
            ->has('expenses.data', 3)
            ->where('expenses.data.0.id', $lateSecond->id)
            ->where('expenses.data.1.id', $lateFirst->id)
            ->where('expenses.data.2.id', $early->id));
});

it('lists only the authenticated user expenses for the month', function (): void {
    Http::fake();
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $aliceExpense = Expense::factory()->for($alice)->create(['spent_on' => '2026-11-05']);
    Expense::factory()->for($bob)->create(['spent_on' => '2026-11-10']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-11-01', 'rate' => '36.5000']);

    $this->actingAs($alice)
        ->get(route('expenses.index', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('expenses.data', 1)
            ->where('expenses.data.0.id', $aliceExpense->id)
            ->has('dayRates.2026-11-05')
            ->missing('dayRates.2026-11-10'));
});

it('exposes the effective rate per day for weekends and pre-month rates', function (): void {
    Http::fake();
    $user = User::factory()->create();
    ExchangeRate::factory()->fallback()->create(['date' => '2026-10-20', 'rate' => '30.0000']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    Expense::factory()->for($user)->create(['spent_on' => '2026-12-05']);
    Expense::factory()->for($user)->create(['spent_on' => '2026-11-03']);

    $this->actingAs($user)
        ->get(route('expenses.index', ['month' => '2026-12']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dayRates.2026-12-05.rate', '36.5000')
            ->where('dayRates.2026-12-05.source', 'bcv')
            ->where('dayRates.2026-12-05.date', '2026-12-04'));

    $this->actingAs($user)
        ->get(route('expenses.index', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('dayRates.2026-11-03.rate', '30.0000')
            ->where('dayRates.2026-11-03.source', 'fallback')
            ->where('dayRates.2026-11-03.date', '2026-10-20'));
});

it('defaults to the current month', function (): void {
    Http::fake();
    $user = User::factory()->create();
    Expense::factory()->for($user)->create(['spent_on' => now()->toDateString()]);

    $this->actingAs($user)
        ->get(route('expenses.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('month', now()->format('Y-m'))
            ->has('expenses.data', 1));
});

it('shows an empty month without errors', function (): void {
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->get(route('expenses.index', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('expenses.data', 0)
            ->where('dayRates', []));
});

it('rejects an invalid month', function (string $month): void {
    $this->actingAs(User::factory()->create())
        ->get(route('expenses.index', ['month' => $month]))
        ->assertInvalid(['month']);
})->with([
    'month thirteen' => ['2026-13'],
    'garbage' => ['garbage'],
    'full date' => ['2026-11-01'],
]);

it('labels usd expenses and exposes their category and method label', function (): void {
    Http::fake();
    $user = User::factory()->create();
    $expense = Expense::factory()->for($user)->usd()->create(['spent_on' => '2026-11-10']);

    $this->actingAs($user)
        ->get(route('expenses.index', ['month' => '2026-11']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('expenses.data.0.paid_in_usd', true)
            ->where('expenses.data.0.payment_method', $expense->payment_method->value)
            ->where('expenses.data.0.payment_method_label', $expense->payment_method->label())
            ->where('expenses.data.0.category.id', $expense->category_id)
            ->where('expenses.data.0.spent_on', '2026-11-10'));
});
