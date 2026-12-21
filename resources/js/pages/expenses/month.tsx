import { Head, Link } from '@inertiajs/react';
import { BarChart3, Info, Minus, TrendingDown, TrendingUp } from 'lucide-react';
import CategoryTotals, {
    ProportionBar,
} from '@/components/expenses/category-totals';
import DailySpendingChart from '@/components/expenses/daily-spending-chart';
import MonthHeader from '@/components/expenses/month-header';
import { Button } from '@/components/ui/button';
import { asDate, formatMonthYear } from '@/lib/dates';
import { formatVeAmount, formatVePercent } from '@/lib/money';
import { month, record } from '@/routes/expenses';
import type { MonthComparison, MonthSummaryProps } from '@/types/expenses';

const shortDayFormatter = new Intl.DateTimeFormat('es-VE', {
    day: 'numeric',
    month: 'short',
});

function shortDay(value: string): string {
    return shortDayFormatter.format(asDate(value)).replace(/\./g, '');
}

function ComparisonStrip({ comparison }: { comparison: MonthComparison }) {
    const difference = Number(comparison.difference);
    const previousTotal = Number(comparison.previous_total);
    const currentTotal = Number(comparison.current_period_total);
    const bothEmpty = previousTotal === 0 && currentTotal === 0;
    const periodLabel = comparison.is_partial
        ? `${shortDay(comparison.previous_start)} al ${shortDay(comparison.previous_end)}`
        : formatMonthYear(comparison.previous_start);

    if (comparison.is_future) {
        return (
            <section
                data-test="month-comparison"
                className="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-surface px-4 py-3.5 text-sm text-muted-foreground"
            >
                <span className="flex items-center gap-2 font-medium">
                    <Minus className="size-4 shrink-0" aria-hidden="true" />
                    Período futuro: aún sin gastos para comparar.
                </span>
            </section>
        );
    }

    if (bothEmpty) {
        return (
            <section
                data-test="month-comparison"
                className="flex flex-wrap items-center justify-between gap-2 rounded-2xl bg-surface px-4 py-3.5 text-sm text-muted-foreground"
            >
                <span className="flex items-center gap-2 font-medium">
                    <Minus className="size-4 shrink-0" aria-hidden="true" />
                    Sin gastos en este período ni en el anterior ({periodLabel}
                    ).
                </span>
            </section>
        );
    }

    const isUp = difference > 0;
    const isDown = difference < 0;
    const Icon = isUp ? TrendingUp : isDown ? TrendingDown : Minus;
    const toneClass = isUp
        ? 'text-warn-ink'
        : isDown
          ? 'text-primary'
          : 'text-muted-foreground';
    const deltaLabel =
        difference === 0
            ? 'Sin cambios'
            : `${isUp ? '+' : '−'}$ ${formatVeAmount(Math.abs(difference))}`;

    return (
        <section
            data-test="month-comparison"
            className="flex flex-wrap items-center justify-between gap-3 rounded-2xl bg-surface px-4 py-3.5"
        >
            <div className="grid gap-0.5">
                <p className="text-sm font-semibold text-foreground">
                    {comparison.is_partial
                        ? 'Comparación del mes en curso'
                        : 'Comparación con mes anterior'}
                </p>
                <p className="text-sm text-muted-foreground tabular-nums">
                    Anterior ({periodLabel}): $ {formatVeAmount(previousTotal)}
                </p>
            </div>

            <div className="flex flex-wrap items-center gap-2 tabular-nums">
                <span
                    className={`inline-flex items-center gap-1.5 font-display text-base font-bold ${toneClass}`}
                >
                    <Icon className="size-4 shrink-0" aria-hidden="true" />
                    {deltaLabel}
                </span>
                {comparison.percentage_change !== null ? (
                    <span
                        data-test="comparison-percent"
                        className="text-sm font-medium text-muted-foreground"
                    >
                        ({comparison.percentage_change > 0 ? '+' : ''}
                        {formatVePercent(comparison.percentage_change)})
                    </span>
                ) : (
                    <span
                        data-test="comparison-no-base"
                        className="text-sm text-muted-foreground"
                    >
                        Sin base en período anterior
                    </span>
                )}
            </div>
        </section>
    );
}

export default function Month({
    month: currentMonth,
    prevMonth,
    nextMonth,
    total,
    categories,
    comparison,
    dailyTotals,
}: MonthSummaryProps) {
    return (
        <>
            <Head title="Mes" />

            <div className="flex flex-1 flex-col lg:mx-auto lg:w-full lg:max-w-5xl lg:gap-8 lg:px-8 lg:py-8">
                <MonthHeader
                    title="Mes"
                    month={currentMonth}
                    total={Number(total)}
                    previousHref={month({ query: { month: prevMonth } })}
                    nextHref={month({ query: { month: nextMonth } })}
                />

                <div className="grid gap-6 px-5 py-6 sm:px-8 lg:px-0 lg:py-0">
                    <ComparisonStrip comparison={comparison} />

                    {categories.data.length === 0 ? (
                        <div
                            data-test="empty-month"
                            className="flex flex-col items-center gap-3 rounded-2xl bg-surface px-6 py-12 text-center"
                        >
                            <BarChart3
                                className="size-8 text-muted-foreground"
                                aria-hidden="true"
                            />
                            <p className="text-base font-semibold text-foreground">
                                Sin gastos en este mes.
                            </p>
                            <p className="max-w-sm text-sm text-muted-foreground">
                                Cuando anotes gastos verás la evolución diaria y
                                la distribución por categoría.
                            </p>
                            <Button asChild size="sm" className="mt-1">
                                <Link href={record()}>Anotar gasto</Link>
                            </Button>
                        </div>
                    ) : (
                        <>
                            <DailySpendingChart dailyTotals={dailyTotals} />

                            <section
                                className="grid gap-5"
                                aria-labelledby="category-heading"
                            >
                                <h2
                                    id="category-heading"
                                    className="font-display text-lg font-bold sm:text-xl"
                                >
                                    Gastos por categoría
                                </h2>
                                <div className="[&>div]:h-5 [&>div]:rounded-full sm:[&>div]:h-6">
                                    <ProportionBar
                                        categories={categories.data}
                                    />
                                </div>
                                <CategoryTotals categories={categories.data} />
                            </section>
                        </>
                    )}

                    <p className="flex items-start gap-2.5 text-sm leading-relaxed text-muted-foreground">
                        <Info
                            className="mt-0.5 size-4 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            El total usa el valor en dólares guardado con cada
                            gasto, sin recalcular tasas históricas.
                        </span>
                    </p>
                </div>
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
