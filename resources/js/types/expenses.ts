export type Category = {
    id: number;
    name: string;
    slug: string;
};

export type RateSource = 'bcv' | 'fallback' | 'manual';

export type RateQuote = {
    rate: string;
    source: RateSource;
    date: string;
};

export type PaymentMethodOption = {
    value: string;
    label: string;
};

export type RecordExpenseProps = {
    canScanReceipts: boolean;
    categories: { data: Category[] };
    paymentMethods: PaymentMethodOption[];
    todayRate: { data: RateQuote } | null;
    lastKnownRate: { data: RateQuote } | null;
    proposedRate?: { data: RateQuote } | null;
    monthTotals?: { data: CategoryTotal[] };
    recentExpenses?: { data: Expense[] };
};

export type Expense = {
    id: number;
    amount: string;
    currency: 'VES' | 'USD';
    exchange_rate: string;
    rate_source: RateSource;
    amount_usd: string;
    spent_on: string;
    notes: string | null;
    payment_method: string;
    payment_method_label: string;
    paid_in_usd: boolean;
    category: Category;
};

export type DayRate = {
    rate: string;
    source: RateSource;
    date: string;
};

export type IndexExpenseProps = {
    month: string;
    prevMonth: string;
    nextMonth: string;
    expenses: { data: Expense[] };
    dayRates: Record<string, DayRate>;
};

export type CategoryTotal = {
    name: string;
    total: string;
    percentage: number;
};

export type MonthSummaryProps = {
    month: string;
    prevMonth: string;
    nextMonth: string;
    total: string;
    categories: { data: CategoryTotal[] };
};

export type EditExpenseProps = {
    expense: { data: Expense };
    categories: { data: Category[] };
    paymentMethods: PaymentMethodOption[];
    proposedRate?: { data: RateQuote } | null;
};

export type ScannedReceiptItem = {
    description: string;
    quantity: string | null;
    unit_price: string | null;
    discount: string | null;
    line_total: string | null;
};

export type ScannedReceipt = {
    amount: string;
    currency: 'VES' | 'USD';
    spent_on: string;
    category_id: number | null;
    payment_method: string | null;
    notes: string | null;
    items: ScannedReceiptItem[];
    low_confidence: boolean;
};
