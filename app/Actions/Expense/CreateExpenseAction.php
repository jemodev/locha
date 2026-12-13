<?php

declare(strict_types=1);

namespace App\Actions\Expense;

use App\Actions\Rates\ResolveExpenseRateAction;
use App\DataTransferObjects\Expense\CreateExpenseData;
use App\Models\Expense;
use App\Services\Expense\ExpenseAmountService;

final readonly class CreateExpenseAction
{
    public function __construct(
        private ResolveExpenseRateAction $resolveExpenseRate,
        private ExpenseAmountService $expenseAmountService,
    ) {}

    public function __invoke(CreateExpenseData $data): Expense
    {
        $existing = Expense::query()
            ->where('user_id', $data->userId)
            ->where('client_uuid', $data->clientUuid)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $quote = ($this->resolveExpenseRate)($data->spentOn, $data->rateMode, $data->manualRate);

        return Expense::query()->createOrFirst(
            [
                'user_id' => $data->userId,
                'client_uuid' => $data->clientUuid,
            ],
            [
                'amount' => $data->amount,
                'currency' => $data->currency,
                'exchange_rate' => $quote->rate,
                'rate_source' => $quote->source,
                'amount_usd' => $this->expenseAmountService->usdAmount($data->amount, $data->currency, $quote->rate),
                'category_id' => $data->categoryId,
                'payment_method' => $data->paymentMethod,
                'spent_on' => $data->spentOn->toDateString(),
                'notes' => $data->notes,
            ],
        );
    }
}
