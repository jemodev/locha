<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense;

use App\DataTransferObjects\Expense\CreateExpenseData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Enums\RateMode;
use App\Http\Requests\Concerns\ValidatesAndTransforms;
use App\Http\Requests\Expense\Concerns\ValidatesExpenseFields;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class StoreExpenseRequest extends FormRequest
{
    use ValidatesAndTransforms;
    use ValidatesExpenseFields;

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->expenseRules(),
            'client_uuid' => ['required', 'uuid'],
        ];
    }

    public function toDto(): CreateExpenseData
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

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->normalizeDecimalFields();
    }
}
