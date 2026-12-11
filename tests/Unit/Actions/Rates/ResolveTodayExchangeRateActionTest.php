<?php

declare(strict_types=1);

use App\Actions\Rates\ResolveTodayExchangeRateAction;
use App\Enums\RateSource;
use App\Models\ExchangeRate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

use function Pest\Laravel\freezeTime;

uses(TestCase::class, RefreshDatabase::class);

it('returns the cached rate of today without any http request', function (): void {
    freezeTime();
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();

    $quote = resolve(ResolveTodayExchangeRateAction::class)();

    expect($quote->rate)->toBe('36.5000')
        ->and($quote->source)->toBe(RateSource::Bcv)
        ->and($quote->date->toDateString())->toBe(now()->toDateString());
    Http::assertNothingSent();
});

it('fetches from bcv and caches today\'s rate with source bcv', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>36,50000000</strong></div>'),
        've.dolarapi.com/*' => Http::response(['promedio' => 40.0]),
    ]);

    $quote = resolve(ResolveTodayExchangeRateAction::class)();

    expect($quote->rate)->toBe('36.5000')
        ->and($quote->source)->toBe(RateSource::Bcv);
    $this->assertDatabaseHas('exchange_rates', [
        'date' => now()->toDateString(),
        'rate' => '36.5000',
        'source' => RateSource::Bcv->value,
    ]);
    Http::assertSentCount(1);
});

it('falls back to dolarapi and caches with source fallback when bcv fails', function (string $failure): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => $failure === '5xx' ? Http::response('Service Unavailable', 503) : Http::failedConnection(),
        've.dolarapi.com/*' => Http::response(['promedio' => 36.5]),
    ]);

    $quote = resolve(ResolveTodayExchangeRateAction::class)();

    expect($quote->rate)->toBe('36.5000')
        ->and($quote->source)->toBe(RateSource::Fallback);
    $this->assertDatabaseHas('exchange_rates', [
        'date' => now()->toDateString(),
        'source' => RateSource::Fallback->value,
    ]);
})->with(['5xx', 'connection']);

it('returns null without creating a rate when both sources fail', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('Service Unavailable', 503),
        've.dolarapi.com/*' => Http::failedConnection(),
    ]);

    expect(resolve(ResolveTodayExchangeRateAction::class)())->toBeNull();
    $this->assertDatabaseCount('exchange_rates', 0);
});

it('returns the rate stored by a concurrent request instead of failing', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => function () {
            ExchangeRate::factory()->create([
                'date' => now()->toDateString(),
                'rate' => '40.0000',
                'source' => RateSource::Bcv,
            ]);

            return Http::response('<div id="dolar"><strong>36,50000000</strong></div>');
        },
    ]);

    $quote = resolve(ResolveTodayExchangeRateAction::class)();

    expect($quote->rate)->toBe('40.0000');
    $this->assertDatabaseCount('exchange_rates', 1);
});

it('does not fetch again on the same day after a successful fetch', function (): void {
    freezeTime();
    Http::fake([
        'www.bcv.org.ve/*' => Http::response('<div id="dolar"><strong>36,50000000</strong></div>'),
    ]);
    $action = resolve(ResolveTodayExchangeRateAction::class);

    $first = $action();
    $second = $action();

    expect($second->rate)->toBe($first->rate);
    Http::assertSentCount(1);
});
