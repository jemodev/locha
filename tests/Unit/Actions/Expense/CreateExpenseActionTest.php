<?php

declare(strict_types=1);

use App\Actions\Expense\CreateExpenseAction;
use App\DataTransferObjects\Expense\CreateExpenseData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateMode;
use App\Enums\RateSource;
use App\Exceptions\Rates\RateUnavailableException;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

use function Pest\Laravel\freezeTime;

uses(TestCase::class, RefreshDatabase::class);

it('creates an expense with the effective rate and the computed usd amount', function (): void {
    Http::fake();
    $user = User::factory()->create();
    $category = Category::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $data = new CreateExpenseData(
        userId: $user->id,
        clientUuid: (string) Str::uuid(),
        amount: '245.60',
        currency: Currency::Ves,
        categoryId: $category->id,
        paymentMethod: PaymentMethod::Cash,
        spentOn: Date::parse('2026-12-05')->toImmutable(),
        notes: 'almuerzo',
        rateMode: RateMode::Auto,
        manualRate: null,
    );

    $expense = resolve(CreateExpenseAction::class)($data);

    expect($expense->user_id)->toBe($user->id)
        ->and($expense->amount)->toBe('245.60')
        ->and($expense->exchange_rate)->toBe('36.5000')
        ->and($expense->rate_source)->toBe(RateSource::Bcv)
        ->and($expense->amount_usd)->toBe('6.73')
        ->and($expense->spent_on->toDateString())->toBe('2026-12-05')
        ->and($expense->category_id)->toBe($category->id)
        ->and($expense->payment_method)->toBe(PaymentMethod::Cash)
        ->and($expense->notes)->toBe('almuerzo')
        ->and($expense->client_uuid)->toBe($data->clientUuid);
    $this->assertDatabaseCount('expenses', 1);
    Http::assertNothingSent();
});

it('returns the existing expense unchanged for a duplicated client_uuid of the same user', function (): void {
    Http::fake();
    $user = User::factory()->create();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $data = new CreateExpenseData(
        userId: $user->id,
        clientUuid: (string) Str::uuid(),
        amount: '245.60',
        currency: Currency::Ves,
        categoryId: Category::factory()->create()->id,
        paymentMethod: PaymentMethod::Cash,
        spentOn: Date::parse('2026-12-05')->toImmutable(),
        notes: null,
        rateMode: RateMode::Auto,
        manualRate: null,
    );
    $action = resolve(CreateExpenseAction::class);

    $first = $action($data);
    $second = $action($data);

    expect($second->id)->toBe($first->id)
        ->and($second->getAttributes())->toBe($first->fresh()->getAttributes());
    $this->assertDatabaseCount('expenses', 1);
});

it('creates separate expenses when different users send the same client_uuid', function (): void {
    Http::fake();
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $category = Category::factory()->create();
    $uuid = (string) Str::uuid();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    $action = resolve(CreateExpenseAction::class);

    $bobExpense = $action(new CreateExpenseData(
        userId: $bob->id,
        clientUuid: $uuid,
        amount: '100.00',
        currency: Currency::Ves,
        categoryId: $category->id,
        paymentMethod: PaymentMethod::Cash,
        spentOn: Date::parse('2026-12-05')->toImmutable(),
        notes: 'bob note',
        rateMode: RateMode::Auto,
        manualRate: null,
    ));

    $aliceExpense = $action(new CreateExpenseData(
        userId: $alice->id,
        clientUuid: $uuid,
        amount: '245.60',
        currency: Currency::Ves,
        categoryId: $category->id,
        paymentMethod: PaymentMethod::Cash,
        spentOn: Date::parse('2026-12-05')->toImmutable(),
        notes: 'alice note',
        rateMode: RateMode::Auto,
        manualRate: null,
    ));

    expect($aliceExpense->id)->not->toBe($bobExpense->id)
        ->and($aliceExpense->user_id)->toBe($alice->id)
        ->and($aliceExpense->notes)->toBe('alice note');
    $this->assertDatabaseCount('expenses', 2);
});

it('stores a manual rate with manual source and its usd amount', function (): void {
    Http::fake();
    $data = new CreateExpenseData(
        userId: User::factory()->create()->id,
        clientUuid: (string) Str::uuid(),
        amount: '245.60',
        currency: Currency::Ves,
        categoryId: Category::factory()->create()->id,
        paymentMethod: PaymentMethod::MobilePayment,
        spentOn: Date::parse('2026-12-05')->toImmutable(),
        notes: null,
        rateMode: RateMode::Manual,
        manualRate: '40.0000',
    );

    $expense = resolve(CreateExpenseAction::class)($data);

    expect($expense->exchange_rate)->toBe('40.0000')
        ->and($expense->rate_source)->toBe(RateSource::Manual)
        ->and($expense->amount_usd)->toBe('6.14');
    Http::assertNothingSent();
    $this->assertDatabaseCount('exchange_rates', 0);
});

it('keeps the original source when using the last known rate', function (): void {
    Http::fake();
    ExchangeRate::factory()->fallback()->create(['date' => '2026-12-01', 'rate' => '36.0000']);
    $data = new CreateExpenseData(
        userId: User::factory()->create()->id,
        clientUuid: (string) Str::uuid(),
        amount: '360.00',
        currency: Currency::Ves,
        categoryId: Category::factory()->create()->id,
        paymentMethod: PaymentMethod::Card,
        spentOn: Date::parse('2026-12-05')->toImmutable(),
        notes: null,
        rateMode: RateMode::LastKnown,
        manualRate: null,
    );

    $expense = resolve(CreateExpenseAction::class)($data);

    expect($expense->exchange_rate)->toBe('36.0000')
        ->and($expense->rate_source)->toBe(RateSource::Fallback)
        ->and($expense->amount_usd)->toBe('10.00');
});

it('does not create an expense when the rate is unavailable', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);
    $data = new CreateExpenseData(
        userId: User::factory()->create()->id,
        clientUuid: (string) Str::uuid(),
        amount: '245.60',
        currency: Currency::Ves,
        categoryId: Category::factory()->create()->id,
        paymentMethod: PaymentMethod::Cash,
        spentOn: now()->toImmutable(),
        notes: null,
        rateMode: RateMode::Auto,
        manualRate: null,
    );

    expect(fn () => resolve(CreateExpenseAction::class)($data))->toThrow(RateUnavailableException::class);
    $this->assertDatabaseCount('expenses', 0);
});

it('stores usd expenses at face value keeping the rate as reference', function (): void {
    Http::fake();
    $data = new CreateExpenseData(
        userId: User::factory()->create()->id,
        clientUuid: (string) Str::uuid(),
        amount: '10.00',
        currency: Currency::Usd,
        categoryId: Category::factory()->create()->id,
        paymentMethod: PaymentMethod::UsdtBinance,
        spentOn: Date::parse('2026-12-05')->toImmutable(),
        notes: null,
        rateMode: RateMode::Manual,
        manualRate: '36.5000',
    );

    $expense = resolve(CreateExpenseAction::class)($data);

    expect($expense->amount_usd)->toBe('10.00')
        ->and($expense->exchange_rate)->toBe('36.5000')
        ->and($expense->currency)->toBe(Currency::Usd);
});
