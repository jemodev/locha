<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

use function Pest\Laravel\freezeTime;

function expensePayload(array $overrides = []): array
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

it('redirects guests to login', function (): void {
    $this->post(route('expenses.store'), expensePayload())->assertRedirect(route('login'));
});

it('stores a ves expense with the effective rate and computed usd amount', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $payload = expensePayload();

    $response = $this->actingAs(User::factory()->create())->post(route('expenses.store'), $payload);

    $response->assertRedirect(route('expenses.record'));
    $response->assertSessionHas('inertia.flash_data.toast', ['type' => 'success', 'message' => 'Gasto guardado.']);
    $this->assertDatabaseHas('expenses', [
        'client_uuid' => $payload['client_uuid'],
        'amount' => 245.60,
        'currency' => 'VES',
        'exchange_rate' => 36.5000,
        'rate_source' => 'bcv',
        'amount_usd' => 6.73,
        'spent_on' => '2026-12-05',
    ]);
});

it('stores a usd expense at face value', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);

    $this->actingAs(User::factory()->create())
        ->post(route('expenses.store'), expensePayload(['amount' => '10', 'currency' => 'USD']));

    $this->assertDatabaseHas('expenses', ['amount' => 10, 'currency' => 'USD', 'amount_usd' => 10.00, 'exchange_rate' => 36.5000]);
});

it('ignores a client sent amount_usd', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);

    $this->actingAs(User::factory()->create())
        ->post(route('expenses.store'), expensePayload(['amount_usd' => '999.99']));

    $this->assertDatabaseHas('expenses', ['amount_usd' => 6.73]);
});

it('rejects invalid fields', function (string $field, array $overrides): void {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('expenses.store'), expensePayload($overrides));

    $response->assertInvalid([$field]);
    $this->assertDatabaseCount('expenses', 0);
})->with([
    'empty amount' => ['amount', ['amount' => '']],
    'zero amount' => ['amount', ['amount' => '0']],
    'negative amount' => ['amount', ['amount' => '-5']],
    'amount with three decimals' => ['amount', ['amount' => '245,605']],
    'missing category' => ['category_id', ['category_id' => null]],
    'unknown category' => ['category_id', ['category_id' => 999999]],
    'unknown payment method' => ['payment_method', ['payment_method' => 'bitcoin']],
    'future date' => ['spent_on', ['spent_on' => now()->addDay()->toDateString()]],
    'datetime with timezone' => ['spent_on', ['spent_on' => '2026-12-05T01:00:00.000Z']],
    'notes over 500' => ['notes', ['notes' => str_repeat('a', 501)]],
    'invalid client uuid' => ['client_uuid', ['client_uuid' => 'nope']],
    'unknown rate mode' => ['rate_mode', ['rate_mode' => 'crypto']],
    'manual without rate' => ['exchange_rate', ['rate_mode' => 'manual']],
    'manual rate with five decimals' => ['exchange_rate', ['rate_mode' => 'manual', 'exchange_rate' => '36,12345']],
    'manual rate zero' => ['exchange_rate', ['rate_mode' => 'manual', 'exchange_rate' => '0']],
]);

it('reports validation errors in spanish', function (): void {
    $response = $this->actingAs(User::factory()->create())
        ->post(route('expenses.store'), expensePayload([
            'amount' => '',
            'category_id' => null,
            'payment_method' => null,
            'notes' => str_repeat('a', 501),
        ]));

    $response->assertInvalid([
        'amount' => 'El campo monto es obligatorio.',
        'category_id' => 'El campo categoría es obligatorio.',
        'payment_method' => 'El campo método de pago es obligatorio.',
        'notes' => 'El campo nota no debe tener más de 500 caracteres.',
    ]);
});

it('defaults to today and today rate when no date is sent', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>36,50000000</strong></div>'),
    ]);
    $payload = expensePayload();
    unset($payload['spent_on']);

    $this->actingAs(User::factory()->create())->post(route('expenses.store'), $payload);

    $this->assertDatabaseHas('expenses', [
        'client_uuid' => $payload['client_uuid'],
        'spent_on' => now()->toDateString(),
        'exchange_rate' => 36.5000,
        'rate_source' => 'bcv',
    ]);
});

it('stores a manual rate with manual source', function (): void {
    $this->actingAs(User::factory()->create())
        ->post(route('expenses.store'), expensePayload(['rate_mode' => 'manual', 'exchange_rate' => '40,0000']));

    $this->assertDatabaseHas('expenses', ['exchange_rate' => 40.0000, 'rate_source' => 'manual', 'amount_usd' => 6.14]);
    $this->assertDatabaseCount('exchange_rates', 0);
});

it('rejects with a generic validation error when no rate is available', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);
    $payload = expensePayload(['spent_on' => now()->toDateString()]);

    $response = $this->actingAs(User::factory()->create())->post(route('expenses.store'), $payload);

    $response->assertInvalid(['exchange_rate']);
    expect(session('errors')->first('exchange_rate'))->not->toContain('Service Unavailable');
    $this->assertDatabaseCount('expenses', 0);
});

it('is idempotent for a duplicated client_uuid', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $payload = expensePayload();
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('expenses.store'), $payload)->assertRedirect(route('expenses.record'));
    $this->actingAs($user)->post(route('expenses.store'), $payload)->assertRedirect(route('expenses.record'));

    $this->assertDatabaseCount('expenses', 1);
});

it('assigns the authenticated user and ignores user_id from the payload', function (): void {
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $payload = expensePayload(['user_id' => $bob->id]);

    $this->actingAs($alice)->post(route('expenses.store'), $payload)->assertRedirect(route('expenses.record'));

    $this->assertDatabaseHas('expenses', [
        'client_uuid' => $payload['client_uuid'],
        'user_id' => $alice->id,
    ]);
});
