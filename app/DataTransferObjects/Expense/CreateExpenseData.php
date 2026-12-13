<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Expense;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateMode;
use Carbon\CarbonImmutable;

final readonly class CreateExpenseData
{
    /**
     * @param  numeric-string  $amount
     * @param  numeric-string|null  $manualRate
     */
    public function __construct(
        public int $userId,
        public string $clientUuid,
        public string $amount,
        public Currency $currency,
        public int $categoryId,
        public PaymentMethod $paymentMethod,
        public CarbonImmutable $spentOn,
        public ?string $notes,
        public RateMode $rateMode,
        public ?string $manualRate,
    ) {}
}
