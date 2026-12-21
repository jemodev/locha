import { AlertCircle, CloudOff, RefreshCw, X } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { formatVeAmount, parseVeNumber } from '@/lib/money';
import type { PendingExpense } from '@/lib/offline-queue';

type Props = {
    online: boolean;
    items: PendingExpense[];
    pendingCount: number;
    syncing: boolean;
    onDismiss: (clientUuid: string) => void;
    onRetrySync: () => void;
};

function formatPendingAmount(amount: string, currency: 'VES' | 'USD'): string {
    const parsed = Number(parseVeNumber(amount));
    const prefix = currency === 'USD' ? '$ ' : 'Bs ';

    if (!Number.isFinite(parsed)) {
        return `${prefix}${amount}`;
    }

    return `${prefix}${formatVeAmount(parsed)}`;
}

export default function OfflineBanner({
    online,
    items,
    pendingCount,
    syncing,
    onDismiss,
    onRetrySync,
}: Props) {
    if (online && items.length === 0) {
        return null;
    }

    return (
        <section
            data-test="offline-banner"
            aria-live="polite"
            className="locha-panel-enter grid gap-3 rounded-2xl border border-warn-line bg-warn-soft p-3.5 text-sm text-warn-ink"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex items-center gap-2.5 font-semibold">
                    {!online ? (
                        <CloudOff className="size-4 shrink-0" />
                    ) : (
                        <AlertCircle className="size-4 shrink-0" />
                    )}
                    <div className="grid gap-0.5">
                        {!online && (
                            <span data-test="offline-status">
                                Sin conexión — los gastos se guardan en el
                                dispositivo.
                            </span>
                        )}
                        {pendingCount > 0 && (
                            <span data-test="pending-sync-count">
                                {pendingCount === 1
                                    ? '1 gasto por sincronizar'
                                    : `${pendingCount} gastos por sincronizar`}
                                {syncing ? ' · Sincronizando…' : ''}
                            </span>
                        )}
                        {online && pendingCount === 0 && items.length > 0 && (
                            <span>
                                Gastos pendientes con error de validación
                            </span>
                        )}
                    </div>
                </div>

                {online && pendingCount > 0 && (
                    <Button
                        type="button"
                        variant="outline"
                        size="sm"
                        disabled={syncing}
                        onClick={onRetrySync}
                    >
                        <RefreshCw className="size-3.5" />
                        Sincronizar
                    </Button>
                )}
            </div>

            {items.length > 0 && (
                <ul
                    data-test="pending-expenses-list"
                    className="grid gap-2 border-t border-warn-line pt-3"
                >
                    {items.map((item) => {
                        const errorMessages = item.errors
                            ? Object.values(item.errors).flat()
                            : [];

                        return (
                            <li
                                key={item.client_uuid}
                                data-test="pending-expense-item"
                                data-status={item.status}
                                className="grid gap-1 rounded-xl bg-card p-3 text-foreground"
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="font-medium tabular-nums">
                                        {item.category_name} ·{' '}
                                        {formatPendingAmount(
                                            item.amount,
                                            item.currency,
                                        )}
                                    </span>
                                    <div className="flex items-center gap-1.5">
                                        <Badge
                                            variant={
                                                item.status === 'rejected'
                                                    ? 'destructive'
                                                    : 'secondary'
                                            }
                                            data-test="pending-expense-status"
                                        >
                                            {item.status === 'rejected'
                                                ? 'Rechazado'
                                                : 'Pendiente'}
                                        </Badge>
                                        {item.status === 'rejected' && (
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Descartar gasto rechazado"
                                                data-test="dismiss-pending-expense"
                                                className="size-6"
                                                onClick={() =>
                                                    onDismiss(item.client_uuid)
                                                }
                                            >
                                                <X className="size-3.5" />
                                            </Button>
                                        )}
                                    </div>
                                </div>
                                <div className="flex items-center justify-between gap-2 text-xs text-muted-foreground tabular-nums">
                                    <span>
                                        {item.spent_on} ·{' '}
                                        {item.payment_method_label}
                                    </span>
                                    {item.estimated_usd !== null && (
                                        <span>
                                            ~{' '}
                                            {formatVeAmount(item.estimated_usd)}{' '}
                                            $
                                        </span>
                                    )}
                                </div>
                                {errorMessages.length > 0 && (
                                    <ul
                                        data-test="pending-expense-error"
                                        className="mt-1 grid gap-0.5 text-xs text-destructive"
                                    >
                                        {errorMessages.map((message, idx) => (
                                            <li key={idx}>{message}</li>
                                        ))}
                                    </ul>
                                )}
                            </li>
                        );
                    })}
                </ul>
            )}
        </section>
    );
}
