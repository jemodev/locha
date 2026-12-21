import { Deferred, Head, router, useForm } from '@inertiajs/react';
import {
    AlertTriangleIcon,
    ChevronRightIcon,
    CloudOffIcon,
} from 'lucide-react';
import { useEffect, useState, type FormEvent } from 'react';
import { toast } from 'sonner';
import CategoryTotals from '@/components/expenses/category-totals';
import DateRateSheet from '@/components/expenses/date-rate-sheet';
import ExpenseFields from '@/components/expenses/expense-fields';
import ExpensesTable from '@/components/expenses/expenses-table';
import NoRateNotice from '@/components/expenses/no-rate-notice';
import OfflineBanner from '@/components/expenses/offline-banner';
import { ReceiptItemsEditor } from '@/components/expenses/receipt-items-editor';
import ScanReceiptButton from '@/components/expenses/scan-receipt-button';
import InputError from '@/components/input-error';
import { Alert, AlertDescription } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Skeleton } from '@/components/ui/skeleton';
import { useOfflineSync } from '@/hooks/use-offline-sync';
import { formatMonthYear, localToday } from '@/lib/dates';
import { extractReceiptMerchant } from '@/lib/expense-ledger';
import {
    estimateUsd,
    formatVeAmount,
    formatVeRate,
    rateSourceLabels,
} from '@/lib/money';
import {
    toEditableReceiptItems,
    toReceiptItemPayloads,
} from '@/lib/receipt-totals';
import { uuid } from '@/lib/utils';
import { record, store } from '@/routes/expenses';
import type {
    EditableReceiptItem,
    RecordExpenseProps,
    ScannedReceipt,
} from '@/types/expenses';

