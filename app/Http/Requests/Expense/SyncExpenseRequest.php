<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense;

use App\DataTransferObjects\Expense\CreateExpenseData;
use App\Http\Requests\Concerns\ValidatesAndTransforms;
use App\Http\Requests\Expense\Concerns\ValidatesExpenseFields;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class SyncExpenseRequest extends FormRequest
{
    use ValidatesAndTransforms;
    use ValidatesExpenseFields;

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...$this->expenseRules(),
            'client_uuid' => ['required', 'uuid'],
            'receipt_image' => ['missing'],
            'receipt_items' => ['missing'],
            'image_key' => ['missing'],
            'receipt' => ['missing'],
        ];
    }

    public function toDto(): CreateExpenseData
    {
        return $this->createExpenseData();
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeDecimalFields();
    }
}
