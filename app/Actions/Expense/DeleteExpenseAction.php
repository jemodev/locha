<?php

declare(strict_types=1);

namespace App\Actions\Expense;

use App\Models\Expense;

final readonly class DeleteExpenseAction
{
    public function __invoke(Expense $expense): void
    {
        $expense->delete();
    }
}
