import { formatLongDay } from '@/lib/dates';
import { formatVeAmount } from '@/lib/money';
import type { DailyExpenseTotal } from '@/types/expenses';

type Props = {
    dailyTotals: DailyExpenseTotal[];
};

const SVG_HEIGHT = 148;
const PLOT_TOP = 16;
const PLOT_BOTTOM = 122;
const PLOT_HEIGHT = PLOT_BOTTOM - PLOT_TOP;

export default function DailySpendingChart({ dailyTotals }: Props) {
    const activeDays = dailyTotals.filter((entry) => Number(entry.total) > 0);
    const maxTotal = dailyTotals.reduce(
        (max, entry) => Math.max(max, Number(entry.total)),
        0,
    );

    if (activeDays.length === 0 || maxTotal <= 0) {
        return null;
    }

    const peakDay = activeDays.reduce((best, entry) =>
        Number(entry.total) > Number(best.total) ? entry : best,
    );

    const barCount = dailyTotals.length;
    const svgWidth = 620;
    const slotWidth = svgWidth / barCount;
    const barWidth = Math.max(8, Math.floor(slotWidth - 4));

    const summaryText = `${activeDays.length} ${activeDays.length === 1 ? 'día con gastos' : 'días con gastos'}. Mayor gasto: ${formatLongDay(peakDay.date)} con $ ${formatVeAmount(Number(peakDay.total))}.`;

    return (
        <figure
            data-test="daily-spending-chart"
            className="grid gap-3 rounded-2xl bg-surface p-4 sm:p-5"
        >
            <div className="flex flex-wrap items-baseline justify-between gap-2">
                <h2 className="font-display text-lg font-bold text-foreground">
                    Evolución diaria
                </h2>
                <span className="text-sm text-muted-foreground tabular-nums">
                    Máximo: $ {formatVeAmount(maxTotal)}
                </span>
            </div>

            <div className="overflow-x-auto">
                <svg
                    role="img"
                    aria-labelledby="daily-chart-title daily-chart-desc"
                    viewBox={`0 0 ${svgWidth} ${SVG_HEIGHT}`}
                    className="h-auto w-full min-w-[320px]"
                >
                    <title id="daily-chart-title">
                        Evolución diaria de gastos en USD
                    </title>
                    <desc id="daily-chart-desc">{summaryText}</desc>

                    <line
                        x1="0"
                        y1={PLOT_TOP}
                        x2={svgWidth}
                        y2={PLOT_TOP}
                        stroke="var(--hairline)"
                        strokeWidth="1"
                        strokeDasharray="3 3"
                    />
                    <line
                        x1="0"
                        y1={PLOT_TOP + PLOT_HEIGHT / 2}
                        x2={svgWidth}
                        y2={PLOT_TOP + PLOT_HEIGHT / 2}
                        stroke="var(--hairline)"
                        strokeWidth="1"
                        strokeDasharray="3 3"
                    />
                    <line
                        x1="0"
                        y1={PLOT_BOTTOM}
                        x2={svgWidth}
                        y2={PLOT_BOTTOM}
                        stroke="var(--border)"
                        strokeWidth="1"
                    />

                    {dailyTotals.map((entry, index) => {
                        const value = Number(entry.total);
                        const x =
                            index * slotWidth + (slotWidth - barWidth) / 2;
                        const barHeight =
                            value > 0
                                ? Math.max(4, (value / maxTotal) * PLOT_HEIGHT)
                                : 2;
                        const y = PLOT_BOTTOM - barHeight;
                        const isPeak = entry.date === peakDay.date;
                        const showLabel =
                            entry.day === 1 ||
                            entry.day === barCount ||
                            (entry.day % 5 === 0 && barCount - entry.day >= 2);

                        return (
                            <g key={entry.date}>
                                <rect
                                    x={x}
                                    y={y}
                                    width={barWidth}
                                    height={barHeight}
                                    rx="2"
                                    fill={
                                        value > 0
                                            ? isPeak
                                                ? 'var(--ink)'
                                                : '#2fa37f'
                                            : 'var(--hairline)'
                                    }
                                    className="locha-transition"
                                >
                                    <title>
                                        {`${formatLongDay(entry.date)}: $ ${formatVeAmount(value)} (${entry.count} ${entry.count === 1 ? 'gasto' : 'gastos'})`}
                                    </title>
                                </rect>
                                {showLabel && (
                                    <text
                                        x={x + barWidth / 2}
                                        y={SVG_HEIGHT - 8}
                                        textAnchor="middle"
                                        fontSize="11"
                                        fill="var(--muted-foreground)"
                                        className="tabular-nums"
                                    >
                                        {entry.day}
                                    </text>
                                )}
                            </g>
                        );
                    })}
                </svg>
            </div>

            <figcaption className="text-sm text-muted-foreground tabular-nums">
                {summaryText}
            </figcaption>

            <details
                data-test="daily-spending-table-details"
                className="border-t border-hairline pt-2"
            >
                <summary className="cursor-pointer py-1 text-sm font-medium text-primary outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50">
                    Ver detalle diario en tabla
                </summary>
                <div className="mt-2 overflow-x-auto">
                    <table className="w-full border-collapse text-sm">
                        <caption className="sr-only">
                            Gastos agrupados por día en USD
                        </caption>
                        <thead>
                            <tr className="border-b border-border/60 text-left text-xs text-muted-foreground">
                                <th
                                    scope="col"
                                    className="py-2 pr-3 font-semibold"
                                >
                                    Día
                                </th>
                                <th
                                    scope="col"
                                    className="px-2 py-2 text-right font-semibold"
                                >
                                    Gastos
                                </th>
                                <th
                                    scope="col"
                                    className="py-2 pl-3 text-right font-semibold"
                                >
                                    Total USD
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            {activeDays.map((entry) => (
                                <tr
                                    key={entry.date}
                                    className="border-b border-hairline"
                                >
                                    <td className="py-2 pr-3">
                                        {formatLongDay(entry.date)}
                                    </td>
                                    <td className="px-2 py-2 text-right text-muted-foreground tabular-nums">
                                        {entry.count}
                                    </td>
                                    <td className="py-2 pl-3 text-right font-medium tabular-nums">
                                        $ {formatVeAmount(Number(entry.total))}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </details>
        </figure>
    );
}
