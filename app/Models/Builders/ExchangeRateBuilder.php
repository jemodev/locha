<?php

declare(strict_types=1);

namespace App\Models\Builders;

use App\Models\ExchangeRate;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<ExchangeRate>
 */
final class ExchangeRateBuilder extends Builder
{
    public function effectiveOn(CarbonInterface $date): self
    {
        return $this->where('date', '<=', $date->toDateString())->orderByDesc('date');
    }

    public function latestKnown(): self
    {
        return $this->orderByDesc('date');
    }

    public function between(CarbonInterface $from, CarbonInterface $to): self
    {
        return $this->whereBetween('date', [$from->toDateString(), $to->toDateString()])->orderBy('date');
    }
}
