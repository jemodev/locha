import { Head, Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeftRight,
    CalendarDays,
    ChevronLeft,
    Trash2,
} from 'lucide-react';
import { useState, type FormEvent } from 'react';
import DateRateSheet from '@/components/expenses/date-rate-sheet';
import ExpenseFields from '@/components/expenses/expense-fields';
import NoRateNotice from '@/components/expenses/no-rate-notice';
import { ReceiptDetailsSection } from '@/components/expenses/receipt-details-section';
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

            <div className="flex flex-1 flex-col gap-3.5 px-5 pb-5 lg:mx-auto lg:w-full lg:max-w-xl lg:pt-7">
                <header className="-ml-3 flex items-center gap-2 pt-3.5">
                    <Link
                        href={index()}
                        aria-label="Volver a gastos"
                        className="flex size-11 items-center justify-center rounded-xl"
                    >
                        <ChevronLeft className="size-[22px]" />
                    </Link>
                    <h1 className="font-display text-[22px] font-semibold">
                        Editar gasto
                    </h1>
                </header>

                <section
                    data-test="rate-header"
                    className="grid gap-1 rounded-2xl bg-surface px-4 py-1.5"
                >
                    <div className="flex min-h-14 items-center gap-3 border-b border-hairline">
                        <CalendarDays className="size-5 text-muted-foreground" />
                        <span className="flex-1 text-[15px] font-medium">
                            Fecha
                        </span>
                        <span className="text-[15px] font-semibold">
                            {data.spent_on}
                        </span>
                    </div>
                    <div className="flex min-h-14 items-center gap-3">
                        <ArrowLeftRight className="size-5 text-muted-foreground" />
                        <span className="grid flex-1 gap-0.5">
                            <span className="text-[15px] font-medium">
                                Tasa
                            </span>
                            <span className="text-xs text-muted-foreground">
                                {manualMode
                                    ? 'Manual · lo que te cobraron'
                                    : quote !== null
                                      ? `${quote.date === localToday() ? 'Tasa de hoy' : `Tasa del ${quote.date}`} · ${rateSourceLabels[quote.source] ?? quote.source}`
                                      : 'Sin tasa'}
                            </span>
                        </span>
                        <span className="text-[15px] font-semibold">
                            {manualMode
                                ? data.exchange_rate !== ''
                                    ? data.exchange_rate
                                    : 'sin escribir'
                                : quote !== null
                                  ? `${formatVeRate(Number(quote.rate))} Bs/$`
                                  : ''}
                        </span>
                        <DateRateSheet
                            open={sheetOpen}
                            triggerClassName="size-10 rounded-xl"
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
                    </div>
                    <InputError message={errors.exchange_rate} />
                    <InputError message={errors.spent_on} />
                </section>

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

                <form
                    onSubmit={submit}
                    className="flex flex-1 flex-col gap-3.5"
                >
                    <ExpenseFields
                        compact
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
                        onCategoryChange={(value) =>
                            setData('category_id', value)
                        }
                        onMethodChange={(value) =>
                            setData('payment_method', value)
                        }
                        onNotesChange={(value) => setData('notes', value)}
                    />

                    {(missingRate || missingManualRate) && (
                        <p className="text-sm text-muted-foreground">
                            Elige una tasa para continuar.
                        </p>
                    )}

                    <div className="mt-auto grid gap-2.5">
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
                            className="h-14 rounded-2xl text-[17px] font-semibold"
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
                                    variant="outline"
                                    data-test="delete-expense"
                                    disabled={!online}
                                    className="h-12 rounded-[14px] border-[#e8b4ae] bg-transparent text-[15px] font-semibold text-destructive shadow-none hover:bg-destructive/5 hover:text-destructive"
                                >
                                    <Trash2 />
                                    {!online
                                        ? 'Borrar · Requiere conexión'
                                        : 'Borrar gasto'}
                                </Button>
                            </DialogTrigger>
                            <DialogContent>
                                <DialogHeader>
                                    <DialogTitle>
                                        ¿Borrar este gasto?
                                    </DialogTitle>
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
                                            router.delete(
                                                destroy.url(expense.data.id),
                                                {
                                                    onStart: () =>
                                                        setDeleting(true),
                                                    onFinish: () =>
                                                        setDeleting(false),
                                                },
                                            )
                                        }
                                    >
                                        {deleting
                                            ? 'Borrando…'
                                            : 'Borrar definitivamente'}
                                    </Button>
                                </DialogFooter>
                            </DialogContent>
                        </Dialog>
                    </div>
                </form>

                {expense.data.receipt !== null &&
                    expense.data.receipt !== undefined && (
                        <ReceiptDetailsSection
                            expenseId={expense.data.id}
                            expenseAmount={expense.data.amount}
                            currency={expense.data.currency}
                            receipt={expense.data.receipt}
                            spentOn={expense.data.spent_on}
                            notes={expense.data.notes}
                            online={online}
                        />
                    )}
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
