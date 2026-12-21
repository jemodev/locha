import { categoryColor } from '@/lib/category-colors';
import { formatVeAmount, formatVePercent } from '@/lib/money';
import type { CategoryTotal } from '@/types/expenses';

type Props = {
    categories: CategoryTotal[];
    variant?: 'list' | 'grid';
};

export function ProportionBar({ categories }: { categories: CategoryTotal[] }) {
    if (categories.length === 0) {
        return null;
    }

    return (
        <div
            data-test="proportion-bar"
            aria-hidden="true"
            className="flex h-2.5 w-full gap-0.5 overflow-hidden rounded-full"
        >
            {categories.map((category) => (
                <div
                    key={category.name}
                    style={{
                        flex: `${category.percentage} 1 0`,
                        background: categoryColor(category.name).segment,
                    }}
                    title={`${category.name}: ${formatVePercent(category.percentage)}`}
                />
            ))}
        </div>
    );
}

export default function CategoryTotals({
    categories,
    variant = 'list',
}: Props) {
    if (variant === 'grid') {
        return (
            <div
                data-test="category-totals"
                className="grid grid-cols-[repeat(auto-fit,minmax(140px,1fr))] gap-3"
            >
                {categories.map((category) => {
                    const color = categoryColor(category.name).dot;

                    return (
                        <div
                            key={category.name}
                            data-test="category-total"
                            className="grid gap-2 rounded-xl bg-surface p-3.5"
                        >
                            <span className="flex items-center gap-2 text-sm font-medium text-muted-foreground">
                                <span
                                    className="size-2 shrink-0 rounded-full"
                                    style={{ background: color }}
                                />
                                <span className="truncate">
                                    {category.name}
                                </span>
                            </span>
                            <span className="font-display text-lg font-bold tabular-nums sm:text-xl">
                                $ {formatVeAmount(Number(category.total))}
                            </span>
                            <div className="h-1 overflow-hidden rounded-full bg-hairline">
                                <div
                                    className="h-full rounded-full"
                                    style={{
                                        width: `${Math.min(100, Math.max(0, category.percentage))}%`,
                                        background: color,
                                    }}
                                />
                            </div>
                        </div>
                    );
                })}
            </div>
        );
    }

    return (
        <ul
            data-test="category-totals"
            aria-label="Por renglón"
            className="flex flex-col"
        >
            {categories.map((category) => {
                const color = categoryColor(category.name).dot;

                return (
                    <li
                        key={category.name}
                        data-test="category-total"
                        className="border-b border-hairline py-3.5 sm:py-4"
                    >
                        <div className="grid grid-cols-[auto_minmax(0,1fr)_auto_auto] items-center gap-3 sm:gap-5">
                            <span
                                className="size-3 shrink-0 rounded-full"
                                style={{ background: color }}
                            />
                            <div className="grid min-w-0 gap-1.5">
                                <span className="truncate text-base font-medium">
                                    {category.name}
                                </span>
                                <div
                                    aria-hidden="true"
                                    className="h-1.5 w-full overflow-hidden rounded-full bg-hairline"
                                >
                                    <div
                                        className="h-full rounded-full"
                                        style={{
                                            width: `${Math.min(100, Math.max(0, category.percentage))}%`,
                                            background: color,
                                        }}
                                    />
                                </div>
                            </div>
                            <span className="text-sm text-muted-foreground tabular-nums">
                                {formatVePercent(category.percentage)}
                            </span>
                            <span className="min-w-20 text-right font-display text-base font-bold tabular-nums sm:min-w-28 sm:text-lg">
                                $ {formatVeAmount(Number(category.total))}
                            </span>
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
