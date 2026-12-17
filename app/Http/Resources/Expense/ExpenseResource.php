<?php

declare(strict_types=1);

namespace App\Http\Resources\Expense;

use App\Enums\Currency;
use App\Http\Resources\Category\CategoryResource;
use App\Http\Resources\Receipts\ReceiptResource;
use App\Models\Expense;
use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Expense
 */
final class ExpenseResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'amount' => $this->amount,
            'currency' => $this->currency->value,
            'exchange_rate' => $this->exchange_rate,
            'rate_source' => $this->rate_source->value,
            'amount_usd' => $this->amount_usd,
            'spent_on' => $this->spent_on->toDateString(),
            'notes' => $this->notes,
            'payment_method' => $this->payment_method->value,
            'payment_method_label' => $this->payment_method->label(),
            'paid_in_usd' => $this->currency === Currency::Usd,
            'category' => new CategoryResource($this->whenLoaded('category')),
            'receipt' => $this->whenLoaded(
                'receipt',
                fn (): ?ReceiptResource => $this->receipt instanceof Receipt
                    ? new ReceiptResource($this->receipt)
                    : null,
            ),
        ];
    }
}
