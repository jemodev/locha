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
import { formatLongDay, formatMonthYear, localToday } from '@/lib/dates';
import {
    estimateUsd,
    formatVeAmount,
    formatVeRate,
    rateSourceLabels,
} from '@/lib/money';
import { uuid } from '@/lib/utils';
import { record, store } from '@/routes/expenses';
import type { RecordExpenseProps } from '@/types/expenses';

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

    const monthTotal = (monthTotals?.data ?? []).reduce(
        (sum, category) => sum + Number(category.total),
        0,
    );
    const pillLabel = manualMode
        ? `Manual ${data.exchange_rate !== '' ? data.exchange_rate : '?'}`
        : quote !== null
          ? `${quote.source === 'bcv' ? 'BCV' : 'Tasa'} ${formatVeRate(Number(quote.rate))}`
          : 'Sin tasa';

    return (
        <>
            <Head title="Anotar" />

            <div
                data-test="record-layout"
                className="grid flex-1 grid-cols-1 gap-5 lg:grid-cols-[minmax(320px,400px)_minmax(0,1fr)] lg:items-start lg:gap-6 lg:px-4 lg:pt-7"
            >
                <div className="flex flex-col gap-5 px-5 lg:gap-4 lg:px-0">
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
                        className="grid gap-2 pt-5 lg:hidden"
                    >
                        <div className="flex items-center justify-between gap-3">
                            <div className="grid gap-0.5">
                                <span className="text-[13px] font-medium text-muted-foreground">
                                    {formatLongDay(data.spent_on)}
                                </span>
                                <h1 className="font-display text-2xl font-semibold">
                                    Anotar gasto
                                </h1>
                            </div>
                            <div className="flex items-center gap-2 rounded-full border border-border bg-card px-3 py-2">
                                <span
                                    className={`size-2 rounded-full ${quote !== null || manualMode ? 'bg-primary' : 'bg-warn'}`}
                                />
                                <span className="text-[13px] font-semibold">
                                    {pillLabel}
                                </span>
                                {(quote !== null || manualMode) && (
                                    <span className="text-xs text-muted-foreground">
                                        Bs/$
                                    </span>
                                )}
                            </div>
                        </div>
                        {quote !== null && (
                            <p className="text-xs text-muted-foreground">
                                {quote.date === localToday()
                                    ? 'Tasa de hoy'
                                    : `Tasa del ${quote.date}`}{' '}
                                ·{' '}
                                {rateSourceLabels[quote.source] ?? quote.source}
                            </p>
                        )}
                        {manualMode && (
                            <p className="text-xs text-muted-foreground">
                                Tasa manual:{' '}
                                <span className="font-semibold text-foreground">
                                    {data.exchange_rate !== ''
                                        ? data.exchange_rate
                                        : 'sin escribir'}
                                </span>
                            </p>
                        )}
                        <InputError message={errors.exchange_rate} />
                        <InputError message={errors.spent_on} />
                    </header>

                    {missingRate && (
                        <NoRateNotice
                            lastKnownRate={
                                isToday ? (lastKnownRate?.data ?? null) : null
                            }
                            onUseLastKnown={() =>
                                setData('rate_mode', 'last_known')
                            }
                            onUseManual={() => {
                                setData('rate_mode', 'manual');
                                setSheetOpen(true);
                            }}
                        />
                    )}

                    <form
                        onSubmit={submit}
                        className="flex flex-1 flex-col gap-5 lg:gap-4 lg:rounded-[20px] lg:bg-card lg:p-[22px] lg:leading-tight"
                    >
                        <h1 className="hidden font-display text-xl font-semibold lg:block">
                            Nuevo gasto
                        </h1>
                        <ExpenseFields
                            desktopDate={
                                <div className="grid min-w-0 gap-1.5">
                                    <span className="text-[13px] font-semibold text-muted-foreground">
                                        Fecha
                                    </span>
                                    <button
                                        type="button"
                                        aria-label="Cambiar fecha o tasa"
                                        onClick={() => setSheetOpen(true)}
                                        className="h-11 rounded-[10px] border border-border px-2.5 text-left text-sm"
                                    >
                                        {isToday ? 'Hoy' : data.spent_on}
                                    </button>
                                </div>
                            }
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
                            onCurrencyChange={(value) =>
                                setData('currency', value)
                            }
                            onCategoryChange={(value) =>
                                setData('category_id', value)
                            }
                            onMethodChange={(value) =>
                                setData('payment_method', value)
                            }
                            onNotesChange={(value) => setData('notes', value)}
                        />

                        <div className="hidden text-sm lg:block lg:empty:hidden">
                            {(!isToday ||
                                manualMode ||
                                data.rate_mode === 'last_known') && (
                                <button
                                    type="button"
                                    className="text-primary underline"
                                    onClick={() => setSheetOpen(true)}
                                >
                                    {pillLabel}
                                </button>
                            )}
                            <InputError message={errors.exchange_rate} />
                            <InputError message={errors.spent_on} />
                        </div>
                        {(missingRate || missingManualRate) && (
                            <p className="text-sm text-muted-foreground">
                                Elige una tasa para continuar.
                            </p>
                        )}

                        <div className="mt-auto flex gap-2.5 max-lg:sticky max-lg:bottom-[calc(4rem+max(env(safe-area-inset-bottom),0.75rem))] max-lg:z-10 max-lg:-mx-5 max-lg:bg-background max-lg:px-5 max-lg:py-2">
                            <DateRateSheet
                                triggerClassName="lg:hidden"
                                open={sheetOpen}
                                onOpenChange={setSheetOpen}
                                spentOn={data.spent_on}
                                maxDate={localToday()}
                                quote={quote}
                                manualMode={manualMode}
                                manualRate={data.exchange_rate}
                                onDateChange={onDateChange}
                                onToggleManual={() =>
                                    setData(
                                        'rate_mode',
                                        manualMode ? 'auto' : 'manual',
                                    )
                                }
                                onManualRateChange={(value) =>
                                    setData('exchange_rate', value)
                                }
                            />
                            <Button
                                type="submit"
                                data-test="save-expense"
                                disabled={
                                    processing ||
                                    loadingRate ||
                                    missingRate ||
                                    missingManualRate
                                }
                                className="h-14 min-w-0 flex-1 rounded-2xl text-[17px] leading-tight font-semibold whitespace-normal motion-safe:active:scale-[0.98] lg:h-12 lg:rounded-xl lg:text-[15px]"
                            >
                                {processing ? (
                                    'Guardando…'
                                ) : loadingRate ? (
                                    'Consultando tasa…'
                                ) : online ? (
                                    <span className="lg:after:content-['_·_Enter']">
                                        Guardar
                                    </span>
                                ) : (
                                    'Guardar en el teléfono'
                                )}
                            </Button>
                        </div>
                    </form>
                </div>

                <div
                    data-test="record-right-column"
                    className="flex flex-col gap-5 px-5 pb-2 lg:px-0"
                >
                    <Deferred
                        data={['monthTotals', 'recentExpenses']}
                        fallback={
                            <div className="grid gap-4">
                                <Skeleton className="h-3 w-full rounded-full" />
                                <Skeleton className="h-24 w-full rounded-2xl" />
                                <Skeleton className="h-40 w-full rounded-2xl" />
                            </div>
                        }
                    >
                        <section className="grid gap-3 lg:gap-5">
                            <div className="flex flex-wrap items-baseline justify-between gap-2">
                                <h2 className="font-display text-xl font-semibold lg:text-[28px]">
                                    {formatMonthYear(localToday())}
                                </h2>
                                <span className="font-display text-xl font-semibold text-primary lg:text-[28px]">
                                    $ {formatVeAmount(monthTotal)}
                                </span>
                            </div>
                            <p className="text-[13px] font-semibold text-muted-foreground lg:sr-only">
                                Totales del mes por renglón
                            </p>
                            <CategoryTotals
                                variant="grid"
                                categories={monthTotals?.data ?? []}
                            />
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
