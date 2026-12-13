import { formatVeAmount, formatVeRate } from '@/lib/money';
import type { Expense } from '@/types/expenses';

type Props = {
    expenses: Expense[];
};

const head = 'px-2 py-3.5 font-semibold';

export default function ExpensesTable({ expenses }: Props) {
    return (
        <div
            data-test="expenses-table"
            className="overflow-x-auto rounded-2xl bg-card"
        >
            <table className="w-full min-w-[640px] border-collapse text-sm">
                <thead>
                    <tr className="text-left text-xs text-muted-foreground">
                        <th className={`${head} pl-4`}>Fecha</th>
                        <th className={head}>Descripción</th>
                        <th className={head}>Renglón</th>
                        <th className={head}>Método</th>
                        <th className={`${head} text-right`}>Bs</th>
                        <th className={`${head} text-right`}>Tasa</th>
                        <th className={`${head} pr-4 text-right`}>USD</th>
                    </tr>
                </thead>
                <tbody>
                    {expenses.map((expense) => (
                        <tr
                            key={expense.id}
                            data-test="expense-table-row"
                            className="border-t border-hairline"
                        >
                            <td className="py-3 pr-2 pl-4 text-muted-foreground">
                                {expense.spent_on}
                            </td>
                            <td className="px-2 py-3 font-semibold">
                                {expense.notes ?? '—'}
                            </td>
                            <td className="px-2 py-3">
                                {expense.category.name}
                            </td>
                            <td className="px-2 py-3">
                                {expense.payment_method_label}
                            </td>
                            <td className="px-2 py-3 text-right">
                                {expense.currency === 'VES'
                                    ? formatVeAmount(Number(expense.amount))
                                    : '—'}
                            </td>
                            <td className="px-2 py-3 text-right text-muted-foreground">
                                {expense.currency === 'VES'
                                    ? formatVeRate(
                                          Number(expense.exchange_rate),
                                      )
                                    : '—'}
                            </td>
                            <td className="py-3 pr-4 pl-2 text-right font-bold">
                                $ {formatVeAmount(Number(expense.amount_usd))}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
