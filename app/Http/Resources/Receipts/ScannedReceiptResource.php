<?php

declare(strict_types=1);

namespace App\Http\Resources\Receipts;

use App\DataTransferObjects\Receipts\ScannedReceiptData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin ScannedReceiptData
 */
final class ScannedReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency->value,
            'spent_on' => $this->spentOn->toDateString(),
            'category_id' => $this->categoryId,
            'payment_method' => $this->paymentMethod?->value,
            'notes' => $this->notes,
            'low_confidence' => $this->lowConfidence,
        ];
    }
}
