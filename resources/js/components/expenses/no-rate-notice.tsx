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
            className="locha-panel-enter grid gap-3 rounded-2xl border border-warn-line bg-warn-soft p-4 text-warn-ink"
        >
            <div className="grid gap-1">
                <h2 id="no-rate-title" className="text-base font-bold">
                    Sin tasa disponible para esta fecha.
                </h2>
                <p className="text-sm leading-snug">Elige cómo seguir:</p>
            </div>
            {lastKnownRate !== null && (
                <button
                    type="button"
                    data-test="use-last-known"
                    onClick={onUseLastKnown}
                    className="locha-transition flex min-h-12 items-center justify-between gap-3 rounded-xl border-2 border-primary bg-brand-soft px-3.5 text-left text-primary outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50"
                >
                    <span className="text-sm font-semibold tabular-nums">
                        Usar última conocida:{' '}
                        {formatVeRate(Number(lastKnownRate.rate))} Bs/$ del{' '}
                        {lastKnownRate.date}
                    </span>
                </button>
            )}
            <button
                type="button"
                data-test="use-manual-rate"
                onClick={onUseManual}
                className="locha-transition flex min-h-11 items-center justify-center rounded-xl border border-border bg-card px-3.5 text-sm font-semibold text-foreground outline-none hover:bg-surface focus-visible:ring-[3px] focus-visible:ring-ring/50"
            >
                Escribir tasa manual
            </button>
        </section>
    );
}
