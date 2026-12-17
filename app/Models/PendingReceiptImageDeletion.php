<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\PendingReceiptImageDeletionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $image_key
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['image_key'])]
#[Hidden(['image_key'])]
final class PendingReceiptImageDeletion extends Model
{
    /** @use HasFactory<PendingReceiptImageDeletionFactory> */
    use HasFactory;
}
