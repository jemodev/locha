<?php

declare(strict_types=1);

namespace App\Actions\Expense;

use App\Actions\Rates\ResolveExpenseRateAction;
use App\DataTransferObjects\Expense\UpdateExpenseData;
use App\DataTransferObjects\Rates\RateQuoteData;
use App\Enums\RateMode;
use App\Models\Expense;
use App\Services\Expense\ExpenseAmountService;

final readonly class UpdateExpenseAction
{
    public function __construct(
        private ResolveExpenseRateAction $resolveExpenseRate,
        private ExpenseAmountService $expenseAmountService,
    ) {}

    public function __invoke(Expense $expense, UpdateExpenseData $data): Expense
    {
        $quote = $this->quote($expense, $data);

        $expense->update([
            'amount' => $data->amount,
            'currency' => $data->currency,
            'exchange_rate' => $quote->rate,
            'rate_source' => $quote->source,
            'amount_usd' => $this->expenseAmountService->usdAmount($data->amount, $data->currency, $quote->rate),
            'category_id' => $data->categoryId,
            'payment_method' => $data->paymentMethod,
            'spent_on' => $data->spentOn->toDateString(),
            'notes' => $data->notes,
        ]);

        return $expense;
    }

    private function quote(Expense $expense, UpdateExpenseData $data): RateQuoteData
    {
        if ($data->rateMode === RateMode::Manual || $data->rateMode === RateMode::LastKnown) {
            return ($this->resolveExpenseRate)($data->spentOn, $data->rateMode, $data->manualRate);
        }

        if ($data->spentOn->toDateString() !== $expense->spent_on->toDateString()) {
            return ($this->resolveExpenseRate)($data->spentOn, RateMode::Auto, null);
        }

        return new RateQuoteData($expense->exchange_rate, $expense->rate_source, $expense->spent_on->toImmutable());
    }
}
