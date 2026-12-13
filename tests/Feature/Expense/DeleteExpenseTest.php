<?php

declare(strict_types=1);

use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;

it('redirects guests to login', function (): void {
    $expense = Expense::factory()->create();

    $this->delete(route('expenses.destroy', $expense))->assertRedirect(route('login'));
});

it('deletes the expense and redirects to its month with a toast', function (): void {
    Http::fake();
    $expense = Expense::factory()->create(['spent_on' => '2026-11-03']);

    $response = $this->actingAs($expense->user)
        ->delete(route('expenses.destroy', $expense));

    $response->assertRedirect(route('expenses.index', ['month' => '2026-11']));
    $response->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Gasto borrado.']);
    $this->assertDatabaseMissing('expenses', ['id' => $expense->id]);
});

it('forbids another user from deleting an expense', function (): void {
    Http::fake();
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create(['spent_on' => '2026-11-03']);

    $this->actingAs($other)
        ->delete(route('expenses.destroy', $expense))
        ->assertForbidden();

    $this->assertDatabaseHas('expenses', ['id' => $expense->id, 'user_id' => $owner->id]);
});

it('stops counting the deleted expense in totals and csv', function (): void {
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-11-01', 'rate' => '36.5000']);
    $user = User::factory()->create();
    $expense = Expense::factory()->for($user)->create(['spent_on' => '2026-11-03', 'amount_usd' => '6.73']);

    $this->actingAs($user)->delete(route('expenses.destroy', $expense));

    expect(Expense::query()->inMonth(Date::parse('2026-11-01'))->totalsByCategory())->toHaveCount(0);

    $csv = $this->actingAs($user)
        ->get(route('expenses.export', ['month' => '2026-11']))
        ->streamedContent();

    expect($csv)->toBe("\xEF\xBB\xBF".'fecha;renglón;método de pago;monto;moneda;tasa;fuente de tasa;USD'."\n");
});

it('returns 404 for an unknown expense', function (): void {
    $this->actingAs(User::factory()->create())
        ->delete(route('expenses.destroy', ['expense' => 999999]))
        ->assertNotFound();
});
