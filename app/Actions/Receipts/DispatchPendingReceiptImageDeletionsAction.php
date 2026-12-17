<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\Jobs\Receipts\DeleteReceiptImageJob;
use App\Models\PendingReceiptImageDeletion;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\Eloquent\Builder;

final readonly class DispatchPendingReceiptImageDeletionsAction
{
    public function __construct(
        private Dispatcher $dispatcher,
    ) {}

    public function __invoke(): int
    {
        $dispatched = 0;
        $now = now();

        PendingReceiptImageDeletion::query()
            ->where(static function (Builder $query) use ($now): void {
                $query->whereNull('delete_after')
                    ->orWhere('delete_after', '<=', $now);
            })
            ->orderBy('id')
            ->pluck('id')
            ->each(function (mixed $id) use (&$dispatched): void {
                if (!is_int($id)) {
                    return;
                }

                $this->dispatcher->dispatch(new DeleteReceiptImageJob($id));
                $dispatched++;
            });

        return $dispatched;
    }
}
