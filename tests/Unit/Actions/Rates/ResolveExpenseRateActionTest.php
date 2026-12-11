<?php

declare(strict_types=1);

use App\Actions\Rates\ResolveExpenseRateAction;
use App\Enums\RateMode;
use App\Enums\RateSource;
use App\Exceptions\Rates\RateUnavailableException;
use App\Models\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

use function Pest\Laravel\freezeTime;

uses(TestCase::class, RefreshDatabase::class);

it('returns the manual rate with manual source and the spent date', function (): void {
    Http::fake();

    $quote = resolve(ResolveExpenseRateAction::class)(Date::parse('2026-12-05')->toImmutable(), RateMode::Manual, '40.0000');

    expect($quote->rate)->toBe('40.0000')
        ->and($quote->source)->toBe(RateSource::Manual)
        ->and($quote->date->toDateString())->toBe('2026-12-05');
    Http::assertNothingSent();
    $this->assertDatabaseCount('exchange_rates', 0);
});

it('returns the latest known rate keeping its source', function (): void {
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-01', 'rate' => '36.0000']);
    ExchangeRate::factory()->fallback()->create(['date' => '2026-12-03', 'rate' => '37.0000']);

    $quote = resolve(ResolveExpenseRateAction::class)(Date::parse('2026-12-05')->toImmutable(), RateMode::LastKnown, null);

    expect($quote->rate)->toBe('37.0000')
        ->and($quote->source)->toBe(RateSource::Fallback);
    Http::assertNothingSent();
});

it('throws when last_known has no stored rate', function (): void {
    Http::fake();

    expect(fn () => resolve(ResolveExpenseRateAction::class)(Date::parse('2026-12-05')->toImmutable(), RateMode::LastKnown, null))
        ->toThrow(RateUnavailableException::class);
});

it('proposes the effective rate for a past date without http', function (): void {
    freezeTime();
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);

    $quote = resolve(ResolveExpenseRateAction::class)(Date::parse('2026-12-05')->toImmutable(), RateMode::Auto, null);

    expect($quote->rate)->toBe('36.5000')
        ->and($quote->source)->toBe(RateSource::Bcv);
    Http::assertNothingSent();
});

it('uses the cached rate of today without http in auto mode', function (): void {
    freezeTime();
    Http::fake();
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);

    $quote = resolve(ResolveExpenseRateAction::class)(now()->toImmutable(), RateMode::Auto, null);

    expect($quote->rate)->toBe('36.5000');
    Http::assertNothingSent();
});

it('fetches today on demand in auto mode when it is not cached', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>36,50000000</strong></div>'),
    ]);

    $quote = resolve(ResolveExpenseRateAction::class)(now()->toImmutable(), RateMode::Auto, null);

    expect($quote->rate)->toBe('36.5000')
        ->and($quote->source)->toBe(RateSource::Bcv);
    $this->assertDatabaseHas('exchange_rates', ['date' => now()->toDateString(), 'source' => RateSource::Bcv->value]);
    Http::assertSentCount(1);
});

it('falls back to the effective rate when today cannot be fetched', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-01', 'rate' => '35.0000']);

    $quote = resolve(ResolveExpenseRateAction::class)(now()->toImmutable(), RateMode::Auto, null);

    expect($quote->rate)->toBe('35.0000');
});

it('throws when auto mode has no effective rate for today', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);

    expect(fn () => resolve(ResolveExpenseRateAction::class)(now()->toImmutable(), RateMode::Auto, null))
        ->toThrow(RateUnavailableException::class);
});

it('throws for a past date without any rate and without http', function (): void {
    Http::fake();

    expect(fn () => resolve(ResolveExpenseRateAction::class)(Date::parse('2026-12-05')->toImmutable(), RateMode::Auto, null))
        ->toThrow(RateUnavailableException::class);
    Http::assertNothingSent();
});
