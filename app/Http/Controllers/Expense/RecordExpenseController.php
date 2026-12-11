<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Rates\ResolveTodayExchangeRateAction;
use App\DataTransferObjects\Rates\RateQuoteData;
use App\Http\Concerns\ResolvesExpenseFormProps;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rates\RateQuoteResource;
use App\Models\ExchangeRate;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class RecordExpenseController extends Controller
{
    use ResolvesExpenseFormProps;

    public function __invoke(Request $request, ResolveTodayExchangeRateAction $resolveTodayRate): Response
    {
        return Inertia::render('expenses/record', [
            'categories' => $this->categories(...),
            'paymentMethods' => $this->paymentMethods(...),
            'todayRate' => function () use ($resolveTodayRate): ?RateQuoteResource {
                $quote = $resolveTodayRate();

                return $quote instanceof RateQuoteData ? new RateQuoteResource($quote) : null;
            },
            'lastKnownRate' => function (): ?RateQuoteResource {
                $effective = ExchangeRate::query()->effectiveOn(now())->first();

                if ($effective !== null && $effective->date->toDateString() === now()->toDateString()) {
                    return null;
                }

                $latest = ExchangeRate::query()->latestKnown()->first();

                return $latest !== null ? new RateQuoteResource(RateQuoteData::fromModel($latest)) : null;
            },
            'proposedRate' => Inertia::optional(fn (): ?RateQuoteResource => $this->proposedRate($request, $resolveTodayRate)),
        ]);
    }
}
