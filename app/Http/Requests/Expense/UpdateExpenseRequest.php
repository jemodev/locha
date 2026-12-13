<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense;

use App\DataTransferObjects\Expense\UpdateExpenseData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateMode;
use App\Http\Requests\Concerns\ValidatesAndTransforms;
use App\Http\Requests\Expense\Concerns\ValidatesExpenseFields;
use App\Models\Expense;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateExpenseRequest extends FormRequest
{
    use ValidatesAndTransforms;
    use ValidatesExpenseFields;

    public function authorize(): bool
    {
        $expense = $this->route('expense');

        return $expense instanceof Expense && ($this->user()?->can('update', $expense) ?? false);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->expenseRules(),
            'spent_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ];
    }

    public function toDto(): UpdateExpenseData
    {
        return new UpdateExpenseData(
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

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->normalizeDecimalFields();
    }
}
