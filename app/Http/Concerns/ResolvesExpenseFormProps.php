<?php

declare(strict_types=1);

namespace App\Http\Concerns;

use App\Actions\Rates\ResolveTodayExchangeRateAction;
use App\DataTransferObjects\Rates\RateQuoteData;
use App\Enums\PaymentMethod;
use App\Http\Resources\Category\CategoryResource;
use App\Http\Resources\Rates\RateQuoteResource;
use App\Models\Category;
use App\Models\ExchangeRate;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Date;

trait ResolvesExpenseFormProps
{
    private function proposedRate(Request $request, ResolveTodayExchangeRateAction $resolveTodayRate): ?RateQuoteResource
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

        if ($spentOn->toDateString() === now()->toDateString()) {
            $quote = $resolveTodayRate();

            return $quote instanceof RateQuoteData ? new RateQuoteResource($quote) : null;
        }

        $rate = ExchangeRate::query()->effectiveOn($spentOn)->first();

        return $rate !== null ? new RateQuoteResource(RateQuoteData::fromModel($rate)) : null;
    }

    private function categories(): AnonymousResourceCollection
    {
        return CategoryResource::collection(Category::query()->ordered()->get());
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    private function paymentMethods(): array
    {
        return collect(PaymentMethod::cases())
            ->map(fn (PaymentMethod $method): array => ['value' => $method->value, 'label' => $method->label()])
            ->values()
            ->all();
    }
}
