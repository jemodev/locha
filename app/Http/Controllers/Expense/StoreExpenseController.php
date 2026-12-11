<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Expense\CreateExpenseAction;
use App\Exceptions\Rates\RateUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\StoreExpenseRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

final class StoreExpenseController extends Controller
{
    public function __invoke(StoreExpenseRequest $request, CreateExpenseAction $createExpense): RedirectResponse
    {
        try {
            $createExpense($request->toDto());
        } catch (RateUnavailableException) {
            throw ValidationException::withMessages([
                'exchange_rate' => 'No hay tasa disponible para esa fecha. Usa la última tasa conocida o escribe una tasa manual.',
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto guardado.']);

        return to_route('expenses.record');
    }
}
