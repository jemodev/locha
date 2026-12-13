import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { categoryColor } from '@/lib/category-colors';
import { formatVeAmount } from '@/lib/money';
import { cn } from '@/lib/utils';
import type { Category, PaymentMethodOption } from '@/types/expenses';

type Props = {
    amount: string;
    currency: 'VES' | 'USD';
    categoryId: number | null;
    paymentMethod: string | null;
    notes: string;
    estimated: number | null;
    categories: Category[];
    paymentMethods: PaymentMethodOption[];
    errors: {
        amount?: string;
        category_id?: string;
        payment_method?: string;
        notes?: string;
    };
    desktopDate?: React.ReactNode;
    compact?: boolean;
    onAmountChange: (value: string) => void;
    onCurrencyChange: (value: 'VES' | 'USD') => void;
    onCategoryChange: (value: number) => void;
    onMethodChange: (value: string) => void;
    onNotesChange: (value: string) => void;
};

const currencies = [
    { value: 'VES', label: 'Bolívares', symbol: 'Bs' },
    { value: 'USD', label: 'Dólares', symbol: '$' },
] as const;

const chipBase =
    'inline-flex items-center gap-2 rounded-full border px-4 text-[15px] transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

function chipClass(selected: boolean, compact: boolean): string {
    return cn(
        chipBase,
        compact ? 'h-10 px-3.5 text-sm' : 'h-11',
        selected
            ? 'border-ink bg-ink font-semibold text-white'
            : 'border-border bg-card font-medium text-foreground',
    );
}

