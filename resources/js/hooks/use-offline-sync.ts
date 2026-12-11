import { useCallback, useEffect, useRef, useState } from 'react';
import { toast } from 'sonner';
import { useOnlineStatus } from '@/hooks/use-online-status';
import {
    enqueue,
    getLastKnownRate,
    list,
    markRejected,
    remove,
    saveLastKnownRate,
    type PendingExpense,
    type PendingExpenseInput,
} from '@/lib/offline-queue';
import { sync } from '@/routes/expenses';
import type { RateQuote } from '@/types/expenses';

type SyncValidationBody = {
    message?: string;
    errors?: Record<string, string[]>;
};

function readXsrfToken(): string | null {
    if (typeof document === 'undefined') {
        return null;
    }

    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : null;
}

function extractValidationErrors(
    body: SyncValidationBody | null,
): Record<string, string[]> {
    if (body?.errors && Object.keys(body.errors).length > 0) {
        return body.errors;
    }

    return {
        general: [body?.message ?? 'El gasto no pasó la validación del servidor.'],
    };
}

type UseOfflineSyncOptions = {
    onSynced?: () => void;
};

export function useOfflineSync(options: UseOfflineSyncOptions = {}) {
    const online = useOnlineStatus();
    const [items, setItems] = useState<PendingExpense[]>([]);
    const [syncing, setSyncing] = useState(false);
    const [deviceLastKnownRate, setDeviceLastKnownRate] =
        useState<RateQuote | null>(null);
    const syncingRef = useRef(false);
    const onSyncedRef = useRef(options.onSynced);

    useEffect(() => {
        onSyncedRef.current = options.onSynced;
    }, [options.onSynced]);

    const refresh = useCallback(async (): Promise<PendingExpense[]> => {
        const next = await list();
        setItems(next);

        return next;
    }, []);

    const syncNow = useCallback(async (): Promise<void> => {
        if (syncingRef.current || !navigator.onLine) {
            return;
        }

        syncingRef.current = true;
        let syncedCount = 0;

        try {
            const current = await list();
            const pending = current.filter((item) => item.status === 'pending');

            if (pending.length === 0) {
                setItems(current);
                return;
            }

            setSyncing(true);

            for (const item of pending) {
                if (!navigator.onLine) {
                    break;
                }

                const xsrf = readXsrfToken();
                let response: Response;

                try {
                    response = await fetch(sync.url(), {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: {
                            'Content-Type': 'application/json',
                            Accept: 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            ...(xsrf !== null ? { 'X-XSRF-TOKEN': xsrf } : {}),
                        },
                        body: JSON.stringify({
                            client_uuid: item.client_uuid,
                            amount: item.amount,
                            currency: item.currency,
                            category_id: item.category_id,
                            payment_method: item.payment_method,
                            spent_on: item.spent_on,
                            notes: item.notes !== '' ? item.notes : null,
                            rate_mode: item.rate_mode,
                            exchange_rate:
                                item.rate_mode === 'manual'
                                    ? item.exchange_rate
                                    : null,
                        }),
                    });
                } catch {
                    break;
                }

                if (response.status === 200 || response.status === 201) {
                    await remove(item.client_uuid);
                    syncedCount += 1;
                    await refresh();
                    continue;
                }

                if (response.status === 422) {
                    let body: SyncValidationBody | null = null;

                    try {
                        body = (await response.json()) as SyncValidationBody;
                    } catch {
                        body = null;
                    }

                    await markRejected(
                        item.client_uuid,
                        extractValidationErrors(body),
                    );
                    await refresh();
                    continue;
                }

                // 401, 419, 5xx: keep pending and retry on next online event.
                break;
            }
        } finally {
            syncingRef.current = false;
            setSyncing(false);
        }

        if (syncedCount > 0) {
            toast.success(
                syncedCount === 1
                    ? '1 gasto sincronizado.'
                    : `${syncedCount} gastos sincronizados.`,
            );
            onSyncedRef.current?.();
        }
    }, [refresh]);

    useEffect(() => {
        void (async () => {
            const [initialItems, cachedRate] = await Promise.all([
                list(),
                getLastKnownRate(),
            ]);
            setItems(initialItems);
            setDeviceLastKnownRate(cachedRate);
        })();
    }, []);

    useEffect(() => {
        if (online) {
            void syncNow();
        }
    }, [online, syncNow]);

    const enqueueExpense = useCallback(
        async (input: PendingExpenseInput): Promise<PendingExpense> => {
            const record = await enqueue(input);
            await refresh();

            return record;
        },
        [refresh],
    );

    const dismissItem = useCallback(
        async (clientUuid: string): Promise<void> => {
            await remove(clientUuid);
            await refresh();
        },
        [refresh],
    );

    const persistLastKnownRate = useCallback(
        async (rate: RateQuote): Promise<void> => {
            await saveLastKnownRate(rate);
            setDeviceLastKnownRate(rate);
        },
        [],
    );

    const pendingCount = items.filter(
        (item) => item.status === 'pending',
    ).length;

    return {
        online,
        items,
        pendingCount,
        syncing,
        deviceLastKnownRate,
        enqueueExpense,
        dismissItem,
        persistLastKnownRate,
        syncNow,
    };
}
