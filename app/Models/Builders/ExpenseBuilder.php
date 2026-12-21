<?php

declare(strict_types=1);

namespace App\Models\Builders;

use App\Models\Expense;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use stdClass;

/**
 * @extends Builder<Expense>
 */
final class ExpenseBuilder extends Builder
{
    public function forUser(User $user): self
    {
        return $this->whereBelongsTo($user);
    }

    public function inMonth(CarbonInterface $month): self
    {
        return $this->whereBetween('spent_on', [
            $month->copy()->startOfMonth()->toDateString(),
            $month->copy()->endOfMonth()->toDateString(),
        ]);
    }

    public function betweenDates(CarbonInterface $start, CarbonInterface $end): self
    {
        return $this->whereBetween('spent_on', [
            $start->toDateString(),
            $end->toDateString(),
        ]);
    }

    /**
     * @return numeric-string
     */
    public function totalUsd(): string
    {
        /** @var float|int|numeric-string|null $sum */
        $sum = $this->toBase()->sum('amount_usd');

        return sprintf('%.2f', (float) ($sum ?? 0));
    }

    /**
     * @return Collection<int, array{date: string, total: string, count: int}>
     */
    public function totalsByDay(): Collection
    {
        return $this->toBase()
            ->select('spent_on')
            ->selectRaw('SUM(amount_usd) as total')
            ->selectRaw('COUNT(*) as expense_count')
            ->groupBy('spent_on')
            ->oldest('spent_on')
            ->get()
            ->map(fn (object $row): array => [
                'date' => (string) $row->spent_on,
                'total' => sprintf('%.2f', (float) $row->total),
                'count' => (int) $row->expense_count,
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

    /**
     * @return Collection<int, stdClass>
     */
    public function totalsByCategory(): Collection
    {
        return $this->toBase()
            ->select('category_id')
            ->selectRaw('SUM(amount_usd) as total')
            ->groupBy('category_id')
            ->get()
            ->map(function (object $row): stdClass {
                $total = new stdClass;
                $total->category_id = (int) $row->category_id;
                $total->total = number_format((float) $row->total, 2, '.', '');

                return $total;
            });
    }
}
