<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\Receipt\HasRelations;
use Database\Factories\ReceiptFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $expense_id
 * @property string $image_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Expense $expense
 * @property-read Collection<int, ReceiptItem> $items
 */
#[Fillable(['expense_id', 'image_key'])]
#[Hidden(['image_key'])]
final class Receipt extends Model
{
    /** @use HasFactory<ReceiptFactory> */
    use HasFactory;

    use HasRelations;
}
