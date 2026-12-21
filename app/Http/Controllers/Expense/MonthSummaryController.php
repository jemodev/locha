<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\IndexExpenseRequest;
use App\Http\Resources\Expense\CategoryTotalResource;
use App\Models\User;
use App\Services\Expense\CategoryTotalsService;
use Inertia\Inertia;
use Inertia\Response;

final class MonthSummaryController extends Controller
{
    public function __invoke(IndexExpenseRequest $request, CategoryTotalsService $categoryTotals): Response
    {
        /** @var User $user */
        $user = $request->user();
        $month = $request->month();

        $summary = $categoryTotals->summaryForMonth($user, $month);

        return Inertia::render('expenses/month', [
            'month' => $month->format('Y-m'),
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'total' => $summary['total'],
            'categories' => CategoryTotalResource::collection($summary['categories']),
            'comparison' => $summary['comparison'],
            'dailyTotals' => $summary['dailyTotals'],
        ]);
    }
}
