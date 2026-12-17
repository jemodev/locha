<?php

declare(strict_types=1);

namespace App\Http\Requests\Receipts;

use App\DataTransferObjects\Receipts\UpdateReceiptItemsData;
use App\Http\Requests\Concerns\ValidatesAndTransforms;
use App\Http\Requests\Receipts\Concerns\ValidatesReceiptFields;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

final class UpdateReceiptItemsRequest extends FormRequest
{
    use ValidatesAndTransforms;
    use ValidatesReceiptFields;

    public function authorize(): bool
    {
        $user = $this->user();
        $expense = $this->route('expense');

        return $user instanceof User
            && $expense instanceof Expense
            && $user->can('update', $expense);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'items' => ['present', 'array'],
            ...$this->receiptItemRules('items'),
            'items.*.id' => ['missing'],
            'items.*.receipt_id' => ['missing'],
            'receipt_id' => ['missing'],
            'expense_id' => ['missing'],
            'receipt_image' => ['missing'],
            'image_key' => ['missing'],
            'amount' => ['missing'],
            'currency' => ['missing'],
            'category_id' => ['missing'],
            'payment_method' => ['missing'],
            'spent_on' => ['missing'],
            'notes' => ['missing'],
            'rate_mode' => ['missing'],
            'exchange_rate' => ['missing'],
        ];
    }

    public function toDto(): UpdateReceiptItemsData
    {
        return new UpdateReceiptItemsData(
            items: $this->confirmedReceiptItems('items'),
        );
    }

    protected function prepareForValidation(): void
    {
        $this->normalizeReceiptItemDecimalFields('items');
    }
}
