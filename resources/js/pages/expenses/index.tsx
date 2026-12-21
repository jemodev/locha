import { Head, Link } from '@inertiajs/react';
import { ReceiptText } from 'lucide-react';
import MonthHeader from '@/components/expenses/month-header';
import { Button } from '@/components/ui/button';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { categoryColor } from '@/lib/category-colors';
import { asDate } from '@/lib/dates';
import { summarizeDayExpenses } from '@/lib/expense-ledger';
import { formatVeAmount, formatVeRate } from '@/lib/money';
import { cn } from '@/lib/utils';
import { edit, index, record } from '@/routes/expenses';
import type { Expense, IndexExpenseProps } from '@/types/expenses';

const dayFormatter = new Intl.DateTimeFormat('es-VE', {
    weekday: 'short',
    day: 'numeric',
    month: 'short',
});

function dayLabel(day: string): string {
    const label = dayFormatter.format(asDate(day)).replace(/\./g, '');

    return label.charAt(0).toUpperCase() + label.slice(1);
}

function groupByDay(expenses: Expense[]): [string, Expense[]][] {
    const groups = new Map<string, Expense[]>();

    for (const expense of expenses) {
        const day = groups.get(expense.spent_on) ?? [];
        day.push(expense);
        groups.set(expense.spent_on, day);
    }

    return [...groups.entries()];
}

function ExpenseRow({
    expense,
    online,
}: {
    expense: Expense;
    online: boolean;
}) {
    const rowClass =
        'locha-transition flex min-h-18 items-center gap-3 border-b border-hairline py-3.5 sm:gap-4 lg:px-4';
    const content = (
        <>
            <span
                aria-hidden="true"
                className="size-2.5 shrink-0 rounded-full sm:size-3"
                style={{ background: categoryColor(expense.category.name).dot }}
            />
            <span className="grid min-w-0 flex-1 gap-0.5">
                <span className="truncate text-base font-semibold">
                    {expense.notes || expense.category.name}
                </span>
                <span className="text-sm text-muted-foreground">
                    {expense.notes && `${expense.category.name} · `}
                    {expense.payment_method_label}
                    {expense.currency === 'VES' && (
                        <span className="hidden tabular-nums sm:inline">
                            {` · Tasa ${formatVeRate(Number(expense.exchange_rate))}`}
                        </span>
                    )}
                </span>
                {!online && (
                    <span className="text-xs text-muted-foreground">
                        Editar · Requiere conexión
                    </span>
                )}
            </span>
            <span className="grid shrink-0 justify-items-end gap-0.5 tabular-nums">
                <span className="font-display text-lg font-bold">
                    $ {formatVeAmount(Number(expense.amount_usd))}
                </span>
                {expense.paid_in_usd ? (
                    <span
                        data-test="paid-in-usd"
                        className="text-xs font-semibold text-warn-ink"
                    >
                        Pagado en $
                    </span>
                ) : (
                    <span className="text-sm text-muted-foreground">
                        Bs {formatVeAmount(Number(expense.amount))}
                    </span>
                )}
            </span>
        </>
    );

    return (
        <li data-test="expense-row">
            {online ? (
                <Link
                    href={edit(expense.id)}
                    data-test="edit-expense"
                    className={cn(
                        rowClass,
                        'outline-none hover:bg-surface/70 focus-visible:ring-[3px] focus-visible:ring-ring/50',
                    )}
                >
                    {content}
                </Link>
            ) : (
                <div
                    data-test="edit-expense"
                    aria-disabled="true"
                    className={rowClass}
                >
                    {content}
                </div>
            )}
        </li>
    );
}

export default function Index({
    month,
    prevMonth,
    nextMonth,
    expenses,
    dayRates,
}: IndexExpenseProps) {
    const online = useOnlineStatus();
    const groups = groupByDay(expenses.data);
    const total = expenses.data.reduce(
        (sum, expense) => sum + Number(expense.amount_usd),
        0,
    );

    return (
        <>
            <Head title="Gastos" />

            <div className="flex flex-1 flex-col lg:mx-auto lg:w-full lg:max-w-5xl lg:gap-8 lg:px-8 lg:py-8">
                <MonthHeader
                    title="Gastos"
                    month={month}
                    total={total}
                    previousHref={index({ query: { month: prevMonth } })}
                    nextHref={index({ query: { month: nextMonth } })}
                />

                <div className="grid gap-6 px-5 py-6 sm:px-8 lg:px-0 lg:py-0">
                    {groups.length === 0 && (
                        <div
                            data-test="empty-month"
                            className="flex flex-col items-center gap-3 rounded-2xl bg-surface px-6 py-12 text-center"
                        >
                            <ReceiptText
                                className="size-8 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p className="text-base font-semibold text-foreground">
                                Sin gastos en este mes.
                            </p>
                            <p className="max-w-sm text-sm text-muted-foreground">
                                Registra un gasto diario o cambia de mes para
                                revisar movimientos anteriores.
                            </p>
                            <Button asChild size="sm" className="mt-1">
                                <Link href={record()}>Anotar gasto</Link>
                            </Button>
                        </div>
                    )}

                    {groups.map(([day, dayExpenses]) => {
                        const summary = summarizeDayExpenses(dayExpenses);
                        const dayRate = dayRates[day];

                        return (
                            <section key={day} data-test="day-ledger-group">
                                <header className="flex flex-wrap items-baseline justify-between gap-2 border-b border-border/70 bg-surface/80 px-3 py-2.5 lg:rounded-t-xl lg:px-4">
                                    <div className="flex flex-wrap items-baseline gap-x-3 gap-y-0.5">
                                        <h2 className="font-display text-base font-bold">
                                            {dayLabel(day)}
                                        </h2>
                                        <span className="text-sm text-muted-foreground tabular-nums">
                                            {dayRate !== undefined
                                                ? `BCV ${formatVeRate(Number(dayRate.rate))}`
                                                : 'Sin tasa'}
                                            {' · '}
                                            {summary.count === 1
                                                ? '1 movimiento'
                                                : `${summary.count} movimientos`}
                                        </span>
                                    </div>
                                    <div
                                        data-test="day-subtotal"
                                        className="flex flex-wrap items-baseline justify-end gap-x-2 text-right tabular-nums"
                                    >
                                        <span className="font-display text-base font-bold text-primary">
                                            ${' '}
                                            {formatVeAmount(
                                                summary.usdTotalCents / 100,
                                            )}
                                        </span>
                                        {summary.vesTotalCents !== null && (
                                            <span
                                                data-test="day-subtotal-ves"
                                                className="text-sm text-muted-foreground"
                                            >
                                                Bs{' '}
                                                {formatVeAmount(
                                                    summary.vesTotalCents / 100,
                                                )}
                                            </span>
                                        )}
                                    </div>
                                </header>

                                <ul>
                                    {dayExpenses.map((expense) => (
                                        <ExpenseRow
                                            key={expense.id}
                                            expense={expense}
                                            online={online}
                                        />
                                    ))}
                                </ul>
                            </section>
                        );
                    })}
                </div>
            </div>
        </>
    );
}

Index.layout = {
    breadcrumbs: [
        {
            title: 'Gastos',
            href: index(),
        },
    ],
};
