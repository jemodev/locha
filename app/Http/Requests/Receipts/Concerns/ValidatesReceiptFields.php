<?php

declare(strict_types=1);

namespace App\Http\Requests\Receipts\Concerns;

use App\DataTransferObjects\Receipts\ConfirmedReceiptItemData;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\ValidationException;

trait ValidatesReceiptFields
{
    /**
     * @return list<ValidationRule|string>
     */
    protected function receiptImageRules(bool $required = true): array
    {
        $maxKilobytes = (int) config('locha.receipts.max_kilobytes');

        return [
            $required ? 'required' : 'nullable',
            'image',
            'mimes:jpeg,png,webp',
            'max:'.$maxKilobytes,
        ];
    }

    /**
     * @return array<string, list<ValidationRule|string>>
     */
    protected function receiptItemRules(string $prefix = 'receipt_items'): array
    {
        return [
            $prefix.'.*' => ['array'],
            $prefix.'.*.description' => ['required', 'string', 'max:255'],
            $prefix.'.*.quantity' => ['required', 'numeric', 'gt:0', 'decimal:0,3', 'max:999999999.999'],
            $prefix.'.*.unit_price' => ['required', 'numeric', 'gte:0', 'decimal:0,2', 'max:9999999999999.99'],
            $prefix.'.*.discount' => ['nullable', 'numeric', 'gte:0', 'decimal:0,2', 'max:9999999999999.99'],
            $prefix.'.*.line_total' => ['required', 'numeric', 'gte:0', 'decimal:0,2', 'max:9999999999999.99'],
            $prefix.'.*.category_id' => ['missing'],
            $prefix.'.*.category' => ['missing'],
        ];
    }

    protected function normalizeReceiptItemDecimalFields(string $key = 'receipt_items'): void
    {
        $items = $this->input($key);

        if (!is_array($items)) {
            return;
        }

        $normalized = [];

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                $normalized[$index] = $item;

                continue;
            }

            foreach (['quantity', 'unit_price', 'discount', 'line_total'] as $field) {
                if (!array_key_exists($field, $item)) {
                    continue;
                }

                $value = $item[$field];

                if (!is_string($value) && !is_numeric($value)) {
                    continue;
                }

                $stringValue = trim((string) $value);

                if ($stringValue === '') {
                    $item[$field] = null;

                    continue;
                }

                if (str_contains($stringValue, ',') && str_contains($stringValue, '.')) {
                    $stringValue = str_replace('.', '', $stringValue);
                }

                $item[$field] = str_replace(',', '.', $stringValue);
            }

            $normalized[$index] = $item;
        }

        $this->merge([$key => $normalized]);
    }

    /**
     * @return list<ConfirmedReceiptItemData>
     */
    protected function confirmedReceiptItems(string $key = 'receipt_items'): array
    {
        $items = $this->validated($key);

        if (!is_array($items)) {
            return [];
        }

        $dtos = [];

        foreach ($items as $index => $item) {
            if (!is_array($item)) {
                continue;
            }

            $description = is_string($item['description'] ?? null) ? trim($item['description']) : '';
            $quantity = $this->assertNumericField($item['quantity'] ?? null, "{$key}.{$index}.quantity");
            $unitPrice = $this->assertNumericField($item['unit_price'] ?? null, "{$key}.{$index}.unit_price");
            $discount = $item['discount'] ?? null;
            $normalizedDiscount = $discount === null
                ? null
                : $this->assertNumericField($discount, "{$key}.{$index}.discount");
            $lineTotal = $this->assertNumericField($item['line_total'] ?? null, "{$key}.{$index}.line_total");

            $dtos[] = new ConfirmedReceiptItemData(
                description: $description,
                quantity: $quantity,
                unitPrice: $unitPrice,
                discount: $normalizedDiscount,
                lineTotal: $lineTotal,
            );
        }

        return $dtos;
    }

    /**
     * @return numeric-string
     */
    private function assertNumericField(mixed $value, string $attribute): string
    {
        $string = is_string($value) || is_int($value) || is_float($value) ? (string) $value : '';

        if (!is_numeric($string)) {
            throw ValidationException::withMessages([
                $attribute => __('validation.numeric', ['attribute' => $attribute]),
            ]);
        }

        return $string;
    }
}
