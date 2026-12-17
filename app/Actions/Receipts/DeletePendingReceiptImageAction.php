<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Models\PendingReceiptImageDeletion;
use App\Models\Receipt;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Database\DatabaseManager;
use Psr\Log\LoggerInterface;

final readonly class DeletePendingReceiptImageAction
{
    public function __construct(
        private DatabaseManager $db,
        private ReceiptImageService $receiptImages,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(int $pendingDeletionId): void
    {
        $imageKey = $this->claimEligibleKey($pendingDeletionId);

        if ($imageKey === null) {
            return;
        }

        try {
            $this->receiptImages->delete($imageKey);

            if ($this->receiptImages->exists($imageKey)) {
                throw new ReceiptImageStorageException('Receipt image still exists after deletion.');
            }
        } catch (ReceiptImageStorageException $exception) {
            $this->logger->warning('Unable to delete pending receipt image.', [
                'pending_deletion_id' => $pendingDeletionId,
            ]);

            throw $exception;
        }

        PendingReceiptImageDeletion::query()->whereKey($pendingDeletionId)->delete();
    }

    private function claimEligibleKey(int $pendingDeletionId): ?string
    {
        return $this->db->transaction(static function () use ($pendingDeletionId): ?string {
            $pending = PendingReceiptImageDeletion::query()
                ->whereKey($pendingDeletionId)
                ->lockForUpdate()
                ->first();

            if (!$pending instanceof PendingReceiptImageDeletion) {
                return null;
            }

            if ($pending->isActiveReservation()) {
                return null;
            }

            if (Receipt::query()->where('image_key', $pending->image_key)->exists()) {
                $pending->delete();

                return null;
            }

            if ($pending->delete_after !== null) {
                $pending->update(['delete_after' => null]);
            }

            return $pending->image_key;
        });
    }
}
