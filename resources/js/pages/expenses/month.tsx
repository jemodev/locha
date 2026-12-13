import { Head, Link } from "@inertiajs/react";
import { ChevronLeft, ChevronRight } from "lucide-react";
import CategoryTotals, {
    ProportionBar,
} from "@/components/expenses/category-totals";
import ExportCsvButton from "@/components/expenses/export-csv-button";
import { formatMonthYear, localToday } from "@/lib/dates";
import { formatVeAmount } from "@/lib/money";
import { month } from "@/routes/expenses";
import type { MonthSummaryProps } from "@/types/expenses";

const arrow =
    "flex size-11 shrink-0 items-center justify-center rounded-[10px]";

export default function Month({
    month: currentMonth,
    prevMonth,
    nextMonth,
    total,
    categories,
}: MonthSummaryProps) {
    const label = formatMonthYear(`${currentMonth}-01`);
    // The year is only worth its width when it is not the current one.
    const title = label.replace(` ${localToday().slice(0, 4)}`, "");

    return (
        <>
            <Head title="Mes" />

            <div className="flex flex-1 flex-col gap-4 px-5 lg:mx-auto lg:w-full lg:max-w-2xl lg:pt-7">
                <header className="flex flex-wrap items-center gap-1 pt-5 lg:pt-0">
                    <Link
                        href={month({ query: { month: prevMonth } })}
                        data-test="prev-month"
                        aria-label="Mes anterior"
                        className={arrow}
                    >
                        <ChevronLeft className="size-5" />
                    </Link>
                    <h1
                        data-test="month-label"
                        className="font-display text-2xl font-semibold"
                    >
                        {title}
                    </h1>
                    <Link
                        href={month({ query: { month: nextMonth } })}
                        data-test="next-month"
                        aria-label="Mes siguiente"
                        className={arrow}
                    >
                        <ChevronRight className="size-5" />
                    </Link>
                    <div className="ml-auto">
                        <ExportCsvButton month={currentMonth} />
                    </div>
                </header>

                <section className="grid gap-3.5 rounded-[20px] bg-ink p-5 text-white">
                    <span className="text-[13px] font-medium text-[#b9c4bf]">
                        Gastado en el mes
                    </span>
                    <span
                        data-test="month-total"
                        className="font-display text-[44px] leading-none font-semibold"
                    >
                        $ {formatVeAmount(Number(total))}
                    </span>
                    <ProportionBar categories={categories.data} />
                    <span className="text-[13px] text-[#b9c4bf]">
                        Cada gasto a la tasa BCV de su día
                    </span>
                </section>

                {categories.data.length === 0 && (
                    <p
                        data-test="empty-month"
                        className="rounded-2xl bg-card p-6 text-center text-sm text-muted-foreground"
                    >
                        Sin gastos en este mes.
                    </p>
                )}

                {categories.data.length > 0 && (
                    <CategoryTotals categories={categories.data} />
                )}

                <p className="px-1 text-[13px] leading-normal text-muted-foreground">
                    Los meses pasados no cambian aunque suba la tasa: el USD de
                    cada gasto queda guardado al registrarlo.
                </p>
            </div>
        </>
    );
}

Month.layout = {
    breadcrumbs: [
        {
            title: "Mes",
            href: month(),
        },
    ],
};
