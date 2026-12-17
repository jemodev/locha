<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use Carbon\CarbonImmutable;

final readonly class ScannedReceiptData
{
    /**
     * @param  numeric-string  $amount
     * @param  list<ReceiptItemData>  $items
     */
    public function __construct(
        public string $amount,
        public Currency $currency,
        public CarbonImmutable $spentOn,
        public ?int $categoryId,
        public ?PaymentMethod $paymentMethod,
        public ?string $notes,
        public bool $lowConfidence,
        public array $items = [],
    ) {}
}