export default function Record({
    canScanReceipts,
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
    const [scanningReceipt, setScanningReceipt] = useState(false);
    const [lowConfidenceWarning, setLowConfidenceWarning] = useState(false);
    const [receiptImageFile, setReceiptImageFile] = useState<File | null>(null);
    const [receiptItems, setReceiptItems] = useState<EditableReceiptItem[]>([]);
    const hasReceiptDraft = receiptImageFile !== null;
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
        transform,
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

    function handleReceiptScanned(
        receipt: ScannedReceipt,
        imageFile: File,
    ): void {
        clearErrors();

        if (receiptImageFile !== null) {
            setData('client_uuid', uuid());
        }

        setData('amount', receipt.amount);
        setData('currency', receipt.currency);
        setData('category_id', receipt.category_id);
        setData('payment_method', receipt.payment_method);
        setData('notes', receipt.notes ?? '');
        onDateChange(receipt.spent_on);
        setLowConfidenceWarning(receipt.low_confidence);
        setReceiptImageFile(imageFile);
        setReceiptItems(toEditableReceiptItems(receipt.items));
    }

    function handleCancelReceiptDraft(): void {
        reset();
        clearErrors();
        setData('client_uuid', uuid());
        setData('spent_on', localToday());
        setReceiptImageFile(null);
        setReceiptItems([]);
        setLowConfidenceWarning(false);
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
        setLowConfidenceWarning(false);
        toast.warning(
            'Gasto guardado en el teléfono (pendiente). Se sincronizará al volver la señal.',
            {
                icon: <CloudOffIcon className="size-4" aria-hidden="true" />,
            },
        );
    }

    function submit(event: FormEvent): void {
        event.preventDefault();

        if (!online) {
            if (hasReceiptDraft) {
                toast.error(
                    'Necesitas conexión para guardar una factura con foto.',
                );
                return;
            }

            void enqueueCurrentExpense();
            return;
        }

        if (hasReceiptDraft) {
            transform((formData) => ({
                ...formData,
                receipt_image: receiptImageFile,
                receipt_items: toReceiptItemPayloads(receiptItems),
            }));
        } else {
            transform((formData) => formData);
        }

        post(store.url(), {
            forceFormData: hasReceiptDraft,
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setData('client_uuid', uuid());
                setData('spent_on', localToday());
                setReceiptImageFile(null);
                setReceiptItems([]);
                setLowConfidenceWarning(false);
            },
            onNetworkError: () => {
                if (hasReceiptDraft) {
                    toast.error(
                        'No pudimos guardar el gasto con factura. Revisa tu conexión e inténtalo de nuevo.',
                    );
                    return false;
                }

                void enqueueCurrentExpense();
                return false;
            },
        });
    }

    const monthTotal = (monthTotals?.data ?? []).reduce(
        (sum, category) => sum + Number(category.total),
        0,
    );
    const rateLabel = manualMode
        ? data.exchange_rate
            ? `Tasa manual: ${data.exchange_rate} Bs/$`
            : 'Tasa manual: sin escribir'
        : quote
          ? `${quote.date === localToday() ? 'Tasa' : 'Tasa del ' + quote.date + ' ·'} ${rateSourceLabels[quote.source] ?? quote.source} ${formatVeRate(Number(quote.rate))} Bs/$`
          : 'Sin tasa disponible';

    return (
        <>
            <Head title="Anotar gasto" />

            <div
                data-test="record-layout"
                className="grid flex-1 grid-cols-1 gap-5 lg:grid-cols-[minmax(360px,440px)_minmax(0,1fr)] lg:items-start lg:gap-6 lg:px-4 lg:pt-7"
            >
                <div className="flex flex-col gap-5 p-5 lg:gap-4 lg:p-0">
                    <OfflineBanner
                        online={online}
                        items={pendingItems}
                        pendingCount={pendingCount}
                        syncing={syncing}
                        onDismiss={(clientUuid) => void dismissItem(clientUuid)}
                        onRetrySync={() => void syncNow()}
                    />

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

                    {canScanReceipts && (
                        <>
                            <ScanReceiptButton
                                onScanned={handleReceiptScanned}
                                onBusyChange={setScanningReceipt}
                                disabled={processing}
                            />

                            {lowConfidenceWarning && (
                                <Alert data-test="low-confidence-alert">
                                    <AlertTriangleIcon />
                                    <AlertDescription>
                                        Revisa los datos con cuidado
                                    </AlertDescription>
                                </Alert>
                            )}
                        </>
                    )}

                    <form
                        onSubmit={submit}
                        className="-mx-5 flex flex-1 flex-col gap-3 bg-card pb-2 lg:mx-0 lg:gap-4 lg:overflow-hidden lg:rounded-2xl lg:pb-5 lg:leading-tight"
                    >
                        <ExpenseFields
                            recordAppearance
                            amountFooter={
                                <div
                                    data-test="rate-header"
                                    className="grid gap-1"
                                >
                                    <div className="flex items-center gap-2 rounded-xl border border-background/70 px-2 py-1">
                                        <DateRateSheet
                                            triggerClassName="size-9 rounded-lg border-0 bg-transparent text-background hover:bg-background/10 hover:text-background"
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
                                                    manualMode
                                                        ? 'auto'
                                                        : 'manual',
                                                )
                                            }
                                            onManualRateChange={(value) =>
                                                setData('exchange_rate', value)
                                            }
                                        />
                                        <button
                                            type="button"
                                            onClick={() => setSheetOpen(true)}
                                            className="flex min-h-9 min-w-0 flex-1 items-center justify-between gap-2 text-left text-[13px] outline-none focus-visible:ring-2 focus-visible:ring-background"
                                        >
                                            <span>
                                                {isToday
                                                    ? 'Hoy'
                                                    : data.spent_on}{' '}
                                                · {rateLabel}
                                            </span>
                                            <ChevronRightIcon
                                                className="size-5 shrink-0"
                                                aria-hidden="true"
                                            />
                                        </button>
                                    </div>
                                    <InputError
                                        className="text-destructive-on-ink"
                                        message={errors.exchange_rate}
                                    />
                                    <InputError
                                        className="text-destructive-on-ink"
                                        message={errors.spent_on}
                                    />
                                </div>
                            }
                            desktopDate={
                                <div className="grid min-w-0 gap-1.5">
                                    <span className="text-[13px] font-semibold text-muted-foreground">
                                        Fecha
                                    </span>
                                    <button
                                        type="button"
                                        aria-label="Cambiar fecha o tasa"
                                        onClick={() => setSheetOpen(true)}
                                        className="locha-transition h-11 rounded-[10px] border border-border bg-card px-2.5 text-left text-sm tabular-nums outline-none hover:bg-surface focus-visible:ring-[3px] focus-visible:ring-ring/50"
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

                        {hasReceiptDraft && (
                            <div className="flex flex-col gap-3 border-t border-hairline px-5 pt-4">
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-xs font-medium text-muted-foreground">
                                        Comprobante listo para guardar
                                    </span>
                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="sm"
                                        disabled={processing}
                                        onClick={handleCancelReceiptDraft}
                                        data-test="cancel-receipt-draft"
                                    >
                                        Descartar factura
                                    </Button>
                                </div>
                                <InputError
                                    message={
                                        (
                                            errors as Record<
                                                string,
                                                string | undefined
                                            >
                                        ).receipt_image
                                    }
                                />
                                <ReceiptItemsEditor
                                    items={receiptItems}
                                    currency={data.currency}
                                    expenseAmount={data.amount}
                                    merchant={extractReceiptMerchant(
                                        data.notes,
                                    )}
                                    receiptDate={data.spent_on}
                                    errors={
                                        errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    }
                                    errorPrefix="receipt_items"
                                    disabled={processing}
                                    onChange={setReceiptItems}
                                />
                            </div>
                        )}

                        {(missingRate || missingManualRate) && (
                            <p className="px-5 text-sm text-muted-foreground">
                                Elige una tasa para continuar.
                            </p>
                        )}

                        <div className="mt-auto flex gap-2.5 px-5 max-lg:sticky max-lg:bottom-[calc(4rem+max(env(safe-area-inset-bottom),0.75rem))] max-lg:z-10 max-lg:bg-background max-lg:py-1">
                            <Button
                                type="submit"
                                data-test="save-expense"
                                disabled={
                                    processing ||
                                    scanningReceipt ||
                                    loadingRate ||
                                    missingRate ||
                                    missingManualRate ||
                                    (!online && hasReceiptDraft)
                                }
                                className="locha-transition h-12 min-w-0 flex-1 rounded-xl bg-primary text-lg leading-tight font-bold whitespace-normal text-primary-foreground motion-safe:active:scale-[0.98] lg:h-12 lg:text-base"
                            >
                                {processing ? (
                                    'Guardando…'
                                ) : loadingRate ? (
                                    'Consultando tasa…'
                                ) : online ? (
                                    <span className="lg:after:content-['_·_Enter']">
                                        Guardar gasto
                                    </span>
                                ) : hasReceiptDraft ? (
                                    'Guardar gasto · Requiere conexión'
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
                            <p className="text-[13px] font-semibold text-muted-foreground">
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
