<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

function syncPayload(array $overrides = []): array
{
    return array_merge([
        'client_uuid' => (string) Str::uuid(),
        'amount' => '245,60',
        'currency' => 'VES',
        'category_id' => Category::factory()->create()->id,
        'payment_method' => 'cash',
        'spent_on' => '2026-12-05',
        'notes' => null,
        'rate_mode' => 'auto',
    ], $overrides);
}

it('returns 401 without a session', function (): void {
    $this->postJson(route('expenses.sync'), syncPayload())->assertUnauthorized();
});

it('creates the expense with 201 and the effective rate', function (): void {
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $payload = syncPayload();

    $response = $this->actingAs(User::factory()->create())
        ->postJson(route('expenses.sync'), $payload);

    $response->assertCreated();
    $response->assertJsonPath('data.amount_usd', '6.73');
    $response->assertJsonPath('data.rate_source', 'bcv');
    $this->assertDatabaseHas('expenses', ['client_uuid' => $payload['client_uuid'], 'amount_usd' => 6.73]);
});

it('returns 200 without modifying the expense for a repeated client_uuid', function (): void {
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $payload = syncPayload();
    $user = User::factory()->create();

    $first = $this->actingAs($user)->postJson(route('expenses.sync'), $payload);
    $second = $this->actingAs($user)->postJson(route('expenses.sync'), array_merge($payload, ['amount' => '999,00']));

    $first->assertCreated();
    $second->assertOk();
    $second->assertJsonPath('data.id', $first->json('data.id'));
    $second->assertJsonPath('data.amount', '245.60');
    $this->assertDatabaseCount('expenses', 1);
});

it('respects a manual rate', function (): void {
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->postJson(route('expenses.sync'), syncPayload(['rate_mode' => 'manual', 'exchange_rate' => '40,0000']))
        ->assertCreated()
        ->assertJsonPath('data.rate_source', 'manual')
        ->assertJsonPath('data.amount_usd', '6.14');
});

it('returns 422 with field errors for invalid data', function (): void {
    $this->actingAs(User::factory()->create())
        ->postJson(route('expenses.sync'), syncPayload(['amount' => '0']))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['amount']);
});

it('returns 422 with a generic message when no rate is available', function (): void {
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);

    $response = $this->actingAs(User::factory()->create())
        ->postJson(route('expenses.sync'), syncPayload(['spent_on' => '2026-11-01']));

    $response->assertUnprocessable();
    $response->assertJsonValidationErrors(['exchange_rate']);
    expect($response->json('errors.exchange_rate.0'))->not->toContain('Service Unavailable');
    $this->assertDatabaseCount('expenses', 0);
});

it('assigns the authenticated user and ignores user_id from the sync payload', function (): void {
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $payload = syncPayload(['user_id' => $bob->id]);

    $this->actingAs($alice)
        ->postJson(route('expenses.sync'), $payload)
        ->assertCreated();

    $this->assertDatabaseHas('expenses', [
        'client_uuid' => $payload['client_uuid'],
        'user_id' => $alice->id,
    ]);
});

it('creates a new expense when another user already owns the same client_uuid', function (): void {
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $bobExpense = Expense::factory()->for($bob)->create([
        'amount' => '999.00',
        'notes' => 'bob private note',
    ]);
    $payload = syncPayload([
        'client_uuid' => $bobExpense->client_uuid,
        'amount' => '245,60',
        'notes' => 'alice note',
    ]);

    $response = $this->actingAs($alice)->postJson(route('expenses.sync'), $payload);

    $response->assertCreated();
    expect($response->json('data.id'))->not->toBe($bobExpense->id)
        ->and($response->json('data.notes'))->toBe('alice note')
        ->and($response->json('data.amount'))->toBe('245.60');
    $this->assertDatabaseCount('expenses', 2);
    $this->assertDatabaseHas('expenses', [
        'id' => $bobExpense->id,
        'user_id' => $bob->id,
        'notes' => 'bob private note',
    ]);
    $this->assertDatabaseHas('expenses', [
        'id' => $response->json('data.id'),
        'user_id' => $alice->id,
        'client_uuid' => $bobExpense->client_uuid,
    ]);
});
