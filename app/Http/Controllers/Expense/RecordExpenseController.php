<?php

declare(strict_types=1);

namespace App\Http\Controllers\Expense;

use App\Actions\Rates\ResolveTodayExchangeRateAction;
use App\DataTransferObjects\Rates\RateQuoteData;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Resources\Category\CategoryResource;
use App\Http\Resources\Rates\RateQuoteResource;
use App\Models\Category;
use App\Models\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Date;
use Inertia\Inertia;
use Inertia\Response;

final class RecordExpenseController extends Controller
{
    public function __invoke(Request $request, ResolveTodayExchangeRateAction $resolveTodayRate): Response
    {
        return Inertia::render('expenses/record', [
            'categories' => fn (): AnonymousResourceCollection => CategoryResource::collection(Category::query()->ordered()->get()),
            'paymentMethods' => fn (): array => collect(PaymentMethod::cases())
                ->map(fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => $method->label()])
                ->all(),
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
            'proposedRate' => Inertia::optional(fn (): ?RateQuoteResource => $this->proposedRate($request)),
        ]);
    }

    private function proposedRate(Request $request): ?RateQuoteResource
    {
        $date = $request->query('date');
        $spentOn = now()->toImmutable();

        if (is_string($date) && $date !== '') {
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $matches) !== 1
                || !checkdate((int) $matches[2], (int) $matches[3], (int) $matches[1])) {
                return null;
            }

            $spentOn = Date::parse($date)->toImmutable();
        }

        $rate = ExchangeRate::query()->effectiveOn($spentOn)->first();

        return $rate !== null ? new RateQuoteResource(RateQuoteData::fromModel($rate)) : null;
    }
}
