<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

use App\DataTransferObjects\Expense\CreateExpenseData;

final readonly class ConfirmReceiptExpenseData
{
    /**
     * @param  list<ConfirmedReceiptItemData>  $items
     */
    public function __construct(
        public CreateExpenseData $expense,
        public string $imageContents,
        public array $items,
    ) {}
}
