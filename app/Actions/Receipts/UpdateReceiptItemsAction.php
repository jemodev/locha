<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\DataTransferObjects\Receipts\UpdateReceiptItemsData;
use App\Models\Expense;
use App\Models\Receipt;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\ModelNotFoundException;

final readonly class UpdateReceiptItemsAction
{
    public function __construct(
        private DatabaseManager $db,
        private SyncReceiptItemsAction $syncReceiptItems,
    ) {}

    public function __invoke(Expense $expense, UpdateReceiptItemsData $data): Receipt
    {
        return $this->db->transaction(function () use ($expense, $data): Receipt {
            $receipt = $expense->receipt;

            if (!$receipt instanceof Receipt) {
                throw new ModelNotFoundException('Expense does not have a receipt.');
            }

            ($this->syncReceiptItems)($receipt, $data->items);

            return $receipt->load('items');
        });
    }
}
