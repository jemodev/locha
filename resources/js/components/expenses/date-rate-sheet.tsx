import { CalendarIcon } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
import { formatVeRate, rateSourceLabels } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { RateQuote } from '@/types/expenses';

type Props = {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    spentOn: string;
    maxDate: string;
    quote: RateQuote | null;
    manualMode: boolean;
    manualRate: string;
    onDateChange: (value: string) => void;
    onToggleManual: () => void;
    onManualRateChange: (value: string) => void;
    triggerClassName?: string;
};

export default function DateRateSheet({
    open,
    onOpenChange,
    spentOn,
    maxDate,
    quote,
    manualMode,
    manualRate,
    onDateChange,
    onToggleManual,
    onManualRateChange,
    triggerClassName,
}: Props) {
    return (
        <Sheet open={open} onOpenChange={onOpenChange}>
            <SheetTrigger asChild>
                <Button
                    type="button"
                    variant="outline"
                    data-test="date-rate-trigger"
                    aria-label="Cambiar fecha o tasa"
                    className={cn(
                        'size-14 shrink-0 rounded-2xl bg-card shadow-none',
                        triggerClassName,
                    )}
                >
                    <CalendarIcon className="size-[22px]" />
                </Button>
            </SheetTrigger>
            <SheetContent side="bottom" className="rounded-t-3xl">
                <SheetHeader>
                    <SheetTitle>Fecha y tasa</SheetTitle>
                    <SheetDescription>
                        La tasa propuesta corresponde a la fecha elegida.
                    </SheetDescription>
                </SheetHeader>
                <div className="grid gap-4 px-4 pb-6">
                    <div className="grid gap-2">
                        <Label htmlFor="sheet_spent_on">Fecha del gasto</Label>
                        <Input
                            id="sheet_spent_on"
                            name="sheet_spent_on"
                            type="date"
                            max={maxDate}
                            value={spentOn}
                            onChange={(event) =>
                                onDateChange(event.target.value)
                            }
                        />
                    </div>

                    <p
                        data-test="sheet-proposed-rate"
                        className="text-sm text-muted-foreground"
                    >
                        {quote !== null
                            ? `Tasa del ${quote.date}: ${formatVeRate(Number(quote.rate))} Bs/$ · ${rateSourceLabels[quote.source] ?? quote.source}`
                            : 'Sin tasa para esta fecha.'}
                    </p>

                    <Button
                        type="button"
                        variant={manualMode ? 'default' : 'outline'}
                        data-test="sheet-manual-toggle"
                        aria-pressed={manualMode}
                        onClick={onToggleManual}
                        className="h-11 rounded-xl"
                    >
                        {manualMode
                            ? 'Volver a la tasa automática'
                            : 'Usar tasa manual'}
                    </Button>

                    {manualMode && (
                        <div className="grid gap-2">
                            <Label htmlFor="sheet_exchange_rate">
                                Tasa manual (Bs por $)
                            </Label>
                            <Input
                                id="sheet_exchange_rate"
                                name="sheet_exchange_rate"
                                inputMode="decimal"
                                placeholder="36,5000"
                                value={manualRate}
                                onChange={(event) =>
                                    onManualRateChange(event.target.value)
                                }
                            />
                        </div>
                    )}

                    <SheetClose asChild>
                        <Button
                            type="button"
                            data-test="sheet-close"
                            className="h-12 rounded-2xl text-base"
                        >
                            Listo
                        </Button>
                    </SheetClose>
                </div>
            </SheetContent>
        </Sheet>
    );
}
