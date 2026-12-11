import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { formatVeAmount, formatVePercent } from '@/lib/money';
import { index, month } from '@/routes/expenses';
import type { MonthSummaryProps } from '@/types/expenses';

const monthFormatter = new Intl.DateTimeFormat('es-VE', {
    month: 'long',
    year: 'numeric',
});

const barColors = [
    'bg-sky-500',
    'bg-amber-500',
    'bg-emerald-500',
    'bg-violet-500',
    'bg-rose-500',
    'bg-cyan-500',
    'bg-lime-600',
    'bg-fuchsia-500',
    'bg-orange-500',
];

function asDate(value: string): Date {
    return new Date(`${value}T12:00:00`);
}

export default function Month({
    month: currentMonth,
    prevMonth,
    nextMonth,
    total,
    categories,
}: MonthSummaryProps) {
    return (
        <>
            <Head title="Mes" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <header className="flex items-center justify-between gap-2">
                    <Button
                        asChild
                        variant="outline"
                        size="icon"
                        aria-label="Mes anterior"
                    >
                        <Link
                            href={month({ query: { month: prevMonth } })}
                            data-test="prev-month"
                        >
                            <ChevronLeft />
                        </Link>
                    </Button>
                    <h1
                        data-test="month-label"
                        className="text-lg font-semibold capitalize"
                    >
                        {monthFormatter.format(asDate(`${currentMonth}-01`))}
                    </h1>
                    <Button
                        asChild
                        variant="outline"
                        size="icon"
                        aria-label="Mes siguiente"
                    >
                        <Link
                            href={month({ query: { month: nextMonth } })}
                            data-test="next-month"
                        >
                            <ChevronRight />
                        </Link>
                    </Button>
                </header>

                <section className="rounded-xl border border-sidebar-border/70 p-4 dark:border-sidebar-border">
                    <p className="text-sm text-muted-foreground">
                        Total del mes
                    </p>
                    <p
                        data-test="month-total"
                        className="text-3xl font-semibold"
                    >
                        {formatVeAmount(Number(total))} $
                    </p>

                    {categories.data.length > 0 && (
                        <div
                            data-test="proportion-bar"
                            className="mt-3 flex h-3 w-full overflow-hidden rounded-full"
                        >
                            {categories.data.map((category, position) => (
                                <div
                                    key={category.name}
                                    className={barColors[position % barColors.length]}
                                    style={{ width: `${category.percentage}%` }}
                                    title={`${category.name}: ${formatVePercent(category.percentage)}`}
                                />
                            ))}
                        </div>
                    )}
                </section>

                {categories.data.length === 0 && (
                    <p
                        data-test="empty-month"
                        className="rounded-xl border border-sidebar-border/70 p-6 text-center text-sm text-muted-foreground dark:border-sidebar-border"
                    >
                        Sin gastos en este mes.
                    </p>
                )}

                <ul className="grid gap-2">
                    {categories.data.map((category, position) => (
                        <li
                            key={category.name}
                            data-test="category-total"
                            className="flex items-center justify-between gap-2 rounded-xl border border-sidebar-border/70 p-3 dark:border-sidebar-border"
                        >
                            <span className="flex items-center gap-2">
                                <span
                                    className={`size-3 rounded-full ${barColors[position % barColors.length]}`}
                                />
                                {category.name}
                            </span>
                            <span className="text-sm text-muted-foreground">
                                {formatVePercent(category.percentage)} ·{' '}
                                <span className="font-semibold text-foreground">
                                    {formatVeAmount(Number(category.total))} $
                                </span>
                            </span>
                        </li>
                    ))}
                </ul>

                <p className="text-xs text-muted-foreground">
                    Los meses pasados no cambian: cada gasto guarda su propia
                    tasa al momento de anotarse.
                </p>

                <Button asChild variant="outline" className="w-full sm:w-auto">
                    <Link href={index({ query: { month: currentMonth } })}>
                        Ver gastos del mes
                    </Link>
                </Button>
            </div>
        </>
    );
}

Month.layout = {
    breadcrumbs: [
        {
            title: 'Mes',
            href: month(),
        },
    ],
};