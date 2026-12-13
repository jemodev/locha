import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import ExportCsvButton from '@/components/expenses/export-csv-button';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { categoryColor } from '@/lib/category-colors';
import { asDate, formatMonthYear } from '@/lib/dates';
import { formatVeAmount, formatVeRate } from '@/lib/money';
import { cn } from '@/lib/utils';
import { edit, index } from '@/routes/expenses';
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
        'flex min-h-11 items-center gap-3 border-b border-hairline px-3.5 py-3 last:border-b-0';
    const content = (
        <>
            <span
                className="size-2.5 shrink-0 rounded-full"
                style={{ background: categoryColor(expense.category.name).dot }}
            />
            <span className="grid min-w-0 flex-1 gap-0.5">
                <span className="truncate text-[15px] font-semibold">
                    {expense.notes ?? expense.category.name}
                </span>
                <span className="text-[13px] text-muted-foreground">
                    {expense.category.name} · {expense.payment_method_label}
                </span>
                {!online && (
                    <span className="text-xs text-muted-foreground">
                        Editar · Requiere conexión
                    </span>
                )}
            </span>
            <span className="grid justify-items-end gap-0.5">
                <span className="font-display text-base font-semibold">
                    $ {formatVeAmount(Number(expense.amount_usd))}
                </span>
                {expense.paid_in_usd ? (
                    <span
                        data-test="paid-in-usd"
                        className="rounded-md bg-warn-soft px-1.5 py-0.5 text-[11px] font-bold text-warn-ink"
                    >
                        PAGADO EN $
                    </span>
                ) : (
                    <span className="text-xs text-muted-foreground">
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
                    className={cn(rowClass, 'hover:bg-secondary/50')}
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
    const arrow =
        'flex size-11 items-center justify-center rounded-[10px]';

    return (
        <>
            <Head title="Gastos" />

            <div className="flex flex-1 flex-col gap-4 px-5 lg:mx-auto lg:w-full lg:max-w-2xl lg:pt-7">
                <header className="grid gap-3.5 pt-5 lg:pt-0">
                    <div className="flex items-center justify-between">
                        <h1 className="font-display text-2xl font-semibold">
                            Gastos
                        </h1>
                        <ExportCsvButton month={month} />
                    </div>
                    <div className="flex items-center justify-between rounded-2xl bg-card p-1.5">
                        <Link
                            href={index({ query: { month: prevMonth } })}
                            data-test="prev-month"
                            aria-label="Mes anterior"
                            className={arrow}
                        >
                            <ChevronLeft className="size-5" />
                        </Link>
                        <div className="grid justify-items-center">
                            <span
                                data-test="month-label"
                                className="text-[13px] font-medium text-muted-foreground"
                            >
                                {formatMonthYear(`${month}-01`)}
                            </span>
                            <span className="font-display text-[22px] font-semibold">
                                $ {formatVeAmount(total)}
                            </span>
                        </div>
                        <Link
                            href={index({ query: { month: nextMonth } })}
                            data-test="next-month"
                            aria-label="Mes siguiente"
                            className={arrow}
                        >
                            <ChevronRight className="size-5" />
                        </Link>
                    </div>
                </header>

                {groups.length === 0 && (
                    <p
                        data-test="empty-month"
                        className="rounded-2xl bg-card p-6 text-center text-sm text-muted-foreground"
                    >
                        Sin gastos en este mes.
                    </p>
                )}

                {groups.map(([day, dayExpenses]) => (
                    <section key={day} className="grid gap-2">
                        <header className="flex items-baseline justify-between gap-2 px-1">
                            <h2 className="text-[13px] font-semibold text-muted-foreground">
                                {dayLabel(day)}
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                {dayRates[day] !== undefined
                                    ? `BCV ${formatVeRate(Number(dayRates[day].rate))}`
                                    : 'Sin tasa'}
                            </span>
                        </header>

                        <ul className="overflow-hidden rounded-2xl bg-card">
                            {dayExpenses.map((expense) => (
                                <ExpenseRow
                                    key={expense.id}
                                    expense={expense}
                                    online={online}
                                />
                            ))}
                        </ul>
                    </section>
                ))}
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
