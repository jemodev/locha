<?php

declare(strict_types=1);

namespace App\Jobs\Receipts;

use App\Actions\Receipts\DeletePendingReceiptImageAction;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Tries;
use Psr\Log\LoggerInterface;
use Throwable;

#[Tries(5)]
#[\Illuminate\Queue\Attributes\UniqueFor(3600)]
final class DeleteReceiptImageJob implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $pendingDeletionId,
    ) {}

    public function uniqueId(): string
    {
        return (string) $this->pendingDeletionId;
    }

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [10, 30, 60, 120];
    }

    public function handle(DeletePendingReceiptImageAction $deletePendingReceiptImage): void
    {
        ($deletePendingReceiptImage)($this->pendingDeletionId);
    }

    public function failed(?Throwable $exception): void
    {
        resolve(LoggerInterface::class)->error('Pending receipt image deletion failed permanently.', [
            'pending_deletion_id' => $this->pendingDeletionId,
        ]);
    }
}
