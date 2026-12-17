<?php

declare(strict_types=1);

namespace App\Http\Controllers\Receipts;

use App\Actions\Receipts\UpdateReceiptItemsAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Receipts\UpdateReceiptItemsRequest;
use App\Models\Expense;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

final class UpdateReceiptItemsController extends Controller
{
    public function __invoke(
        UpdateReceiptItemsRequest $request,
        Expense $expense,
        UpdateReceiptItemsAction $updateReceiptItems,
    ): RedirectResponse {
        $updateReceiptItems($expense, $request->toDto());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Productos actualizados.']);

        return to_route('expenses.edit', $expense);
    }
}
