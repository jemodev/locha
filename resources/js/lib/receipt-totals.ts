import { formatVeAmount, parseVeNumber } from '@/lib/money';
import type {
    EditableReceiptItem,
    ReceiptItem,
    ReceiptItemPayload,
    ScannedReceiptItem,
} from '@/types/expenses';

const MONEY_PATTERN = /^(\d+)(?:\.(\d{1,2}))?$/;

let localItemSequence = 0;

export function createLocalReceiptItemId(): string {
    localItemSequence += 1;

    return `receipt-item-${localItemSequence}`;
}

export function createEmptyEditableReceiptItem(): EditableReceiptItem {
    return {
        localId: createLocalReceiptItemId(),
        description: '',
        quantity: '1',
        unit_price: '',
        discount: '',
        line_total: '',
    };
}

export function toEditableReceiptItems(
    items: ReadonlyArray<ReceiptItem | ScannedReceiptItem>,
): EditableReceiptItem[] {
    return items.map((item) => ({
        localId: createLocalReceiptItemId(),
        description: item.description,
        quantity: item.quantity ?? '',
        unit_price: item.unit_price ?? '',
        discount: item.discount ?? '',
        line_total: item.line_total ?? '',
    }));
}

export function toReceiptItemPayloads(
    items: ReadonlyArray<EditableReceiptItem>,
): ReceiptItemPayload[] {
    return items.map((item) => {
        const trimmedDiscount = item.discount.trim();

        return {
            description: item.description,
            quantity: item.quantity,
            unit_price: item.unit_price,
            discount: trimmedDiscount === '' ? null : trimmedDiscount,
            line_total: item.line_total,
        };
    });
}

export function parseMoneyToCents(input: string): number | null {
    const normalized = parseVeNumber(input);

    if (normalized === '') {
        return null;
    }

    const match = MONEY_PATTERN.exec(normalized);

    if (match === null) {
        return null;
    }

    const whole = Number(match[1]);
    const fraction = Number((match[2] ?? '').padEnd(2, '0'));

    if (!Number.isSafeInteger(whole) || !Number.isSafeInteger(fraction)) {
        return null;
    }

    const cents = whole * 100 + fraction;

    return Number.isSafeInteger(cents) ? cents : null;
}

export function formatReceiptMoney(
    cents: number,
    currency: 'VES' | 'USD',
): string {
    const prefix = currency === 'USD' ? 'USD' : 'Bs';

    return `${prefix} ${formatVeAmount(cents / 100)}`;
}

export type ReceiptReconciliation = {
    itemsTotalCents: number;
    expenseAmountCents: number | null;
    differenceCents: number | null;
    hasMismatch: boolean;
    hasIncompleteItems: boolean;
    formattedItemsTotal: string;
    formattedExpenseAmount: string | null;
    formattedDifference: string | null;
};

export function reconcileReceiptTotals(
    items: ReadonlyArray<{ line_total: string }>,
    expenseAmount: string,
    currency: 'VES' | 'USD',
): ReceiptReconciliation {
    let itemsTotalCents = 0;
    let hasIncompleteItems = false;

    for (const item of items) {
        const cents = parseMoneyToCents(item.line_total);

        if (cents === null) {
            hasIncompleteItems = true;
            continue;
        }

        itemsTotalCents += cents;
    }

    const expenseAmountCents = parseMoneyToCents(expenseAmount);
    const differenceCents =
        expenseAmountCents === null
            ? null
            : Math.abs(itemsTotalCents - expenseAmountCents);

    return {
        itemsTotalCents,
        expenseAmountCents,
        differenceCents,
        hasMismatch: differenceCents !== null && differenceCents > 0,
        hasIncompleteItems,
        formattedItemsTotal: formatReceiptMoney(itemsTotalCents, currency),
        formattedExpenseAmount:
            expenseAmountCents === null
                ? null
                : formatReceiptMoney(expenseAmountCents, currency),
        formattedDifference:
            differenceCents === null
                ? null
                : formatReceiptMoney(differenceCents, currency),
    };
}
