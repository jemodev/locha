import { formatVeRate } from '@/lib/money';
import type { RateQuote } from '@/types/expenses';

type Props = {
    lastKnownRate: RateQuote | null;
    onUseLastKnown: () => void;
    onUseManual: () => void;
};

export default function NoRateNotice({
    lastKnownRate,
    onUseLastKnown,
    onUseManual,
}: Props) {
    return (
        <section
            data-test="no-rate-notice"
            aria-labelledby="no-rate-title"
            className="grid gap-3 rounded-[20px] border border-warn-line bg-card p-4"
        >
            <div className="grid gap-1">
                <h2 id="no-rate-title" className="text-base font-bold">
                    Sin tasa disponible para esta fecha.
                </h2>
                <p className="text-sm leading-snug text-muted-foreground">
                    Elige cómo seguir:
                </p>
            </div>
            {lastKnownRate !== null && (
                <button
                    type="button"
                    data-test="use-last-known"
                    onClick={onUseLastKnown}
                    className="flex min-h-[52px] items-center justify-between gap-3 rounded-[14px] border-2 border-primary bg-brand-soft px-3.5 text-left"
                >
                    <span className="grid gap-0.5">
                        <span className="text-[15px] font-semibold">
                            Usar última conocida:{' '}
                            {formatVeRate(Number(lastKnownRate.rate))} Bs/$ del{' '}
                            {lastKnownRate.date}
                        </span>
                    </span>
                </button>
            )}
            <button
                type="button"
                data-test="use-manual-rate"
                onClick={onUseManual}
                className="flex min-h-12 items-center justify-center rounded-[14px] border border-border bg-card px-3.5 text-[15px] font-medium"
            >
                Escribir tasa manual
            </button>
        </section>
    );
}
