<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Actions\Receipts\DispatchPendingReceiptImageDeletionsAction;
use Illuminate\Console\Command;

#[\Illuminate\Console\Attributes\Description('Dispatch deletion jobs for pending private receipt image cleanups.')]
#[\Illuminate\Console\Attributes\Signature('receipts:recover-pending-deletions')]
final class RecoverPendingReceiptImageDeletionsCommand extends Command
{
    public function handle(DispatchPendingReceiptImageDeletionsAction $dispatchPending): int
    {
        $dispatched = ($dispatchPending)();

        $this->info(sprintf('Dispatched %d pending receipt image deletion job(s).', $dispatched));

        return self::SUCCESS;
    }
}
