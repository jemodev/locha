<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Expense\CreateExpenseAction;
use App\Exceptions\Rates\RateUnavailableException;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\StoreExpenseRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;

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

        return to_route('expenses.record')->with('status', 'Gasto guardado.');
    }
}
