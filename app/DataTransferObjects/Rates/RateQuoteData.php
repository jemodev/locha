<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Rates;

use App\Enums\RateSource;
use App\Models\ExchangeRate;
use Carbon\CarbonImmutable;

final readonly class RateQuoteData
{
    /**
     * @param  numeric-string  $rate
     */
    public function __construct(
        public string $rate,
        public RateSource $source,
        public CarbonImmutable $date,
    ) {}

    public static function fromModel(ExchangeRate $exchangeRate): self
    {
        return new self(
            rate: $exchangeRate->rate,
            source: $exchangeRate->source,
            date: $exchangeRate->date->toImmutable(),
        );
    }
}
