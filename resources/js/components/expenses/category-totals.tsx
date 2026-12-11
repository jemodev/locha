import { formatVeAmount, formatVePercent } from '@/lib/money';
import type { CategoryTotal } from '@/types/expenses';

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

type Props = {
    categories: CategoryTotal[];
};

export default function CategoryTotals({ categories }: Props) {
    return (
        <div data-test="category-totals" className="grid gap-2">
            {categories.length > 0 && (
                <div
                    data-test="proportion-bar"
                    className="flex h-3 w-full overflow-hidden rounded-full"
                >
                    {categories.map((category, position) => (
                        <div
                            key={category.name}
                            className={barColors[position % barColors.length]}
                            style={{ width: `${category.percentage}%` }}
                            title={`${category.name}: ${formatVePercent(category.percentage)}`}
                        />
                    ))}
                </div>
            )}

            <ul className="grid gap-2">
                {categories.map((category, position) => (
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
        </div>
    );
}