export default function ExpenseFields({
    amount,
    currency,
    categoryId,
    paymentMethod,
    notes,
    estimated,
    categories,
    paymentMethods,
    errors,
    desktopDate,
    compact = false,
    onAmountChange,
    onCurrencyChange,
    onCategoryChange,
    onMethodChange,
    onNotesChange,
}: Props) {
    const symbol = currency === 'USD' ? '$' : 'Bs';

    return (
        <>
            <section
                className={cn(
                    'grid gap-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(20,32,28,0.06)]',
                    desktopDate &&
                        'lg:gap-1.5 lg:p-0 lg:shadow-none lg:[&_[role=group]]:mb-2.5 lg:[&_button]:h-10 lg:[&_button]:text-sm',
                )}
            >
                <div
                    role="group"
                    aria-label="Moneda"
                    className="grid grid-cols-2 gap-1 rounded-xl bg-secondary p-1"
                >
                    {currencies.map((item) => (
                        <button
                            key={item.value}
                            type="button"
                            aria-label={item.label}
                            aria-pressed={currency === item.value}
                            onClick={() => onCurrencyChange(item.value)}
                            className={cn(
                                'h-11 rounded-[9px] text-[15px] transition-colors outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                currency === item.value
                                    ? 'bg-card font-semibold text-foreground shadow-[0_1px_2px_rgba(20,32,28,0.12)]'
                                    : 'font-medium text-muted-foreground',
                            )}
                        >
                            {item.label}
                        </button>
                    ))}
                </div>

                <Label
                    htmlFor="amount"
                    className="text-[13px] font-medium text-muted-foreground"
                >
                    Monto
                </Label>
                <div
                    className={cn(
                        'flex items-baseline gap-2.5 border-b-2 border-primary pb-1.5',
                        desktopDate &&
                            'lg:h-14 lg:items-center lg:rounded-xl lg:border-2 lg:px-3.5 lg:pb-0 lg:focus-within:ring-2 lg:focus-within:ring-ring/30 lg:[&>input]:text-[26px] lg:[&>span]:text-[26px]',
                    )}
                >
                    <span
                        className={cn(
                            'font-display font-semibold text-muted-foreground',
                            compact ? 'text-[22px]' : 'text-[28px]',
                        )}
                    >
                        {symbol}
                    </span>
                    <Input
                        id="amount"
                        name="amount"
                        inputMode="decimal"
                        autoComplete="off"
                        placeholder="0,00"
                        className={cn(
                            'h-auto min-w-0 flex-1 rounded-none border-0 bg-transparent p-0 font-display font-semibold shadow-none focus-visible:ring-0',
                            compact
                                ? 'text-4xl md:text-4xl'
                                : 'text-[52px] md:text-[52px]',
                        )}
                        value={amount}
                        onChange={(event) => onAmountChange(event.target.value)}
                    />
                </div>
                <InputError message={errors.amount} />
                <p
                    data-test="usd-equivalent"
                    className={cn(
                        'text-lg font-semibold text-primary',
                        desktopDate && 'lg:text-sm',
                    )}
                >
                    {estimated !== null
                        ? `≈ $ ${formatVeAmount(estimated)}`
                        : '≈ $ —'}
                </p>
            </section>

            <section className="grid gap-2.5">
                <h2 className="text-[13px] font-semibold text-muted-foreground">
                    Renglón
                </h2>
                <div
                    className={cn(
                        'flex flex-wrap gap-2',
                        desktopDate &&
                            'lg:gap-1.5 lg:[&_button]:h-9 lg:[&_button]:px-3 lg:[&_button]:text-[13px] lg:[&_button>span]:hidden',
                    )}
                >
                    {categories.map((category) => {
                        const selected = categoryId === category.id;

                        return (
                            <button
                                key={category.id}
                                type="button"
                                data-test="category-button"
                                aria-pressed={selected}
                                onClick={() => onCategoryChange(category.id)}
                                className={chipClass(selected, compact)}
                            >
                                <span
                                    className="size-2 rounded-full"
                                    style={{
                                        background: selected
                                            ? '#FFFFFF'
                                            : categoryColor(category.name).dot,
                                    }}
                                />
                                {category.name}
                            </button>
                        );
                    })}
                </div>
                <InputError message={errors.category_id} />
            </section>

            <section className={cn('grid gap-2.5', desktopDate && 'lg:hidden')}>
                <h2 className="text-[13px] font-semibold text-muted-foreground">
                    Método de pago
                </h2>
                <div className="flex flex-wrap gap-2">
                    {paymentMethods.map((method) => (
                        <button
                            key={method.value}
                            type="button"
                            data-test="payment-method-button"
                            aria-pressed={paymentMethod === method.value}
                            onClick={() => onMethodChange(method.value)}
                            className={chipClass(
                                paymentMethod === method.value,
                                compact,
                            )}
                        >
                            {method.label}
                        </button>
                    ))}
                </div>
                <InputError message={errors.payment_method} />
            </section>
            {desktopDate && (
                <div className="hidden grid-cols-2 gap-2.5 lg:grid">
                    <div className="grid min-w-0 gap-1.5">
                        <Label
                            htmlFor="desktop-method"
                            className="text-[13px] font-semibold text-muted-foreground"
                        >
                            Método
                        </Label>
                        <select
                            id="desktop-method"
                            className="h-11 min-w-0 rounded-[10px] border border-border bg-card px-2.5 text-sm"
                            value={paymentMethod ?? ''}
                            onChange={(event) =>
                                onMethodChange(event.target.value)
                            }
                        >
                            <option value="" disabled>
                                Seleccionar
                            </option>
                            {paymentMethods.map((method) => (
                                <option key={method.value} value={method.value}>
                                    {method.label}
                                </option>
                            ))}
                        </select>
                        <InputError message={errors.payment_method} />
                    </div>
                    {desktopDate}
                </div>
            )}

            <div className="grid gap-1.5">
                <Label
                    htmlFor="notes"
                    className="text-[13px] font-semibold text-muted-foreground"
                >
                    {desktopDate && (
                        <span className="hidden lg:inline">Descripción</span>
                    )}
                    <span className={desktopDate ? 'lg:hidden' : undefined}>
                        Nota <span className="font-normal">(opcional)</span>
                    </span>
                </Label>
                <Input
                    id="notes"
                    name="notes"
                    maxLength={500}
                    placeholder="Ej. mercado, gasolina…"
                    className={cn(
                        'h-12 rounded-xl bg-card px-3.5 text-base shadow-none',
                        desktopDate &&
                            'lg:h-11 lg:rounded-[10px] lg:px-3 lg:text-sm',
                    )}
                    value={notes}
                    onChange={(event) => onNotesChange(event.target.value)}
                />
                <InputError message={errors.notes} />
            </div>
        </>
    );
}
