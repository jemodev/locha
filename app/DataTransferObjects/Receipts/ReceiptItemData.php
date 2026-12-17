<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

final readonly class ReceiptItemData
{
    /**
     * @param  numeric-string|null  $quantity
     * @param  numeric-string|null  $unitPrice
     * @param  numeric-string|null  $discount
     * @param  numeric-string|null  $lineTotal
     */
    public function __construct(
        public string $description,
        public ?string $quantity = null,
        public ?string $unitPrice = null,
        public ?string $discount = null,
        public ?string $lineTotal = null,
    ) {}
}
