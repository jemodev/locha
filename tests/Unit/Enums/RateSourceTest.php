<?php

declare(strict_types=1);

use App\Enums\RateSource;

it('marks only bcv and fallback rates as cacheable', function (string $value, bool $cacheable): void {
    expect(RateSource::from($value)->isCacheable())->toBe($cacheable);
})->with([
    ['bcv', true],
    ['fallback', true],
    ['manual', false],
]);
