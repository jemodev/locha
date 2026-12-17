<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Models\PendingReceiptImageDeletion;
use App\Services\Receipts\ReceiptImageService;
use Psr\Log\LoggerInterface;

final readonly class DeletePendingReceiptImageAction
{
    public function __construct(
        private ReceiptImageService $receiptImages,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(int $pendingDeletionId): void
    {
        $pending = PendingReceiptImageDeletion::query()->find($pendingDeletionId);

        if (!$pending instanceof PendingReceiptImageDeletion) {
            return;
        }

        try {
            $this->receiptImages->delete($pending->image_key);

            if ($this->receiptImages->exists($pending->image_key)) {
                throw new ReceiptImageStorageException('Receipt image still exists after deletion.');
            }
        } catch (ReceiptImageStorageException $exception) {
            $this->logger->warning('Unable to delete pending receipt image.', [
                'pending_deletion_id' => $pending->id,
            ]);

            throw $exception;
        }

        $pending->delete();
    }
}
