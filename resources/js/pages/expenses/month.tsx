import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import CategoryTotals from '@/components/expenses/category-totals';
import { Button } from '@/components/ui/button';
import { formatVeAmount } from '@/lib/money';
import { index, month } from '@/routes/expenses';
import type { MonthSummaryProps } from '@/types/expenses';

const monthFormatter = new Intl.DateTimeFormat('es-VE', {
    month: 'long',
    year: 'numeric',
});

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
                </section>

                {categories.data.length === 0 && (
                    <p
                        data-test="empty-month"
                        className="rounded-xl border border-sidebar-border/70 p-6 text-center text-sm text-muted-foreground dark:border-sidebar-border"
                    >
                        Sin gastos en este mes.
                    </p>
                )}

                <CategoryTotals categories={categories.data} />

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