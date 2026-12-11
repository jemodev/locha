<?php

declare(strict_types=1);

namespace App\Actions\Rates;

use App\DataTransferObjects\Rates\RateQuoteData;
use App\Enums\RateMode;
use App\Enums\RateSource;
use App\Exceptions\Rates\RateUnavailableException;
use App\Models\ExchangeRate;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

final readonly class ResolveExpenseRateAction
{
    public function __construct(
        private ResolveTodayExchangeRateAction $resolveTodayRate,
    ) {}

    /**
     * @param  numeric-string|null  $manualRate
     */
    public function __invoke(CarbonImmutable $spentOn, RateMode $mode, ?string $manualRate): RateQuoteData
    {
        if ($mode === RateMode::Manual) {
            if ($manualRate === null) {
                throw new InvalidArgumentException('Manual rate mode requires a rate.');
            }

            return new RateQuoteData($manualRate, RateSource::Manual, $spentOn);
        }

        if ($mode === RateMode::LastKnown) {
            $latest = ExchangeRate::query()->latestKnown()->first();

            if ($latest === null) {
                throw new RateUnavailableException('No known exchange rate is stored.');
            }

            return RateQuoteData::fromModel($latest);
        }

        if ($spentOn->toDateString() === now()->toDateString()) {
            $today = ($this->resolveTodayRate)();

            if ($today instanceof RateQuoteData) {
                return $today;
            }
        }

        $effective = ExchangeRate::query()->effectiveOn($spentOn)->first();

        if ($effective === null) {
            throw new RateUnavailableException("No exchange rate is effective on {$spentOn->toDateString()}.");
        }

        return RateQuoteData::fromModel($effective);
    }
}
