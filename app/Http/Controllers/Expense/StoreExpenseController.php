<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Expense\CreateExpenseAction;
use App\Actions\Receipts\ConfirmReceiptExpenseAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\StoreExpenseRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class StoreExpenseController extends Controller
{
    public function __invoke(
        StoreExpenseRequest $request,
        CreateExpenseAction $createExpense,
        ConfirmReceiptExpenseAction $confirmReceiptExpense,
    ): RedirectResponse {
        if ($request->hasReceipt()) {
            $confirmReceiptExpense($request->toConfirmReceiptDto());
        } else {
            $createExpense($request->toDto());
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Gasto guardado.']);

        return to_route('expenses.record');
    }
}
