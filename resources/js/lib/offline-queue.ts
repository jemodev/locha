import { openDB, type DBSchema, type IDBPDatabase } from 'idb';
import type { RateQuote } from '@/types/expenses';

export type PendingExpenseStatus = 'pending' | 'rejected';

export type PendingExpenseInput = {
    client_uuid: string;
    amount: string;
    currency: 'VES' | 'USD';
    category_id: number;
    category_name: string;
    payment_method: string;
    payment_method_label: string;
    spent_on: string;
    notes: string;
    rate_mode: 'auto' | 'manual';
    exchange_rate: string;
    estimated_usd: number | null;
};

export type PendingExpense = PendingExpenseInput & {
    status: PendingExpenseStatus;
    errors: Record<string, string[]> | null;
    created_at: number;
};

type MetaEntry = {
    key: 'lastKnownRate';
    value: RateQuote;
};

interface LochaOfflineDB extends DBSchema {
    pendingExpenses: {
        key: string;
        value: PendingExpense;
    };
    meta: {
        key: string;
        value: MetaEntry;
    };
}

const DB_NAME = 'locha-offline';
const DB_VERSION = 1;

let dbPromise: Promise<IDBPDatabase<LochaOfflineDB>> | null = null;

function getDb(): Promise<IDBPDatabase<LochaOfflineDB>> {
    if (dbPromise === null) {
        dbPromise = openDB<LochaOfflineDB>(DB_NAME, DB_VERSION, {
            upgrade(db) {
                if (!db.objectStoreNames.contains('pendingExpenses')) {
                    db.createObjectStore('pendingExpenses', {
                        keyPath: 'client_uuid',
                    });
                }

                if (!db.objectStoreNames.contains('meta')) {
                    db.createObjectStore('meta', { keyPath: 'key' });
                }
            },
        });
    }

    return dbPromise;
}

export async function enqueue(
    input: PendingExpenseInput,
): Promise<PendingExpense> {
    const db = await getDb();
    const record: PendingExpense = {
        ...input,
        status: 'pending',
        errors: null,
        created_at: Date.now(),
    };

    await db.put('pendingExpenses', record);

    return record;
}

export async function list(): Promise<PendingExpense[]> {
    const db = await getDb();
    const items = await db.getAll('pendingExpenses');

    return items.sort((a, b) => a.created_at - b.created_at);
}

export async function remove(clientUuid: string): Promise<void> {
    const db = await getDb();

    await db.delete('pendingExpenses', clientUuid);
}

export async function clear(): Promise<void> {
    if (typeof indexedDB === 'undefined') {
        return;
    }

    try {
        const db = await getDb();

        await db.clear('pendingExpenses');
    } catch {
        // IndexedDB may be unavailable; never block logout.
    }
}

export async function markRejected(
    clientUuid: string,
    errors: Record<string, string[]>,
): Promise<void> {
    const db = await getDb();
    const existing = await db.get('pendingExpenses', clientUuid);

    if (existing === undefined) {
        return;
    }

    await db.put('pendingExpenses', {
        ...existing,
        status: 'rejected',
        errors,
    });
}

export async function saveLastKnownRate(rate: RateQuote): Promise<void> {
    const db = await getDb();

    await db.put('meta', {
        key: 'lastKnownRate',
        value: rate,
    });
}

export async function getLastKnownRate(): Promise<RateQuote | null> {
    const db = await getDb();
    const entry = await db.get('meta', 'lastKnownRate');

    return entry?.value ?? null;
}
