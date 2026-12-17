<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

final readonly class ConfirmedReceiptItemData
{
    /**
     * @param  numeric-string  $quantity
     * @param  numeric-string  $unitPrice
     * @param  numeric-string|null  $discount
     * @param  numeric-string  $lineTotal
     */
    public function __construct(
        public string $description,
        public string $quantity,
        public string $unitPrice,
        public ?string $discount,
        public string $lineTotal,
    ) {}
}
