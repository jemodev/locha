<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\Jobs\Receipts\DeleteReceiptImageJob;
use App\Models\PendingReceiptImageDeletion;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\DatabaseManager;
use Psr\Log\LoggerInterface;
use Throwable;

final readonly class QueueReceiptImageDeletionsAction
{
    public function __construct(
        private DatabaseManager $db,
        private Dispatcher $dispatcher,
        private LoggerInterface $logger,
    ) {}

    /**
     * @param  list<string>  $imageKeys
     */
    public function __invoke(array $imageKeys): void
    {
        $validKeys = array_values(array_filter(
            $imageKeys,
            static fn (string $key): bool => $key !== '',
        ));

        if ($validKeys === []) {
            return;
        }

        $pendingIds = array_map(
            static fn (string $imageKey): int => PendingReceiptImageDeletion::query()->firstOrCreate([
                'image_key' => $imageKey,
            ])->id,
            $validKeys,
        );

        $this->db->afterCommit(function () use ($pendingIds): void {
            foreach ($pendingIds as $pendingId) {
                try {
                    $this->dispatcher->dispatch(new DeleteReceiptImageJob($pendingId));
                } catch (Throwable) {
                    $this->logger->warning('Unable to dispatch receipt image deletion job.', [
                        'pending_deletion_id' => $pendingId,
                    ]);
                }
            }
        });
    }
}
