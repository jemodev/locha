import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight, Download, Pencil } from 'lucide-react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { formatVeAmount, formatVeRate } from '@/lib/money';
import { edit, exportMethod, index } from '@/routes/expenses';
import type { Expense, IndexExpenseProps } from '@/types/expenses';

const monthFormatter = new Intl.DateTimeFormat('es-VE', {
    month: 'long',
    year: 'numeric',
});

const dayFormatter = new Intl.DateTimeFormat('es-VE', {
    weekday: 'long',
    day: 'numeric',
    month: 'long',
});

function asDate(value: string): Date {
    return new Date(`${value}T12:00:00`);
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

export default function Index({
    month,
    prevMonth,
    nextMonth,
    expenses,
    dayRates,
}: IndexExpenseProps) {
    const online = useOnlineStatus();
    const groups = groupByDay(expenses.data);

    return (
        <>
            <Head title="Gastos" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <header className="flex items-center justify-between gap-2">
                    <Button
                        asChild
                        variant="outline"
                        size="icon"
                        aria-label="Mes anterior"
                    >
                        <Link
                            href={index({ query: { month: prevMonth } })}
                            data-test="prev-month"
                        >
                            <ChevronLeft />
                        </Link>
                    </Button>
                    <h1
                        data-test="month-label"
                        className="text-lg font-semibold capitalize"
                    >
                        {monthFormatter.format(asDate(`${month}-01`))}
                    </h1>
                    <Button
                        asChild
                        variant="outline"
                        size="icon"
                        aria-label="Mes siguiente"
                    >
                        <Link
                            href={index({ query: { month: nextMonth } })}
                            data-test="next-month"
                        >
                            <ChevronRight />
                        </Link>
                    </Button>
                </header>

                <div>
                    {online ? (
                        <Button
                            asChild
                            variant="outline"
                            data-test="export-csv"
                            className="w-full sm:w-auto"
                        >
                            <a
                                href={exportMethod.url({ query: { month } })}
                                download
                            >
                                <Download />
                                CSV
                            </a>
                        </Button>
                    ) : (
                        <Button
                            type="button"
                            variant="outline"
                            disabled
                            data-test="export-csv"
                            className="w-full sm:w-auto"
                        >
                            <Download />
                            CSV · Requiere conexión
                        </Button>
                    )}
                </div>

                {groups.length === 0 && (
                    <p
                        data-test="empty-month"
                        className="rounded-xl border border-sidebar-border/70 p-6 text-center text-sm text-muted-foreground dark:border-sidebar-border"
                    >
                        Sin gastos en este mes.
                    </p>
                )}

                {groups.map(([day, dayExpenses]) => (
                    <section key={day} className="grid gap-2">
                        <header className="flex items-baseline justify-between gap-2 border-b border-sidebar-border/70 pb-1 dark:border-sidebar-border">
                            <h2 className="text-sm font-semibold capitalize">
                                {dayFormatter.format(asDate(day))}
                            </h2>
                            <span className="text-xs text-muted-foreground">
                                {dayRates[day] !== undefined
                                    ? `Tasa: ${formatVeRate(Number(dayRates[day].rate))} Bs/$`
                                    : 'Sin tasa'}
                            </span>
                        </header>

                        <ul className="grid gap-2">
                            {dayExpenses.map((expense) => (
                                <li
                                    key={expense.id}
                                    data-test="expense-row"
                                    className="grid gap-1 rounded-xl border border-sidebar-border/70 p-3 dark:border-sidebar-border"
                                >
                                    <div className="flex items-center justify-between gap-2">
                                        <span className="font-medium">
                                            {expense.category.name}
                                        </span>
                                        <span className="font-semibold">
                                            {expense.currency === 'USD' ? '$ ' : 'Bs '}
                                            {formatVeAmount(Number(expense.amount))}
                                        </span>
                                    </div>
                                    <div className="flex items-center justify-between gap-2 text-sm text-muted-foreground">
                                        <span>
                                            {expense.payment_method_label}
                                        </span>
                                        <span>
                                            {formatVeAmount(Number(expense.amount_usd))} $
                                        </span>
                                    </div>
                                    {expense.paid_in_usd && (
                                        <Badge
                                            variant="secondary"
                                            data-test="paid-in-usd"
                                            className="w-fit"
                                        >
                                            PAGADO EN $
                                        </Badge>
                                    )}
                                    {expense.notes !== null && (
                                        <p className="text-sm text-muted-foreground">
                                            {expense.notes}
                                        </p>
                                    )}
                                    {online ? (
                                        <Button
                                            asChild
                                            variant="ghost"
                                            size="sm"
                                            className="w-fit px-0"
                                        >
                                            <Link
                                                href={edit(expense.id)}
                                                data-test="edit-expense"
                                            >
                                                <Pencil />
                                                Editar
                                            </Link>
                                        </Button>
                                    ) : (
                                        <Button
                                            type="button"
                                            variant="ghost"
                                            size="sm"
                                            disabled
                                            data-test="edit-expense"
                                            className="w-fit px-0"
                                        >
                                            <Pencil />
                                            Editar · Requiere conexión
                                        </Button>
                                    )}
                                </li>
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