<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\IndexExpenseRequest;
use App\Http\Resources\Expense\ExpenseResource;
use App\Models\ExchangeRate;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Inertia\Inertia;
use Inertia\Response;

final class ExpenseController extends Controller
{
    public function index(IndexExpenseRequest $request): Response
    {
        $month = $request->month();

        $expenses = Expense::query()
            ->inMonth($month)
            ->with('category')
            ->recentFirst()
            ->get();

        return Inertia::render('expenses/index', [
            'month' => $month->format('Y-m'),
            'prevMonth' => $month->subMonth()->format('Y-m'),
            'nextMonth' => $month->addMonth()->format('Y-m'),
            'expenses' => ExpenseResource::collection($expenses),
            'dayRates' => $this->dayRates($month, $expenses),
        ]);
    }

    /**
     * @param  Collection<int, Expense>  $expenses
     * @return array<string, array{rate: string, source: string, date: string}>
     */
    private function dayRates(CarbonImmutable $month, Collection $expenses): array
    {
        $beforeMonth = ExchangeRate::query()->effectiveOn($month->subDay())->first();

        $rates = collect($beforeMonth !== null ? [$beforeMonth] : [])
            ->concat(ExchangeRate::query()->between($month, $month->endOfMonth())->get());

        $dayRates = [];

        foreach ($expenses->groupBy(fn (Expense $expense): string => $expense->spent_on->toDateString()) as $day => $group) {
            $effective = $rates->last(fn (ExchangeRate $rate): bool => $rate->date->toDateString() <= $day);

            if ($effective !== null) {
                $dayRates[$day] = [
                    'rate' => $effective->rate,
                    'source' => $effective->source->value,
                    'date' => $effective->date->toDateString(),
                ];
            }
        }

        return $dayRates;
    }
}
