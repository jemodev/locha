import { Head } from '@inertiajs/react';
import { Info } from 'lucide-react';
import CategoryTotals, {
    ProportionBar,
} from '@/components/expenses/category-totals';
import MonthHeader from '@/components/expenses/month-header';
import { month } from '@/routes/expenses';
import type { MonthSummaryProps } from '@/types/expenses';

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

            <div className="flex flex-1 flex-col lg:mx-auto lg:w-full lg:max-w-5xl lg:gap-8 lg:px-8 lg:py-8">
                <MonthHeader
                    title="Mes"
                    month={currentMonth}
                    total={Number(total)}
                    previousHref={month({ query: { month: prevMonth } })}
                    nextHref={month({ query: { month: nextMonth } })}
                />

                <div className="grid gap-7 px-5 py-6 sm:px-8 lg:px-4 lg:py-0">
                    {categories.data.length === 0 && (
                        <p
                            data-test="empty-month"
                            className="py-12 text-center text-sm text-muted-foreground"
                        >
                            Sin gastos en este mes.
                        </p>
                    )}

                    {categories.data.length > 0 && (
                        <section
                            className="grid gap-6"
                            aria-labelledby="category-heading"
                        >
                            <h2
                                id="category-heading"
                                className="font-display text-[22px] font-bold sm:text-2xl"
                            >
                                Gastos por categoría
                            </h2>
                            <div className="[&>div]:h-7 [&>div]:rounded-lg sm:[&>div]:h-9">
                                <ProportionBar categories={categories.data} />
                            </div>
                            <CategoryTotals categories={categories.data} />
                        </section>
                    )}

                    <p className="flex items-start gap-3 text-sm leading-relaxed text-muted-foreground">
                        <Info
                            className="mt-0.5 size-5 shrink-0"
                            aria-hidden="true"
                        />
                        <span>
                            El total usa el valor en dólares guardado con cada
                            gasto.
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
