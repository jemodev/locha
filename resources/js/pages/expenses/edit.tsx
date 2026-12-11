import { Head, router, useForm } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import DateRateSheet from '@/components/expenses/date-rate-sheet';
import ExpenseFields from '@/components/expenses/expense-fields';
import NoRateNotice from '@/components/expenses/no-rate-notice';
import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { estimateUsd, formatVeRate, rateSourceLabels } from '@/lib/money';
import { destroy, index, update } from '@/routes/expenses';
import type { EditExpenseProps, RateQuote } from '@/types/expenses';

function localToday(): string {
    const now = new Date();
    const month = String(now.getMonth() + 1).padStart(2, '0');
    const day = String(now.getDate()).padStart(2, '0');

    return `${now.getFullYear()}-${month}-${day}`;
}

export default function Edit({
    expense,
    categories,
    paymentMethods,
    proposedRate,
}: EditExpenseProps) {
    const [sheetOpen, setSheetOpen] = useState(false);
    const [loadingRate, setLoadingRate] = useState(false);
    const [deleting, setDeleting] = useState(false);
    const online = useOnlineStatus();
    const { data, setData, put, processing, errors } = useForm({
        amount: expense.data.amount,
        currency: expense.data.currency,
        category_id: expense.data.category.id,
        payment_method: expense.data.payment_method,
        spent_on: expense.data.spent_on,
        notes: expense.data.notes ?? '',
        rate_mode: 'auto' as 'auto' | 'manual',
        exchange_rate: '',
    });

    const manualMode = data.rate_mode === 'manual';
    const dateChanged = data.spent_on !== expense.data.spent_on;
    const storedQuote: RateQuote = {
        rate: expense.data.exchange_rate,
        source: expense.data.rate_source,
        date: expense.data.spent_on,
    };
    const quote = manualMode
        ? null
        : dateChanged
          ? (proposedRate?.data ?? null)
          : storedQuote;
    const effectiveRate = manualMode ? data.exchange_rate : (quote?.rate ?? '');
    const estimated = estimateUsd(data.amount, data.currency, effectiveRate);
    const missingRate = !manualMode && quote === null;
    const missingManualRate = manualMode && data.exchange_rate.trim() === '';

    function onDateChange(value: string): void {
        setData('spent_on', value);

        if (value !== expense.data.spent_on) {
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

        put(update.url(expense.data.id), { preserveScroll: true });
    }

    return (
        <>
            <Head title="Editar gasto" />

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
                            lastKnownRate={null}
                            onUseLastKnown={() => setData('rate_mode', 'auto')}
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
                        data-test="update-expense"
                        disabled={
                            !online ||
                            processing ||
                            loadingRate ||
                            missingRate ||
                            missingManualRate
                        }
                        className="h-12 text-base"
                    >
                        {!online
                            ? 'Guardar cambios · Requiere conexión'
                            : processing
                              ? 'Guardando…'
                              : 'Guardar cambios'}
                    </Button>

                    <Dialog>
                        <DialogTrigger asChild>
                            <Button
                                type="button"
                                variant="destructive"
                                data-test="delete-expense"
                                disabled={!online}
                                className="h-12 text-base"
                            >
                                {!online
                                    ? 'Borrar · Requiere conexión'
                                    : 'Borrar'}
                            </Button>
                        </DialogTrigger>
                        <DialogContent>
                            <DialogHeader>
                                <DialogTitle>¿Borrar este gasto?</DialogTitle>
                                <DialogDescription>
                                    Se elimina de forma permanente y deja de
                                    contar en Gastos, Mes y CSV.
                                </DialogDescription>
                            </DialogHeader>
                            <DialogFooter>
                                <DialogClose asChild>
                                    <Button
                                        type="button"
                                        variant="outline"
                                        data-test="cancel-delete"
                                    >
                                        Cancelar
                                    </Button>
                                </DialogClose>
                                <Button
                                    type="button"
                                    variant="destructive"
                                    data-test="confirm-delete"
                                    disabled={deleting}
                                    onClick={() =>
                                        router.delete(destroy.url(expense.data.id), {
                                            onStart: () => setDeleting(true),
                                            onFinish: () => setDeleting(false),
                                        })
                                    }
                                >
                                    {deleting ? 'Borrando…' : 'Borrar definitivamente'}
                                </Button>
                            </DialogFooter>
                        </DialogContent>
                    </Dialog>
                </form>
            </div>
        </>
    );
}

Edit.layout = {
    breadcrumbs: [
        {
            title: 'Editar gasto',
            href: index(),
        },
    ],
};