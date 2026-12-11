<?php

declare(strict_types=1);

use App\Enums\RateSource;
use App\Models\ExchangeRate;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Date;

it('returns the last effective rate with its source for a date without rate', function (): void {
    $friday = ExchangeRate::factory()->bcv()->create(['date' => '2026-12-04', 'rate' => '36.5000']);

    $effective = ExchangeRate::query()->effectiveOn(Date::parse('2026-12-05'))->first();

    expect($effective->id)->toBe($friday->id);
    expect($effective->rate)->toBe('36.5000');
    expect($effective->source)->toBe(RateSource::Bcv);
});

it('returns the newest rate at or before the given date', function (): void {
    ExchangeRate::factory()->create(['date' => '2026-12-01']);
    $newest = ExchangeRate::factory()->create(['date' => '2026-12-04']);

    expect(ExchangeRate::query()->effectiveOn(Date::parse('2026-12-05'))->first()->id)->toBe($newest->id);
});

it('returns the rate stored for the same day', function (): void {
    $today = ExchangeRate::factory()->create(['date' => '2026-12-05']);

    expect(ExchangeRate::query()->effectiveOn(Date::parse('2026-12-05'))->first()->id)->toBe($today->id);
});

it('returns null for a date before every stored rate', function (): void {
    ExchangeRate::factory()->create(['date' => '2026-12-04']);

    expect(ExchangeRate::query()->effectiveOn(Date::parse('2026-12-03'))->first())->toBeNull();
});

it('returns the most recent rate with its source via latestKnown', function (): void {
    ExchangeRate::factory()->create(['date' => '2026-12-01']);
    $latest = ExchangeRate::factory()->fallback()->create(['date' => '2026-12-05']);

    $known = ExchangeRate::query()->latestKnown()->first();

    expect($known->id)->toBe($latest->id);
    expect($known->source)->toBe(RateSource::Fallback);
});

it('returns the rates between two dates in ascending order', function (): void {
    $first = ExchangeRate::factory()->create(['date' => '2026-12-02']);
    $second = ExchangeRate::factory()->create(['date' => '2026-12-05']);
    ExchangeRate::factory()->create(['date' => '2026-11-30']);
    ExchangeRate::factory()->create(['date' => '2026-12-06']);

    $rates = ExchangeRate::query()->between(Date::parse('2026-12-01'), Date::parse('2026-12-05'))->pluck('id')->all();

    expect($rates)->toBe([$first->id, $second->id]);
});

it('rejects two rates for the same date', function (): void {
    ExchangeRate::factory()->create(['date' => '2026-12-04']);

    expect(fn () => ExchangeRate::factory()->create(['date' => '2026-12-04']))->toThrow(QueryException::class);
});
