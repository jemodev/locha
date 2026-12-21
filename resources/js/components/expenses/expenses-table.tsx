import { formatVeAmount, formatVeRate } from '@/lib/money';
import type { Expense } from '@/types/expenses';

type Props = {
    expenses: Expense[];
};

const head = 'px-2 py-3.5 font-semibold';

export default function ExpensesTable({ expenses }: Props) {
    if (expenses.length === 0) {
        return (
            <p
                data-test="expenses-table-empty"
                className="rounded-xl bg-surface px-4 py-6 text-sm text-muted-foreground"
            >
                Aún no hay gastos registrados este mes. Usa el formulario para
                anotar el primero.
            </p>
        );
    }

    return (
        <div data-test="expenses-table" className="overflow-x-auto">
            <table className="w-full min-w-[640px] border-collapse text-sm">
                <thead>
                    <tr className="border-b border-border/60 text-left text-xs text-muted-foreground">
                        <th className={`${head} pl-2`}>Fecha</th>
                        <th className={head}>Descripción</th>
                        <th className={head}>Renglón</th>
                        <th className={head}>Método</th>
                        <th className={`${head} text-right`}>Bs</th>
                        <th className={`${head} text-right`}>Tasa</th>
                        <th className={`${head} pr-2 text-right`}>USD</th>
                    </tr>
                </thead>
                <tbody>
                    {expenses.map((expense) => (
                        <tr
                            key={expense.id}
                            data-test="expense-table-row"
                            className="locha-transition border-b border-hairline hover:bg-surface/60"
                        >
                            <td className="py-3 pr-2 pl-2 text-muted-foreground tabular-nums">
                                {expense.spent_on}
                            </td>
                            <td className="max-w-56 truncate px-2 py-3 font-medium">
                                {expense.notes ?? '—'}
                            </td>
                            <td className="px-2 py-3">
                                {expense.category.name}
                            </td>
                            <td className="px-2 py-3 text-muted-foreground">
                                {expense.payment_method_label}
                            </td>
                            <td className="px-2 py-3 text-right tabular-nums">
                                {expense.currency === 'VES'
                                    ? formatVeAmount(Number(expense.amount))
                                    : '—'}
                            </td>
                            <td className="px-2 py-3 text-right text-muted-foreground tabular-nums">
                                {expense.currency === 'VES'
                                    ? formatVeRate(
                                          Number(expense.exchange_rate),
                                      )
                                    : '—'}
                            </td>
                            <td className="py-3 pr-2 pl-2 text-right font-display font-semibold tabular-nums">
                                $ {formatVeAmount(Number(expense.amount_usd))}
                            </td>
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
