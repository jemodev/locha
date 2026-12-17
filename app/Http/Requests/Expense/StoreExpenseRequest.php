<?php

declare(strict_types=1);

namespace App\Http\Requests\Expense;

use App\DataTransferObjects\Expense\CreateExpenseData;
use App\DataTransferObjects\Receipts\ConfirmReceiptExpenseData;
use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Http\Requests\Concerns\ValidatesAndTransforms;
use App\Http\Requests\Expense\Concerns\ValidatesExpenseFields;
use App\Http\Requests\Receipts\Concerns\ValidatesReceiptFields;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use LogicException;

final class StoreExpenseRequest extends FormRequest
{
    use ValidatesAndTransforms;
    use ValidatesExpenseFields;
    use ValidatesReceiptFields;

    public function authorize(): bool
    {
        if (!$this->hasReceiptPayload()) {
            return true;
        }

        $user = $this->user();

        return $user instanceof User && $user->can('scanReceipt', Expense::class);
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
            'client_uuid' => ['required', 'uuid'],
            'image_key' => ['missing'],
            'receipt_image_key' => ['missing'],
            'receipt_image' => $this->receiptImageRules(required: false),
            'receipt_items' => ['nullable', Rule::prohibitedIf(!$this->hasFile('receipt_image')), 'array'],
            ...$this->receiptItemRules(),
        ];
    }

    public function hasReceipt(): bool
    {
        return $this->hasFile('receipt_image');
    }

    public function toDto(): CreateExpenseData
    {
        return $this->createExpenseData();
    }

    public function toConfirmReceiptDto(): ConfirmReceiptExpenseData
    {
        $file = $this->file('receipt_image');

        if (!$file instanceof UploadedFile) {
            throw new LogicException('Validated receipt image is missing.');
        }

        $contents = $file->get();

        if ($contents === false) {
            throw new ReceiptImageStorageException('Receipt image could not be read.');
        }

        return new ConfirmReceiptExpenseData(
            expense: $this->toDto(),
            imageContents: $contents,
            items: $this->confirmedReceiptItems(),
        );
    }

    /**
     * Prepare the data for validation.
     */
    protected function prepareForValidation(): void
    {
        $this->normalizeDecimalFields();
        $this->normalizeReceiptItemDecimalFields();
    }

    private function hasReceiptPayload(): bool
    {
        return $this->hasFile('receipt_image')
            || $this->filled('receipt_image')
            || $this->exists('receipt_items')
            || $this->exists('image_key')
            || $this->exists('receipt_image_key');
    }
}
