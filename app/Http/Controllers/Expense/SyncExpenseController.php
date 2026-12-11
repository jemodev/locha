<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Expense\CreateExpenseAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expense\StoreExpenseRequest;
use App\Http\Resources\Expense\ExpenseResource;
use Illuminate\Http\JsonResponse;

final class SyncExpenseController extends Controller
{
    public function __invoke(StoreExpenseRequest $request, CreateExpenseAction $createExpense): JsonResponse
    {
        $expense = $createExpense($request->toDto());

        return (new ExpenseResource($expense->load('category')))
            ->response()
            ->setStatusCode($expense->wasRecentlyCreated ? 201 : 200);
    }
}
