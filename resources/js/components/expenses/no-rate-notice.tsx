import { Button } from '@/components/ui/button';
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
        <div data-test="no-rate-notice" className="grid gap-2">
            <p className="text-sm font-medium">
                Sin tasa disponible para esta fecha.
            </p>
            {lastKnownRate !== null && (
                <Button
                    type="button"
                    variant="outline"
                    data-test="use-last-known"
                    onClick={onUseLastKnown}
                >
                    Usar última conocida:{' '}
                    {formatVeRate(Number(lastKnownRate.rate))} Bs/$ del{' '}
                    {lastKnownRate.date}
                </Button>
            )}
            <Button
                type="button"
                variant="outline"
                data-test="use-manual-rate"
                onClick={onUseManual}
            >
                Escribir tasa manual
            </Button>
        </div>
    );
}