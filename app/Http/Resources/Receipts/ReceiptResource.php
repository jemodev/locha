<?php

declare(strict_types=1);

namespace App\Http\Resources\Receipts;

use App\Models\Receipt;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Receipt
 */
final class ReceiptResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'image_url' => route('expenses.receipt.image', ['expense' => $this->expense_id], false),
            'items' => ReceiptItemResource::collection($this->whenLoaded('items')),
        ];
    }
}
