<?php

declare(strict_types=1);

namespace App\Services\Expense;

use App\Models\Category;
use App\Models\Expense;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use stdClass;

final readonly class CategoryTotalsService
{
    /**
     * @return array{total: string, categories: Collection<int, stdClass>}
     */
    public function forMonth(User $user, CarbonImmutable $month): array
    {
        $totals = Expense::query()->forUser($user)->inMonth($month)->totalsByCategory()->keyBy('category_id');

        $total = number_format($totals->sum(fn (object $row): float => (float) $row->total), 2, '.', '');

        $categories = Category::query()
            ->ordered()
            ->get()
            ->map(function (Category $category) use ($totals, $total): ?stdClass {
                $row = $totals->get($category->id);

                if ($row === null) {
                    return null;
                }

                $summary = new stdClass;
                $summary->name = $category->name;
                $summary->total = (string) $row->total;
                $summary->percentage = (float) $total === 0.0
                    ? 0.0
                    : round((float) $row->total / (float) $total * 100, 2);

                return $summary;
            })
            ->filter()
            ->values();

        return ['total' => $total, 'categories' => $categories];
    }

    /**
     * @return array{
     *     total: string,
     *     categories: Collection<int, stdClass>,
     *     comparison: array{
     *         current_period_total: string,
     *         previous_total: string,
     *         difference: string,
     *         percentage_change: float|null,
     *         previous_start: string,
     *         previous_end: string,
     *         current_end: string,
     *         is_partial: bool,
     *         is_future: bool,
     *         expense_count: int
     *     },
     *     dailyTotals: array<int, array{date: string, day: int, total: string, count: int}>
     * }
     */
    public function summaryForMonth(User $user, CarbonImmutable $month): array
    {
        $base = $this->forMonth($user, $month);
        $monthStart = $month->startOfMonth();
        $monthEnd = $month->endOfMonth();
        $today = CarbonImmutable::now()->startOfDay();

        $isFuture = $monthStart->gt($today);
        $isPartial = !$isFuture && $monthStart->isSameMonth($today);

        $previousStart = $monthStart->subMonthNoOverflow()->startOfMonth();

        if ($isPartial) {
            $currentEnd = $today;
            $previousEnd = $previousStart->day(min($today->day, $previousStart->daysInMonth));
        } else {
            $currentEnd = $monthEnd;
            $previousEnd = $previousStart->endOfMonth();
        }

        $dailyRows = Expense::query()
            ->forUser($user)
            ->inMonth($month)
            ->totalsByDay()
            ->keyBy('date');

        $dailyTotals = [];
        $expenseCount = 0;
        $currentPeriodTotal = '0.00';
        $currentEndString = $currentEnd->toDateString();

        for ($day = 1; $day <= $monthStart->daysInMonth; $day++) {
            $date = $monthStart->day($day)->toDateString();
            $row = $dailyRows->get($date);
            $dayTotal = $row !== null && is_numeric($row['total']) ? $row['total'] : '0.00';
            $dayCount = $row !== null ? $row['count'] : 0;

            $expenseCount += $dayCount;

            if ($date <= $currentEndString) {
                $currentPeriodTotal = bcadd($currentPeriodTotal, $dayTotal, 2);
            }

            $dailyTotals[] = [
                'date' => $date,
                'day' => $day,
                'total' => $dayTotal,
                'count' => $dayCount,
            ];
        }

        $previousTotal = Expense::query()
            ->forUser($user)
            ->betweenDates($previousStart, $previousEnd)
            ->totalUsd();

        $difference = bcsub($currentPeriodTotal, $previousTotal, 2);
        $percentageChange = ($isFuture || bccomp($previousTotal, '0.00', 2) <= 0)
            ? null
            : round(((float) $difference / (float) $previousTotal) * 100, 1);

        return [
            'total' => $base['total'],
            'categories' => $base['categories'],
            'comparison' => [
                'current_period_total' => $currentPeriodTotal,
                'previous_total' => $previousTotal,
                'difference' => $difference,
                'percentage_change' => $percentageChange,
                'previous_start' => $previousStart->toDateString(),
                'previous_end' => $previousEnd->toDateString(),
                'current_end' => $currentEndString,
                'is_partial' => $isPartial,
                'is_future' => $isFuture,
                'expense_count' => $expenseCount,
            ],
            'dailyTotals' => $dailyTotals,
        ];
    }
}
