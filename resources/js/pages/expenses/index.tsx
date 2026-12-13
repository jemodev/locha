import { Head, Link } from '@inertiajs/react';
import MonthHeader from '@/components/expenses/month-header';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { categoryColor } from '@/lib/category-colors';
import { asDate } from '@/lib/dates';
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
        'flex min-h-20 items-center gap-3 border-b border-hairline py-4 transition-colors sm:gap-4 lg:px-4';
    const content = (
        <>
            <span
                className="size-3 shrink-0 rounded-full sm:size-3.5"
                style={{ background: categoryColor(expense.category.name).dot }}
            />
            <span className="grid min-w-0 flex-1 gap-0.5">
                <span className="truncate text-base font-semibold sm:text-lg">
                    {expense.notes || expense.category.name}
                </span>
                <span className="text-[13px] text-muted-foreground">
                    {expense.notes && `${expense.category.name} · `}
                    {expense.payment_method_label}
                </span>
                {!online && (
                    <span className="text-xs text-muted-foreground">
                        Editar · Requiere conexión
                    </span>
                )}
            </span>
            <span className="grid shrink-0 justify-items-end gap-0.5 tabular-nums">
                <span className="font-display text-lg font-bold sm:text-xl">
                    $ {formatVeAmount(Number(expense.amount_usd))}
                </span>
                {expense.paid_in_usd ? (
                    <span
                        data-test="paid-in-usd"
                        className="text-[11px] font-bold text-warn-ink"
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
                    className={cn(
                        rowClass,
                        'hover:bg-secondary/50 focus-visible:outline-2 focus-visible:outline-primary',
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

                <div className="grid gap-7 px-5 py-6 sm:px-8 lg:px-0 lg:py-0">
                    {groups.length === 0 && (
                        <p
                            data-test="empty-month"
                            className="py-12 text-center text-sm text-muted-foreground"
                        >
                            Sin gastos en este mes.
                        </p>
                    )}

                    {groups.map(([day, dayExpenses]) => (
                        <section key={day}>
                            <header className="flex flex-wrap items-baseline justify-between gap-2 border-b border-hairline pb-3 lg:px-4">
                                <h2 className="text-base font-bold sm:text-lg">
                                    {dayLabel(day)}
                                </h2>
                                <span className="text-sm font-semibold tabular-nums sm:text-base">
                                    {dayRates[day] !== undefined
                                        ? `BCV ${formatVeRate(Number(dayRates[day].rate))}`
                                        : 'Sin tasa'}
                                </span>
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
                    ))}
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
