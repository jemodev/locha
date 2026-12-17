import { describe, expect, it } from 'vitest';
import {
    parseMoneyToCents,
    reconcileReceiptTotals,
    toReceiptItemPayloads,
} from './receipt-totals';

describe('receipt-totals', () => {
    it('parses local Venezuelan and dot decimals into exact cents without float drift', () => {
        expect(parseMoneyToCents('0.10')).toBe(10);
        expect(parseMoneyToCents('0.20')).toBe(20);
        expect(parseMoneyToCents('1.250,50')).toBe(125050);
        expect(parseMoneyToCents('9,00')).toBe(900);
        expect(parseMoneyToCents('5')).toBe(500);
    });

    it('rejects incomplete or invalid inputs instead of treating them as valid amounts', () => {
        expect(parseMoneyToCents('')).toBeNull();
        expect(parseMoneyToCents('   ')).toBeNull();
        expect(parseMoneyToCents('.')).toBeNull();
        expect(parseMoneyToCents('12.')).toBeNull();
        expect(parseMoneyToCents('12,')).toBeNull();
        expect(parseMoneyToCents('-1.00')).toBeNull();
        expect(parseMoneyToCents('1.234')).toBeNull();
        expect(parseMoneyToCents('abc')).toBeNull();
    });

    it('reconciles CA-23.1 and CA-23.2 using only line_total without double-subtracting discounts', () => {
        const items = [
            // 2 x USD 5 with USD 1 line discount -> line_total 9.00
            { line_total: '9.00' },
            { line_total: '3.00' },
        ];

        const matching = reconcileReceiptTotals(items, '12.00', 'USD');
        expect(matching.itemsTotalCents).toBe(1200);
        expect(matching.expenseAmountCents).toBe(1200);
        expect(matching.differenceCents).toBe(0);
        expect(matching.hasMismatch).toBe(false);

        const mismatch = reconcileReceiptTotals(items, '13.00', 'USD');
        expect(mismatch.itemsTotalCents).toBe(1200);
        expect(mismatch.expenseAmountCents).toBe(1300);
        expect(mismatch.differenceCents).toBe(100);
        expect(mismatch.hasMismatch).toBe(true);
        expect(mismatch.formattedItemsTotal).toBe('USD 12,00');
        expect(mismatch.formattedExpenseAmount).toBe('USD 13,00');
        expect(mismatch.formattedDifference).toBe('USD 1,00');

        const corrected = reconcileReceiptTotals(
            [{ line_total: '9.00' }, { line_total: '4.00' }],
            '13.00',
            'USD',
        );
        expect(corrected.itemsTotalCents).toBe(1300);
        expect(corrected.differenceCents).toBe(0);
        expect(corrected.hasMismatch).toBe(false);
    });

    it('avoids floating-point phantom differences on 0.10 + 0.20 = 0.30 and formats VES', () => {
        const result = reconcileReceiptTotals(
            [{ line_total: '0,10' }, { line_total: '0,20' }],
            '0,30',
            'VES',
        );

        expect(result.itemsTotalCents).toBe(30);
        expect(result.expenseAmountCents).toBe(30);
        expect(result.differenceCents).toBe(0);
        expect(result.hasMismatch).toBe(false);
        expect(result.formattedItemsTotal).toBe('Bs 0,30');
    });

    it('flags incomplete line_total entries without crashing or treating them as valid', () => {
        const result = reconcileReceiptTotals(
            [{ line_total: '9.00' }, { line_total: '3.' }],
            '12.00',
            'USD',
        );

        expect(result.hasIncompleteItems).toBe(true);
        expect(result.itemsTotalCents).toBe(900);
        expect(result.hasMismatch).toBe(true);
        expect(result.differenceCents).toBe(300);
    });

    it('strips localId when building server payloads and converts empty discount to null', () => {
        const payloads = toReceiptItemPayloads([
            {
                localId: 'local-1',
                description: 'Harina PAN',
                quantity: '2',
                unit_price: '5.00',
                discount: '1.00',
                line_total: '9.00',
            },
            {
                localId: 'local-2',
                description: 'Queso',
                quantity: '0.5',
                unit_price: '6.00',
                discount: '   ',
                line_total: '3.00',
            },
        ]);

        expect(payloads).toEqual([
            {
                description: 'Harina PAN',
                quantity: '2',
                unit_price: '5.00',
                discount: '1.00',
                line_total: '9.00',
            },
            {
                description: 'Queso',
                quantity: '0.5',
                unit_price: '6.00',
                discount: null,
                line_total: '3.00',
            },
        ]);
    });
});
