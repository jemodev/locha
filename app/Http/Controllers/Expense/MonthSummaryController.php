<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\IndexExpenseRequest;
use App\Http\Resources\Expense\CategoryTotalResource;
use App\Models\Category;
use App\Models\Expense;
use Inertia\Inertia;
use Inertia\Response;

final class MonthSummaryController extends Controller
{
    public function __invoke(IndexExpenseRequest $request): Response
    {
        $month = $request->month();

        $totals = Expense::query()->inMonth($month)->totalsByCategory()->keyBy('category_id');

        $total = number_format($totals->sum(fn (object $row): float => (float) $row->total), 2, '.', '');

        $categories = Category::query()
            ->ordered()
            ->get()
            ->map(function (Category $category) use ($totals, $total): ?object {
                $row = $totals->get($category->id);

                if ($row === null) {
                    return null;
                }

                return (object) [
                    'name' => $category->name,
                    'total' => $row->total,
                    'percentage' => (float) $total === 0.0
                        ? 0.0
                        : round((float) $row->total / (float) $total * 100, 2),
                ];
            })
            ->filter()
            ->values();

        return Inertia::render('expenses/month', [
            'month' => $month->format('Y-m'),
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'total' => $total,
            'categories' => CategoryTotalResource::collection($categories),
        ]);
    }
}
