<?php

declare(strict_types=1);

namespace App\Actions\Expense;

use App\Actions\Receipts\QueueReceiptImageDeletionsAction;
use App\Models\Expense;
use Illuminate\Database\DatabaseManager;

final readonly class DeleteExpenseAction
{
    public function __construct(
        private DatabaseManager $db,
        private QueueReceiptImageDeletionsAction $queueReceiptImageDeletions,
    ) {}

    public function __invoke(Expense $expense): void
    {
        $this->db->transaction(function () use ($expense): void {
            $imageKey = $expense->receipt()->value('image_key');

            $expense->delete();

            if (is_string($imageKey) && $imageKey !== '') {
                ($this->queueReceiptImageDeletions)([$imageKey]);
            }
        });
    }
}
