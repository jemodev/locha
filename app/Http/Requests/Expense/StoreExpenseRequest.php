<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense;

use App\DataTransferObjects\Expense\CreateExpenseData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateMode;
use App\Http\Requests\Concerns\ValidatesAndTransforms;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

final class StoreExpenseRequest extends FormRequest
{
    use ValidatesAndTransforms;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'gt:0', 'decimal:0,2'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)],
            'spent_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'notes' => ['nullable', 'string', 'max:500'],
            'client_uuid' => ['required', 'uuid'],
            'rate_mode' => ['required', Rule::enum(RateMode::class)],
            'exchange_rate' => ['nullable', 'required_if:rate_mode,manual', 'numeric', 'gt:0', 'decimal:0,4'],
        ];
    }

    public function toDto(): CreateExpenseData
    {
        $amount = $this->validatedString('amount');
        $manualRate = $this->validatedString('exchange_rate');
        $spentOn = $this->validatedString('spent_on');

        if ($amount === null || !is_numeric($amount)) {
            throw ValidationException::withMessages(['amount' => __('validation.numeric', ['attribute' => 'amount'])]);
        }

        if ($manualRate !== null && !is_numeric($manualRate)) {
            throw ValidationException::withMessages(['exchange_rate' => __('validation.numeric', ['attribute' => 'exchange rate'])]);
        }

        return new CreateExpenseData(
            clientUuid: (string) $this->validated('client_uuid'),
            amount: $amount,
            currency: Currency::from((string) $this->validated('currency')),
            categoryId: (int) $this->validated('category_id'),
            paymentMethod: PaymentMethod::from((string) $this->validated('payment_method')),
            spentOn: $spentOn !== null ? Date::parse($spentOn)->toImmutable() : now()->toImmutable(),
            notes: $this->validatedString('notes'),
            rateMode: RateMode::from((string) $this->validated('rate_mode')),
            manualRate: $manualRate,
        );
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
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
}
