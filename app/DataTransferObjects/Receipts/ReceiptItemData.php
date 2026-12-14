<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

final readonly class ReceiptItemData
{
    /**
     * @param  numeric-string|null  $amount
     */
    public function __construct(
        public string $description,
        public ?string $amount,
    ) {}
}
