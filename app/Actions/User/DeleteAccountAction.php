<?php

declare(strict_types=1);

namespace App\Actions\User;

use App\Actions\Receipts\QueueReceiptImageDeletionsAction;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Builder;

final readonly class DeleteAccountAction
{
    public function __construct(
        private DatabaseManager $db,
        private QueueReceiptImageDeletionsAction $queueReceiptImageDeletions,
    ) {}

    public function __invoke(User $user): void
    {
        $this->db->transaction(function () use ($user): void {
            /** @var list<string> $imageKeys */
            $imageKeys = Receipt::query()
                ->whereHas('expense', static function (Builder $query) use ($user): void {
                    $query->where('user_id', $user->id);
                })
                ->pluck('image_key')
                ->filter(static fn (mixed $key): bool => is_string($key) && $key !== '')
                ->values()
                ->all();

            $user->delete();

            ($this->queueReceiptImageDeletions)($imageKeys);
        });
    }
}
