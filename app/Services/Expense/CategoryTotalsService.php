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
}
