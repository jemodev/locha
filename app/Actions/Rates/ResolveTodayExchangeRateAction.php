<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\DataTransferObjects\Rates\RateQuoteData;
use App\Enums\RateSource;
use App\Models\ExchangeRate;

final readonly class ResolveTodayExchangeRateAction
{
    public function __construct(
        private FetchBcvRateAction $fetchBcvRate,
        private FetchDolarApiRateAction $fetchDolarApiRate,
    ) {}

    public function __invoke(): ?RateQuoteData
    {
        $today = now()->toImmutable();

        $cached = ExchangeRate::query()->where('date', $today->toDateString())->first();

        if ($cached !== null) {
            return RateQuoteData::fromModel($cached);
        }

        $rate = ($this->fetchBcvRate)();
        $source = RateSource::Bcv;

        if ($rate === null) {
            $rate = ($this->fetchDolarApiRate)();
            $source = RateSource::Fallback;
        }

        if ($rate === null) {
            return null;
        }

        $exchangeRate = ExchangeRate::query()->createOrFirst(
            ['date' => $today->toDateString()],
            ['rate' => $rate, 'source' => $source],
        );

        return RateQuoteData::fromModel($exchangeRate);
    }
}
