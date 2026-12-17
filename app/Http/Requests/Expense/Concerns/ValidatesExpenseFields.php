<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense\Concerns;

use App\DataTransferObjects\Expense\CreateExpenseData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateMode;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

trait ValidatesExpenseFields
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    protected function expenseRules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'spent_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
            'rate_mode' => ['required', Rule::enum(RateMode::class)],
            'exchange_rate' => ['nullable', 'required_if:rate_mode,manual', 'numeric', 'gt:0', 'decimal:0,4'],
        ];
    }

    protected function normalizeDecimalFields(): void
    {
        foreach (['amount', 'exchange_rate'] as $field) {
            $value = $this->input($field);

            if (!is_string($value) && !is_numeric($value)) {
                continue;
            }

            $value = (string) $value;

            if (str_contains($value, ',') && str_contains($value, '.')) {
                $value = str_replace('.', '', $value);
            }

            $this->merge([$field => str_replace(',', '.', $value)]);
        }
    }

    /**
     * @return numeric-string
     */
    protected function decimalAmount(): string
    {
        $amount = $this->validatedString('amount');

        if ($amount === null || !is_numeric($amount)) {
            throw ValidationException::withMessages(['amount' => __('validation.numeric', ['attribute' => 'amount'])]);
        }

        return $amount;
    }

    /**
     * @return numeric-string|null
     */
    protected function decimalManualRate(): ?string
    {
        $manualRate = $this->validatedString('exchange_rate');

        if ($manualRate !== null && !is_numeric($manualRate)) {
            throw ValidationException::withMessages(['exchange_rate' => __('validation.numeric', ['attribute' => 'exchange rate'])]);
        }

        return $manualRate;
    }

    protected function spentOnDate(): CarbonImmutable
    {
        $spentOn = $this->validatedString('spent_on');

        return $spentOn !== null ? Date::parse($spentOn)->toImmutable() : now()->toImmutable();
    }

    protected function createExpenseData(): CreateExpenseData
    {
        /** @var User $user */
        $user = $this->user();

        return new CreateExpenseData(
            userId: $user->id,
            clientUuid: (string) $this->validated('client_uuid'),
            amount: $this->decimalAmount(),
            currency: Currency::from((string) $this->validated('currency')),
            categoryId: (int) $this->validated('category_id'),
            paymentMethod: PaymentMethod::from((string) $this->validated('payment_method')),
            spentOn: $this->spentOnDate(),
            notes: $this->validatedString('notes'),
            rateMode: RateMode::from((string) $this->validated('rate_mode')),
            manualRate: $this->decimalManualRate(),
        );
    }
}
