<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Expense;
use App\Models\User;

final class ExpensePolicy
{
    public function update(User $user, Expense $expense): bool
    {
        return $expense->isOwnedBy($user);
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $expense->isOwnedBy($user);
    }

    public function scanReceipt(User $user): bool
    {
        return (bool) config('locha.receipts.enabled') && $user->isPremium();
    }
}
