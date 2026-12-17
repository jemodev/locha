<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\DataTransferObjects\Receipts\ConfirmedReceiptItemData;
use App\Models\Receipt;

final readonly class SyncReceiptItemsAction
{
    /**
     * @param  list<ConfirmedReceiptItemData>  $items
     */
    public function __invoke(Receipt $receipt, array $items): void
    {
        $receipt->items()->delete();

        if ($items === []) {
            return;
        }

        $receipt->items()->createMany(array_map(
            static fn (ConfirmedReceiptItemData $item, int $position): array => [
                'position' => $position,
                'description' => $item->description,
                'quantity' => $item->quantity,
                'unit_price' => $item->unitPrice,
                'discount' => $item->discount,
                'line_total' => $item->lineTotal,
            ],
            $items,
            array_keys($items),
        ));
    }
}
