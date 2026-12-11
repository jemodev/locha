<?php

declare(strict_types=1);

namespace App\Models\Builders;

use App\Models\Expense;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * @extends Builder<Expense>
 */
final class ExpenseBuilder extends Builder
{
    public function inMonth(CarbonInterface $month): self
    {
        return $this->whereBetween('spent_on', [
            $month->copy()->startOfMonth()->toDateString(),
            $month->copy()->endOfMonth()->toDateString(),
        ]);
    }

    public function chronological(): self
    {
        return $this->oldest('spent_on')->orderBy('id');
    }

    public function recentFirst(): self
    {
        return $this->latest('spent_on')->orderByDesc('id');
    }
}
