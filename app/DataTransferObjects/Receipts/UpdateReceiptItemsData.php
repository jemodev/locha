<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

final readonly class UpdateReceiptItemsData
{
    /**
     * @param  list<ConfirmedReceiptItemData>  $items
     */
    public function __construct(
        public array $items,
    ) {}
}
