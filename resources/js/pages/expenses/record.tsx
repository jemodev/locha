import { Deferred, Head, router, useForm } from '@inertiajs/react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import CategoryTotals from '@/components/expenses/category-totals';
import DateRateSheet from '@/components/expenses/date-rate-sheet';
import ExpenseFields from '@/components/expenses/expense-fields';
import ExpensesTable from '@/components/expenses/expenses-table';
import NoRateNotice from '@/components/expenses/no-rate-notice';
import OfflineBanner from '@/components/expenses/offline-banner';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useOfflineSync } from '@/hooks/use-offline-sync';
import { estimateUsd, formatVeRate, rateSourceLabels } from '@/lib/money';
import { uuid } from '@/lib/utils';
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
    monthTotals,
    recentExpenses,
}: RecordExpenseProps) {
    const [sheetOpen, setSheetOpen] = useState(false);
    const [loadingRate, setLoadingRate] = useState(false);
    const {
        online,
        items: pendingItems,
        pendingCount,
        syncing,
        deviceLastKnownRate,
        enqueueExpense,
        dismissItem,
        persistLastKnownRate,
        syncNow,
    } = useOfflineSync({
        onSynced: () => {
            router.reload({ only: ['monthTotals', 'recentExpenses'] });
        },
    });
    const {
        data,
        setData,
        post,
        processing,
        errors,
        reset,
        setError,
        clearErrors,
    } = useForm({
        client_uuid: uuid(),
        amount: '',
        currency: 'VES' as 'VES' | 'USD',
        category_id: null as number | null,
        payment_method: null as string | null,
        spent_on: localToday(),
        notes: '',
        rate_mode: 'auto' as 'auto' | 'last_known' | 'manual',
        exchange_rate: '',
    });

    const serverRate = todayRate?.data ?? lastKnownRate?.data ?? null;

    useEffect(() => {
        if (serverRate !== null) {
            void persistLastKnownRate(serverRate);
        }
    }, [serverRate, persistLastKnownRate]);

    const isToday = data.spent_on === localToday();
    const manualMode = data.rate_mode === 'manual';
    const serverQuote = manualMode
        ? null
        : data.rate_mode === 'last_known'
          ? (lastKnownRate?.data ?? null)
          : isToday
            ? (todayRate?.data ?? null)
            : (proposedRate?.data ?? null);
    const quote =
        serverQuote ?? (!manualMode && !online ? deviceLastKnownRate : null);
    const effectiveRate = manualMode ? data.exchange_rate : (quote?.rate ?? '');
    const estimated = estimateUsd(data.amount, data.currency, effectiveRate);
    const missingRate = online && !manualMode && quote === null;
    const missingManualRate = manualMode && data.exchange_rate.trim() === '';

    function onDateChange(value: string): void {
        setData('spent_on', value);

        if (data.rate_mode === 'last_known') {
            setData('rate_mode', 'auto');
        }

        if (online && value !== localToday()) {
            router.reload({
                only: ['proposedRate'],
                data: { date: value },
                onStart: () => setLoadingRate(true),
                onFinish: () => setLoadingRate(false),
            });
        }
    }

    async function enqueueCurrentExpense(): Promise<void> {
        clearErrors();

        if (data.amount.trim() === '') {
            setError('amount', 'Escribe un monto.');
            return;
        }

        if (data.category_id === null) {
            setError('category_id', 'Elige un renglón.');
            return;
        }

        if (data.payment_method === null) {
            setError('payment_method', 'Elige un método de pago.');
            return;
        }

        const category = categories.data.find((c) => c.id === data.category_id);
        const method = paymentMethods.find(
            (m) => m.value === data.payment_method,
        );

        await enqueueExpense({
            client_uuid: data.client_uuid,
            amount: data.amount,
            currency: data.currency,
            category_id: data.category_id,
            category_name: category?.name ?? 'Sin renglón',
            payment_method: data.payment_method,
            payment_method_label: method?.label ?? data.payment_method,
            spent_on: data.spent_on,
            notes: data.notes,
            rate_mode: data.rate_mode === 'manual' ? 'manual' : 'auto',
            exchange_rate:
                data.rate_mode === 'manual' ? data.exchange_rate : '',
            estimated_usd: estimated,
        });

        reset();
        setData('client_uuid', uuid());
        setData('spent_on', localToday());
        toast.success(
            'Gasto guardado sin conexión. Se sincronizará al volver la señal.',
        );
    }

    function submit(event: FormEvent): void {
        event.preventDefault();

        if (!online) {
            void enqueueCurrentExpense();
            return;
        }

        post(store.url(), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setData('client_uuid', uuid());
                setData('spent_on', localToday());
            },
            onNetworkError: () => {
                void enqueueCurrentExpense();
                return false;
            },
        });
    }

    return (
        <>
            <Head title="Anotar" />

            <div
                data-test="record-layout"
                className="grid h-full flex-1 gap-4 p-4 lg:grid-cols-2"
            >
                <div className="flex flex-col gap-4">
                <OfflineBanner
                    online={online}
                    items={pendingItems}
                    pendingCount={pendingCount}
                    syncing={syncing}
                    onDismiss={(clientUuid) => void dismissItem(clientUuid)}
                    onRetrySync={() => void syncNow()}
                />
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
                    <ExpenseFields
                        amount={data.amount}
                        currency={data.currency}
                        categoryId={data.category_id}
                        paymentMethod={data.payment_method}
                        notes={data.notes}
                        estimated={estimated}
                        categories={categories.data}
                        paymentMethods={paymentMethods}
                        errors={errors}
                        onAmountChange={(value) => setData('amount', value)}
                        onCurrencyChange={(value) => setData('currency', value)}
                        onCategoryChange={(value) => setData('category_id', value)}
                        onMethodChange={(value) => setData('payment_method', value)}
                        onNotesChange={(value) => setData('notes', value)}
                    />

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

                <div
                    data-test="record-right-column"
                    className="flex flex-col gap-4"
                >
                    <Deferred
                        data={['monthTotals', 'recentExpenses']}
                        fallback={
                            <div className="grid gap-4">
                                <Skeleton className="h-3 w-full rounded-full" />
                                <Skeleton className="h-24 w-full rounded-xl" />
                                <Skeleton className="h-40 w-full rounded-xl" />
                            </div>
                        }
                    >
                        <section className="grid gap-2 rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                            <p className="text-sm text-muted-foreground">
                                Totales del mes por renglón
                            </p>
                            <CategoryTotals categories={monthTotals?.data ?? []} />
                        </section>
                        <ExpensesTable expenses={recentExpenses?.data ?? []} />
                    </Deferred>
                </div>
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