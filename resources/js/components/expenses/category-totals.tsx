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
                            className="grid gap-2 rounded-2xl bg-card p-3.5"
                        >
                            <span className="flex items-center gap-2 text-[13px] font-semibold text-muted-foreground">
                                <span
                                    className="size-2 rounded-full"
                                    style={{ background: color }}
                                />
                                {category.name}
                            </span>
                            <span className="font-display text-[22px] font-semibold">
                                $ {formatVeAmount(Number(category.total))}
                            </span>
                            <div className="h-[5px] overflow-hidden rounded-full bg-hairline">
                                <div
                                    className="h-full rounded-full"
                                    style={{
                                        width: `${category.percentage}%`,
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
            className="flex flex-col rounded-[20px] bg-card px-4 py-1.5"
        >
            {categories.map((category) => {
                const color = categoryColor(category.name).dot;

                return (
                    <li
                        key={category.name}
                        data-test="category-total"
                        className="grid gap-2 border-b border-hairline py-3.5 last:border-b-0"
                    >
                        <div className="flex items-center gap-2.5">
                            <span
                                className="size-2.5 rounded-full"
                                style={{ background: color }}
                            />
                            <span className="flex-1 text-[15px] font-semibold">
                                {category.name}
                            </span>
                            <span className="text-[13px] text-muted-foreground">
                                {formatVePercent(category.percentage)}
                            </span>
                            <span className="min-w-[84px] text-right font-display text-[17px] font-semibold">
                                $ {formatVeAmount(Number(category.total))}
                            </span>
                        </div>
                        <div className="h-1.5 overflow-hidden rounded-full bg-hairline">
                            <div
                                className="h-full rounded-full"
                                style={{
                                    width: `${category.percentage}%`,
                                    background: color,
                                }}
                            />
                        </div>
                    </li>
                );
            })}
        </ul>
    );
}
