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
    categories: { data: Category[] };
    paymentMethods: PaymentMethodOption[];
    todayRate: { data: RateQuote } | null;
    lastKnownRate: { data: RateQuote } | null;
    proposedRate?: { data: RateQuote } | null;
};