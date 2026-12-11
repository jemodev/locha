<?php

declare(strict_types=1);

use App\Actions\Expense\UpdateExpenseAction;
use App\DataTransferObjects\Expense\UpdateExpenseData;
use App\Enums\Currency;
use App\Enums\RateMode;
use App\Enums\RateSource;
use App\Models\ExchangeRate;
use App\Models\Expense;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function updateData(Expense $expense, array $overrides = []): UpdateExpenseData
{
    return new UpdateExpenseData(
        amount: $overrides['amount'] ?? $expense->amount,
        currency: $overrides['currency'] ?? $expense->currency,
        categoryId: $overrides['category_id'] ?? $expense->category_id,
        paymentMethod: $overrides['payment_method'] ?? $expense->payment_method,
        spentOn: $overrides['spent_on'] ?? $expense->spent_on->toImmutable(),
        notes: $overrides['notes'] ?? $expense->notes,
        rateMode: $overrides['rate_mode'] ?? RateMode::Auto,
        manualRate: $overrides['manual_rate'] ?? null,
    );
}

it('recalculates with a manual rate and marks the source manual', function (): void {
    Http::fake();
    $expense = Expense::factory()->create([
        'amount' => '245.60',
        'currency' => Currency::Ves,
        'exchange_rate' => '36.5000',
        'rate_source' => RateSource::Bcv,
        'amount_usd' => '6.73',
        'spent_on' => '2026-12-05',
    ]);

    $updated = resolve(UpdateExpenseAction::class)($expense, updateData($expense, [
        'rate_mode' => RateMode::Manual,
        'manual_rate' => '40.0000',
    ]));

    expect($updated->amount_usd)->toBe('6.14')
        ->and($updated->exchange_rate)->toBe('40.0000')
        ->and($updated->rate_source)->toBe(RateSource::Manual);
});

it('resolves the effective rate when the date changes', function (): void {
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-07', 'rate' => '40.0000']);
    $expense = Expense::factory()->create([
        'amount' => '245.60',
        'currency' => Currency::Ves,
        'exchange_rate' => '36.5000',
        'rate_source' => RateSource::Bcv,
        'amount_usd' => '6.73',
        'spent_on' => '2026-12-05',
    ]);

    $updated = resolve(UpdateExpenseAction::class)($expense, updateData($expense, [
        'spent_on' => Date::parse('2026-12-08')->toImmutable(),
    ]));

    expect($updated->exchange_rate)->toBe('40.0000')
        ->and($updated->amount_usd)->toBe('6.14')
        ->and($updated->spent_on->toDateString())->toBe('2026-12-08');
});

it('keeps the stored rate when neither date nor rate mode change', function (): void {
    Http::fake();
    $expense = Expense::factory()->create([
        'amount' => '245.60',
        'currency' => Currency::Ves,
        'exchange_rate' => '36.5000',
        'rate_source' => RateSource::Bcv,
        'amount_usd' => '6.73',
        'spent_on' => '2026-12-05',
    ]);

    $updated = resolve(UpdateExpenseAction::class)($expense, updateData($expense, [
        'amount' => '491.20',
    ]));

    expect($updated->exchange_rate)->toBe('36.5000')
        ->and($updated->rate_source)->toBe(RateSource::Bcv)
        ->and($updated->amount_usd)->toBe('13.46');
});

it('recalculates at face value when the currency changes to usd', function (): void {
    Http::fake();
    $expense = Expense::factory()->create([
        'amount' => '245.60',
        'currency' => Currency::Ves,
        'exchange_rate' => '36.5000',
        'rate_source' => RateSource::Bcv,
        'amount_usd' => '6.73',
        'spent_on' => '2026-12-05',
    ]);

    $updated = resolve(UpdateExpenseAction::class)($expense, updateData($expense, [
        'amount' => '10.00',
        'currency' => Currency::Usd,
    ]));

    expect($updated->amount_usd)->toBe('10.00')
        ->and($updated->exchange_rate)->toBe('36.5000');
});

it('does not touch any other expense', function (): void {
    Http::fake();
    $expense = Expense::factory()->create(['amount' => '245.60', 'amount_usd' => '6.73', 'spent_on' => '2026-12-05']);
    $other = Expense::factory()->create(['amount' => '100.00', 'amount_usd' => '2.74', 'spent_on' => '2026-12-05']);

    resolve(UpdateExpenseAction::class)($expense, updateData($expense, ['amount' => '491.20']));

    expect($other->fresh()->amount_usd)->toBe('2.74')
        ->and($other->fresh()->amount)->toBe('100.00');
});
