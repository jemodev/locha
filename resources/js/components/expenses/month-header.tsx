import { Link } from '@inertiajs/react';
import type { InertiaLinkProps } from '@inertiajs/react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import ExportCsvButton from '@/components/expenses/export-csv-button';
import { formatMonthYear } from '@/lib/dates';
import { formatVeAmount } from '@/lib/money';

type Props = {
    title: string;
    month: string;
    total: number;
    previousHref: InertiaLinkProps['href'];
    nextHref: InertiaLinkProps['href'];
};

const arrow =
    'flex size-11 shrink-0 items-center justify-center rounded-lg transition-colors hover:bg-white/10 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-current';

export default function MonthHeader({
    title,
    month,
    total,
    previousHref,
    nextHref,
}: Props) {
    return (
        <header className="expense-hero px-5 pt-5 pb-7 sm:px-8 lg:rounded-2xl lg:px-10 lg:py-9">
            <div className="grid gap-5 lg:grid-cols-2 lg:gap-x-12 lg:gap-y-6">
                <div className="flex min-w-0 items-center justify-between gap-3 lg:col-span-2">
                    <h1 className="font-display text-[32px] leading-tight font-bold sm:text-4xl">
                        {title}
                    </h1>
                    <ExportCsvButton month={month} />
                </div>
                <p
                    data-test="month-total"
                    className="min-w-0 font-display text-[clamp(2.5rem,12vw,3.5rem)] leading-none font-bold tracking-tight [overflow-wrap:anywhere] tabular-nums lg:text-6xl"
                >
                    $ {formatVeAmount(total)}
                </p>
                <nav
                    aria-label="Seleccionar mes"
                    className="mt-3 flex min-w-0 items-center justify-between gap-1 rounded-xl border border-current/70 px-1 py-0.5 lg:mt-0 lg:self-end"
                >
                    <Link
                        href={previousHref}
                        data-test="prev-month"
                        aria-label="Mes anterior"
                        className={arrow}
                    >
                        <ChevronLeft className="size-6" />
                    </Link>
                    <span
                        data-test="month-label"
                        className="text-center text-base font-semibold sm:text-lg"
                    >
                        {formatMonthYear(`${month}-01`)}
                    </span>
                    <Link
                        href={nextHref}
                        data-test="next-month"
                        aria-label="Mes siguiente"
                        className={arrow}
                    >
                        <ChevronRight className="size-6" />
                    </Link>
                </nav>
            </div>
        </header>
    );
}
