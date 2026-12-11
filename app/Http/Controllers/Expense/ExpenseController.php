<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Expense\DeleteExpenseAction;
use App\Actions\Expense\UpdateExpenseAction;
use App\Actions\Rates\ResolveTodayExchangeRateAction;
use App\Exceptions\Rates\RateUnavailableException;
use App\Http\Concerns\ResolvesExpenseFormProps;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\IndexExpenseRequest;
use App\Http\Requests\Expense\UpdateExpenseRequest;
use App\Http\Resources\Expense\ExpenseResource;
use App\Http\Resources\Rates\RateQuoteResource;
use App\Models\ExchangeRate;
use App\Models\Expense;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class ExpenseController extends Controller
{
    use ResolvesExpenseFormProps;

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

    public function edit(Request $request, Expense $expense, ResolveTodayExchangeRateAction $resolveTodayRate): Response
    {
        return Inertia::render('expenses/edit', [
            'expense' => new ExpenseResource($expense->load('category')),
            'categories' => $this->categories(...),
            'paymentMethods' => $this->paymentMethods(...),
            'proposedRate' => Inertia::optional(fn (): ?RateQuoteResource => $this->proposedRate($request, $resolveTodayRate)),
        ]);
    }

    public function update(UpdateExpenseRequest $request, Expense $expense, UpdateExpenseAction $updateExpense): RedirectResponse
    {
        try {
            $updateExpense($expense, $request->toDto());
        } catch (RateUnavailableException) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'No hay tasa disponible para esa fecha. Usa la última tasa conocida o escribe una tasa manual.',
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto actualizado.']);

        return to_route('expenses.index', ['month' => $expense->spent_on->format('Y-m')]);
    }

    public function destroy(Expense $expense, DeleteExpenseAction $deleteExpense): RedirectResponse
    {
        $month = $expense->spent_on->format('Y-m');

        $deleteExpense($expense);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto borrado.']);

        return to_route('expenses.index', ['month' => $month]);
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
