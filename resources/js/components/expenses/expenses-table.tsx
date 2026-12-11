import { formatVeAmount, formatVeRate } from '@/lib/money';
import type { Expense } from '@/types/expenses';

type Props = {
    expenses: Expense[];
};

export default function ExpensesTable({ expenses }: Props) {
    return (
        <div
            data-test="expenses-table"
            className="overflow-x-auto rounded-xl border border-sidebar-border/70 dark:border-sidebar-border"
        >
            <table className="w-full text-sm">
                <thead>
                    <tr className="border-b border-sidebar-border/70 text-left text-muted-foreground dark:border-sidebar-border">
                        <th className="p-2 font-medium">Fecha</th>
                        <th className="p-2 font-medium">Renglón</th>
                        <th className="p-2 text-right font-medium">Bs</th>
                        <th className="p-2 text-right font-medium">Tasa</th>
                        <th className="p-2 text-right font-medium">USD</th>
                    </tr>
                </thead>
                <tbody>
                    {expenses.map((expense) => (
                        <tr
                            key={expense.id}
                            data-test="expense-table-row"
                            className="border-b border-sidebar-border/40 last:border-0 dark:border-sidebar-border"
                        >
                            <td className="p-2">{expense.spent_on}</td>
                            <td className="p-2">{expense.category.name}</td>
                            <td className="p-2 text-right">
                                {expense.currency === 'VES'
                                    ? formatVeAmount(Number(expense.amount))
                                    : '—'}
                            </td>
                            <td className="p-2 text-right">
                                {formatVeRate(Number(expense.exchange_rate))}
                            </td>
                            <td className="p-2 text-right font-semibold">
                                {formatVeAmount(Number(expense.amount_usd))}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}