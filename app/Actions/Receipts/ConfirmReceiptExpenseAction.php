<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\Actions\Expense\CreateExpenseAction;
use App\DataTransferObjects\Receipts\ConfirmedReceiptItemData;
use App\DataTransferObjects\Receipts\ConfirmReceiptExpenseData;
use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Jobs\Receipts\DeleteReceiptImageJob;
use App\Models\Expense;
use App\Models\PendingReceiptImageDeletion;
use App\Models\Receipt;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class ConfirmReceiptExpenseAction
{
    private const int RESERVATION_TTL_MINUTES = 10;

    public function __construct(
        private DatabaseManager $db,
        private ReceiptImageService $receiptImages,
        private CreateExpenseAction $createExpense,
        private Dispatcher $dispatcher,
        private LoggerInterface $logger,
    ) {}

    public function __invoke(ConfirmReceiptExpenseData $data): Expense
    {
        $imageKey = $this->receiptImages->generateKey();
        $reservation = PendingReceiptImageDeletion::query()->create([
            'image_key' => $imageKey,
            'delete_after' => now()->addMinutes(self::RESERVATION_TTL_MINUTES),
        ]);

        try {
            $this->receiptImages->put($imageKey, $data->imageContents);
        } catch (Throwable $exception) {
            $this->logger->warning('Unable to upload receipt image.', [
                'pending_deletion_id' => $reservation->id,
            ]);
            $this->releaseReservationForCleanup($reservation->id);

            throw $exception;
        }

        try {
            return $this->db->transaction(function () use ($data, $imageKey, $reservation): Expense {
                $lockedReservation = PendingReceiptImageDeletion::query()
                    ->whereKey($reservation->id)
                    ->lockForUpdate()
                    ->first();

                if (!$lockedReservation instanceof PendingReceiptImageDeletion || !$lockedReservation->isActiveReservation()) {
                    throw new ReceiptImageStorageException('Receipt image reservation expired before confirmation.');
                }

                $expense = ($this->createExpense)($data->expense);

                if (!$expense->wasRecentlyCreated) {
                    $lockedReservation->update(['delete_after' => null]);

                    $this->db->afterCommit(function () use ($lockedReservation): void {
                        $this->dispatchCleanupJob($lockedReservation->id);
                    });

                    return $expense;
                }

                $receipt = Receipt::query()->create([
                    'expense_id' => $expense->id,
                    'image_key' => $imageKey,
                ]);

                if ($data->items !== []) {
                    $receipt->items()->createMany(array_map(
                        static fn (ConfirmedReceiptItemData $item, int $position): array => [
                            'position' => $position,
                            'description' => $item->description,
                            'quantity' => $item->quantity,
                            'unit_price' => $item->unitPrice,
                            'discount' => $item->discount,
                            'line_total' => $item->lineTotal,
                        ],
                        $data->items,
                        array_keys($data->items),
                    ));
                }

                $lockedReservation->delete();

                return $expense;
            });
        } catch (Throwable $exception) {
            $this->releaseReservationForCleanup($reservation->id);

            throw $exception;
        }
    }

    private function releaseReservationForCleanup(int $reservationId): void
    {
        PendingReceiptImageDeletion::query()
            ->whereKey($reservationId)
            ->update(['delete_after' => null]);

        $this->dispatchCleanupJob($reservationId);
    }

    private function dispatchCleanupJob(int $pendingDeletionId): void
    {
        try {
            $this->dispatcher->dispatch(new DeleteReceiptImageJob($pendingDeletionId));
        } catch (Throwable) {
            $this->logger->warning('Unable to dispatch receipt image deletion job.', [
                'pending_deletion_id' => $pendingDeletionId,
            ]);
        }
    }
}
