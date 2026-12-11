import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import DateRateSheet from '@/components/expenses/date-rate-sheet';
import NoRateNotice from '@/components/expenses/no-rate-notice';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import {
    estimateUsd,
    formatVeAmount,
    formatVeRate,
    rateSourceLabels,
} from '@/lib/money';
import { record, store } from '@/routes/expenses';
import type { RecordExpenseProps } from '@/types/expenses';

function localToday(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

export default function Record({
    categories,
    paymentMethods,
    todayRate,
    lastKnownRate,
    proposedRate,
}: RecordExpenseProps) {
    const [sheetOpen, setSheetOpen] = useState(false);
    const [loadingRate, setLoadingRate] = useState(false);
    const { data, setData, post, processing, errors, reset } = useForm({
        client_uuid: crypto.randomUUID(),
        amount: '',
        currency: 'VES' as 'VES' | 'USD',
        category_id: null as number | null,
        payment_method: null as string | null,
        spent_on: localToday(),
        notes: '',
        rate_mode: 'auto' as 'auto' | 'last_known' | 'manual',
        exchange_rate: '',
    });

    const isToday = data.spent_on === localToday();
    const manualMode = data.rate_mode === 'manual';
    const quote = manualMode
        ? null
        : data.rate_mode === 'last_known'
          ? (lastKnownRate?.data ?? null)
          : isToday
            ? (todayRate?.data ?? null)
            : (proposedRate?.data ?? null);
    const effectiveRate = manualMode ? data.exchange_rate : (quote?.rate ?? '');
    const estimated = estimateUsd(data.amount, data.currency, effectiveRate);
    const missingRate = !manualMode && quote === null;
    const missingManualRate = manualMode && data.exchange_rate.trim() === '';

    function onDateChange(value: string): void {
        setData('spent_on', value);

        if (data.rate_mode === 'last_known') {
            setData('rate_mode', 'auto');
        }

        if (value !== localToday()) {
            router.reload({
                only: ['proposedRate'],
                data: { date: value },
                onStart: () => setLoadingRate(true),
                onFinish: () => setLoadingRate(false),
            });
        }
    }

    function submit(event: FormEvent): void {
        event.preventDefault();

        post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setData('client_uuid', crypto.randomUUID());
                setData('spent_on', localToday());
            },
        });
    }

    return (
        <>
            <Head title="Anotar" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <header
                    data-test="rate-header"
                    className="grid gap-2 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border"
                >
                    <div className="flex items-start justify-between gap-2">
                        <div className="grid gap-1">
                            {quote !== null && (
                                <p className="text-sm text-muted-foreground">
                                    {quote.date === localToday()
                                        ? 'Tasa de hoy'
                                        : `Tasa del ${quote.date}`}
                                    :{' '}
                                    <span className="text-base font-semibold text-foreground">
                                        {formatVeRate(Number(quote.rate))} Bs/$
                                    </span>{' '}
                                    · {rateSourceLabels[quote.source] ?? quote.source}
                                </p>
                            )}
                            {manualMode && (
                                <p className="text-sm text-muted-foreground">
                                    Tasa manual:{' '}
                                    <span className="font-semibold text-foreground">
                                        {data.exchange_rate !== ''
                                            ? data.exchange_rate
                                            : 'sin escribir'}
                                    </span>
                                </p>
                            )}
                            <p className="text-sm text-muted-foreground">
                                Fecha: {data.spent_on}
                            </p>
                            <InputError message={errors.exchange_rate} />
                            <InputError message={errors.spent_on} />
                        </div>
                        <DateRateSheet
                            open={sheetOpen}
                            onOpenChange={setSheetOpen}
                            spentOn={data.spent_on}
                            maxDate={localToday()}
                            quote={quote}
                            manualMode={manualMode}
                            manualRate={data.exchange_rate}
                            onDateChange={onDateChange}
                            onToggleManual={() =>
                                setData('rate_mode', manualMode ? 'auto' : 'manual')
                            }
                            onManualRateChange={(value) =>
                                setData('exchange_rate', value)
                            }
                        />
                    </div>

                    {missingRate && (
                        <NoRateNotice
                            lastKnownRate={isToday ? (lastKnownRate?.data ?? null) : null}
                            onUseLastKnown={() => setData('rate_mode', 'last_known')}
                            onUseManual={() => {
                                setData('rate_mode', 'manual');
                                setSheetOpen(true);
                            }}
                        />
                    )}
                </header>

                <form onSubmit={submit} className="flex flex-1 flex-col gap-4">
                    <div className="grid gap-2">
                        <div className="flex items-center justify-between gap-2">
                            <Label htmlFor="amount" className="sr-only">
                                Monto
                            </Label>
                            <ToggleGroup
                                type="single"
                                variant="outline"
                                value={data.currency}
                                onValueChange={(value) => {
                                    if (value === 'VES' || value === 'USD') {
                                        setData('currency', value);
                                    }
                                }}
                            >
                                <ToggleGroupItem
                                    value="VES"
                                    aria-label="Bolívares"
                                >
                                    Bs
                                </ToggleGroupItem>
                                <ToggleGroupItem value="USD" aria-label="Dólares">
                                    $
                                </ToggleGroupItem>
                            </ToggleGroup>
                        </div>
                        <Input
                            id="amount"
                            name="amount"
                            inputMode="decimal"
                            autoComplete="off"
                            placeholder="0,00"
                            className="h-16 text-3xl font-semibold"
                            value={data.amount}
                            onChange={(event) =>
                                setData('amount', event.target.value)
                            }
                        />
                        <InputError message={errors.amount} />
                        <p
                            data-test="usd-equivalent"
                            className="text-sm text-muted-foreground"
                        >
                            {estimated !== null
                                ? `≈ ${formatVeAmount(estimated)} $`
                                : 'Equivalente en $'}
                        </p>
                    </div>

                    <div className="grid gap-2">
                        <Label>Renglón</Label>
                        <div className="grid grid-cols-3 gap-2">
                            {categories.data.map((category) => (
                                <Button
                                    key={category.id}
                                    type="button"
                                    data-test="category-button"
                                    variant={
                                        data.category_id === category.id
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={
                                        data.category_id === category.id
                                    }
                                    onClick={() =>
                                        setData('category_id', category.id)
                                    }
                                >
                                    {category.name}
                                </Button>
                            ))}
                        </div>
                        <InputError message={errors.category_id} />
                    </div>

                    <div className="grid gap-2">
                        <Label>Método de pago</Label>
                        <div className="flex flex-wrap gap-2">
                            {paymentMethods.map((method) => (
                                <Button
                                    key={method.value}
                                    type="button"
                                    data-test="payment-method-button"
                                    variant={
                                        data.payment_method === method.value
                                            ? 'default'
                                            : 'outline'
                                    }
                                    aria-pressed={
                                        data.payment_method === method.value
                                    }
                                    onClick={() =>
                                        setData('payment_method', method.value)
                                    }
                                >
                                    {method.label}
                                </Button>
                            ))}
                        </div>
                        <InputError message={errors.payment_method} />
                    </div>

                    <div className="grid gap-2">
                        <Label htmlFor="notes">Nota (opcional)</Label>
                        <Input
                            id="notes"
                            name="notes"
                            maxLength={500}
                            value={data.notes}
                            onChange={(event) =>
                                setData('notes', event.target.value)
                            }
                        />
                        <InputError message={errors.notes} />
                    </div>

                    {(missingRate || missingManualRate) && (
                        <p className="text-sm text-muted-foreground">
                            Elige una tasa para continuar.
                        </p>
                    )}

                    <Button
                        type="submit"
                        data-test="save-expense"
                        disabled={processing || loadingRate || missingRate || missingManualRate}
                        className="h-12 text-base"
                    >
                        {processing ? 'Guardando…' : 'Guardar'}
                    </Button>
                </form>
            </div>
        </>
    );
}

Record.layout = {
    breadcrumbs: [
        {
            title: 'Anotar',
            href: record(),
        },
    ],
};