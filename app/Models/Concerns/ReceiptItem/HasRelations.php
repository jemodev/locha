<?php

declare(strict_types=1);

namespace App\Models\Concerns\ReceiptItem;

use App\Models\Receipt;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

trait HasRelations
{
    /**
     * @return BelongsTo<Receipt, $this>
     */
    public function receipt(): BelongsTo
    {
        return $this->belongsTo(Receipt::class);
    }
}
