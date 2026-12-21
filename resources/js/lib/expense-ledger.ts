import { parseMoneyToCents } from '@/lib/receipt-totals';

export type LedgerExpense = {
    currency: 'VES' | 'USD';
    amount: string;
    amount_usd: string;
};

export type DayExpenseSummary = {
    count: number;
    usdTotalCents: number;
    /** Present only when every expense in the day shares VES currency. */
    vesTotalCents: number | null;
};

export function summarizeDayExpenses(
    expenses: ReadonlyArray<LedgerExpense>,
): DayExpenseSummary {
    let usdTotalCents = 0;
    let vesTotalCents = 0;
    let allVes = expenses.length > 0;

    for (const expense of expenses) {
        usdTotalCents += parseMoneyToCents(expense.amount_usd) ?? 0;

        if (expense.currency === 'VES') {
            vesTotalCents += parseMoneyToCents(expense.amount) ?? 0;
        } else {
            allVes = false;
        }
    }

    return {
        count: expenses.length,
        usdTotalCents,
        vesTotalCents: allVes ? vesTotalCents : null,
    };
}

export function extractReceiptMerchant(
    notes: string | null | undefined,
): string | null {
    if (typeof notes !== 'string') {
        return null;
    }

    const separatorIndex = notes.indexOf(' — ');

    if (separatorIndex <= 0) {
        return null;
    }

    const candidate = notes.slice(0, separatorIndex).trim();

    return candidate === '' ? null : candidate;
}

export function calculateReceiptDiscountsCents(
    items: ReadonlyArray<{ discount: string }>,
): number {
    let totalCents = 0;

    for (const item of items) {
        const cents = parseMoneyToCents(item.discount);

        if (cents !== null && cents > 0) {
            totalCents += cents;
        }
    }

    return totalCents;
}
