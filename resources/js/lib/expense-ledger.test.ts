import { describe, expect, it } from 'vitest';
import {
    calculateReceiptDiscountsCents,
    extractReceiptMerchant,
    summarizeDayExpenses,
} from './expense-ledger';

describe('expense-ledger', () => {
    it('sums stored USD totals without mixing incompatible currencies in VES subtotals', () => {
        const mixed = summarizeDayExpenses([
            {
                currency: 'VES',
                amount: '100.00',
                amount_usd: '2.74',
            },
            {
                currency: 'USD',
                amount: '10.00',
                amount_usd: '10.00',
            },
        ]);

        expect(mixed.count).toBe(2);
        expect(mixed.usdTotalCents).toBe(1274);
        expect(mixed.vesTotalCents).toBeNull();

        const vesOnly = summarizeDayExpenses([
            {
                currency: 'VES',
                amount: '100.10',
                amount_usd: '2.74',
            },
            {
                currency: 'VES',
                amount: '50.20',
                amount_usd: '1.37',
            },
        ]);

        expect(vesOnly.count).toBe(2);
        expect(vesOnly.usdTotalCents).toBe(411);
        expect(vesOnly.vesTotalCents).toBe(15030);

        const usdOnly = summarizeDayExpenses([
            {
                currency: 'USD',
                amount: '10.00',
                amount_usd: '10.00',
            },
            {
                currency: 'USD',
                amount: '5.50',
                amount_usd: '5.50',
            },
        ]);

        expect(usdOnly.count).toBe(2);
        expect(usdOnly.usdTotalCents).toBe(1550);
        expect(usdOnly.vesTotalCents).toBeNull();
    });

    it('extracts merchant only when notes follow the scanned receipt separator', () => {
        expect(
            extractReceiptMerchant('Automercados Plaza — Harina PAN, Queso'),
        ).toBe('Automercados Plaza');
        expect(
            extractReceiptMerchant('Compra semanal sin comercio'),
        ).toBeNull();
        expect(extractReceiptMerchant('  — Sin nombre')).toBeNull();
        expect(extractReceiptMerchant(null)).toBeNull();
    });

    it('sums line discounts in exact integer cents and ignores blank or invalid values', () => {
        expect(
            calculateReceiptDiscountsCents([
                { discount: '1,10' },
                { discount: '0.20' },
                { discount: '' },
                { discount: 'invalid' },
            ]),
        ).toBe(130);

        expect(
            calculateReceiptDiscountsCents([
                { discount: '' },
                { discount: '0.00' },
            ]),
        ).toBe(0);
    });
});
