<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Rates\ResolveTodayExchangeRateAction;
use App\DataTransferObjects\Rates\RateQuoteData;
use App\Http\Concerns\ResolvesExpenseFormProps;
use App\Http\Controllers\Controller;
use App\Http\Resources\Expense\CategoryTotalResource;
use App\Http\Resources\Expense\ExpenseResource;
use App\Http\Resources\Rates\RateQuoteResource;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use App\Services\Expense\CategoryTotalsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Inertia\Inertia;
use Inertia\Response;

final class RecordExpenseController extends Controller
{
    use ResolvesExpenseFormProps;

    public function __invoke(Request $request, ResolveTodayExchangeRateAction $resolveTodayRate, CategoryTotalsService $categoryTotals): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('expenses/record', [
            'canScanReceipts' => $user->can('scanReceipt', Expense::class),
            'categories' => $this->categories(...),
            'paymentMethods' => $this->paymentMethods(...),
            'lastKnownRate' => function (): ?RateQuoteResource {
                $effective = ExchangeRate::query()->effectiveOn(now())->first();

                if ($effective !== null && $effective->date->toDateString() === now()->toDateString()) {
                    return null;
                }

                $latest = ExchangeRate::query()->latestKnown()->first();

                return $latest !== null ? new RateQuoteResource(RateQuoteData::fromModel($latest)) : null;
            },
            'proposedRate' => Inertia::optional(fn (): ?RateQuoteResource => $this->proposedRate($request, $resolveTodayRate)),
            'monthTotals' => Inertia::defer(fn (): AnonymousResourceCollection => CategoryTotalResource::collection(
                $categoryTotals->forMonth($user, now()->startOfMonth()->toImmutable())['categories'],
            )),
            'recentExpenses' => Inertia::defer(fn (): AnonymousResourceCollection => ExpenseResource::collection(
                Expense::query()
                    ->forUser($user)
                    ->inMonth(now()->startOfMonth()->toImmutable())
                    ->with('category')
                    ->recentFirst()
                    ->get(),
            )),
        ]);
    }
}
