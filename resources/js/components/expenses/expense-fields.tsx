import { CheckIcon, PencilIcon } from 'lucide-react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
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
    amountFooter?: React.ReactNode;
    recordAppearance?: boolean;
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
    'locha-transition inline-flex items-center gap-2 rounded-full border px-4 text-[15px] outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50';

function chipClass(
    selected: boolean,
    compact: boolean,
    recordAppearance = false,
): string {
    return cn(
        chipBase,
        compact ? 'h-10 px-3.5 text-sm' : 'h-11',
        selected
            ? 'border-ink bg-ink font-semibold text-white'
            : 'border-border bg-card font-medium text-foreground',
        recordAppearance &&
            'h-auto min-h-11 justify-center rounded-lg px-2 py-2.5 text-[13px] leading-tight [overflow-wrap:anywhere] lg:min-h-9 lg:py-2 lg:text-xs',
        recordAppearance &&
            selected &&
            'border-primary bg-brand-soft text-primary',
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
    amountFooter,
    recordAppearance = false,
    compact = false,
    onAmountChange,
    onCurrencyChange,
    onCategoryChange,
    onMethodChange,
    onNotesChange,
}: Props) {
    const fieldIdPrefix = useId();
    const amountErrorId = `${fieldIdPrefix}-amount-error`;
    const categoryHeadingId = `${fieldIdPrefix}-category-heading`;
    const categoryErrorId = `${fieldIdPrefix}-category-error`;
    const methodHeadingId = `${fieldIdPrefix}-method-heading`;
    const methodErrorId = `${fieldIdPrefix}-method-error`;
    const desktopMethodErrorId = `${fieldIdPrefix}-desktop-method-error`;
    const notesErrorId = `${fieldIdPrefix}-notes-error`;
    const symbol = currency === 'USD' ? '$' : 'Bs';

    return (
        <>
            <section
                className={cn(
                    'grid gap-3 rounded-[20px] bg-card p-4 shadow-[0_1px_2px_rgba(20,32,28,0.06)]',
                    desktopDate &&
                        'lg:gap-1.5 lg:p-0 lg:shadow-none lg:[&_[role=group]]:mb-2.5 lg:[&_button]:h-10 lg:[&_button]:text-sm',
                    recordAppearance &&
                        'expense-hero grid-cols-[minmax(0,1fr)_auto] gap-x-3 gap-y-1 rounded-none px-5 py-3 shadow-none lg:gap-y-0 lg:p-5',
                )}
            >
                {recordAppearance && (
                    <h1 className="col-span-2 mb-1 text-[25px] font-bold tracking-tight lg:mb-3 lg:text-2xl">
                        Anotar gasto
                    </h1>
                )}
                <div
                    role="group"
                    aria-label="Moneda"
                    className={cn(
                        'grid grid-cols-2 gap-1 rounded-xl bg-secondary p-1',
                        recordAppearance &&
                            'col-start-2 row-start-2 gap-0 self-center rounded-xl border border-background/80 bg-transparent p-0',
                    )}
                >
                    {currencies.map((item) => (
                        <button
                            key={item.value}
                            type="button"
                            aria-label={item.label}
                            aria-pressed={currency === item.value}
                            onClick={() => onCurrencyChange(item.value)}
                            className={cn(
                                'locha-transition h-11 rounded-[9px] text-[15px] outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50',
                                currency === item.value
                                    ? 'bg-card font-semibold text-foreground shadow-[0_1px_2px_rgba(20,32,28,0.12)]'
                                    : 'font-medium text-muted-foreground',
                                recordAppearance &&
                                    'h-9 rounded-[10px] px-3 font-display text-base lg:h-9 lg:px-3',
                                recordAppearance &&
                                    (currency === item.value
                                        ? 'bg-brand-soft text-primary shadow-none'
                                        : 'text-background hover:bg-white/10'),
                            )}
                        >
                            {recordAppearance
                                ? item.symbol === '$'
                                    ? 'USD'
                                    : item.symbol
                                : item.label}
                        </button>
                    ))}
                </div>

                <Label
                    htmlFor="amount"
                    className={cn(
                        'text-[13px] font-medium text-muted-foreground',
                        recordAppearance && 'sr-only',
                    )}
                >
                    Monto
                </Label>
                <div
                    className={cn(
                        'flex items-baseline gap-2.5 border-b-2 border-primary pb-1.5',
                        desktopDate &&
                            'lg:h-14 lg:items-center lg:rounded-xl lg:border-2 lg:px-3.5 lg:pb-0 lg:focus-within:ring-2 lg:focus-within:ring-ring/30 lg:[&>input]:text-[26px] lg:[&>span]:text-[26px]',
                        recordAppearance &&
                            'col-start-1 row-start-2 min-w-0 gap-1.5 border-0 pb-0 lg:h-12 lg:rounded-none lg:border-0 lg:px-0 lg:[&>input]:text-[38px] lg:[&>span]:text-[30px]',
                    )}
                >
                    <span
                        className={cn(
                            'font-display font-semibold text-muted-foreground',
                            compact ? 'text-[22px]' : 'text-[28px]',
                            recordAppearance &&
                                'text-[clamp(1.35rem,6.5vw,2.5rem)] text-background',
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
                        aria-invalid={errors.amount ? true : undefined}
                        aria-describedby={
                            errors.amount ? amountErrorId : undefined
                        }
                        className={cn(
                            'h-auto min-w-0 flex-1 rounded-none border-0 bg-transparent p-0 font-display font-semibold tabular-nums shadow-none focus-visible:ring-0',
                            compact
                                ? 'text-4xl md:text-4xl'
                                : 'text-[52px] md:text-[52px]',
                            recordAppearance &&
                                'text-[clamp(1.35rem,6.5vw,2.5rem)] text-background placeholder:text-background/70 md:text-[40px]',
                        )}
                        value={amount}
                        onChange={(event) => onAmountChange(event.target.value)}
                    />
                </div>
                <InputError
                    id={amountErrorId}
                    className={
                        recordAppearance
                            ? 'col-span-2 text-destructive-on-ink'
                            : undefined
                    }
                    message={errors.amount}
                />
                <p
                    data-test="usd-equivalent"
                    className={cn(
                        'font-display text-lg font-semibold text-primary tabular-nums',
                        desktopDate && 'lg:text-sm',
                        recordAppearance &&
                            'col-start-1 row-start-3 text-xl text-brand-soft lg:text-lg',
                    )}
                >
                    {estimated !== null
                        ? `≈ $ ${formatVeAmount(estimated)}`
                        : '≈ $ —'}
                </p>
                {amountFooter && (
                    <div className="col-span-2 mt-2 lg:mt-3">
                        {amountFooter}
                    </div>
                )}
            </section>

            <section className={cn('grid gap-2.5', recordAppearance && 'px-5')}>
                <h2
                    id={categoryHeadingId}
                    className={cn(
                        'text-[13px] font-semibold text-muted-foreground',
                        recordAppearance &&
                            'text-lg font-bold text-foreground lg:text-base',
                    )}
                >
                    {recordAppearance ? 'Categoría' : 'Renglón'}
                </h2>
                <div
                    role="group"
                    aria-labelledby={categoryHeadingId}
                    aria-describedby={
                        errors.category_id ? categoryErrorId : undefined
                    }
                    className={cn(
                        'flex flex-wrap gap-2',
                        desktopDate &&
                            'lg:gap-1.5 lg:[&_button]:h-9 lg:[&_button]:px-3 lg:[&_button]:text-[13px] lg:[&_button>span]:hidden',
                        recordAppearance &&
                            'grid grid-cols-3 gap-2 lg:[&_button]:px-2 lg:[&_button]:text-xs',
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
                                className={chipClass(
                                    selected,
                                    compact,
                                    recordAppearance,
                                )}
                            >
                                {!recordAppearance && (
                                    <span
                                        className="size-2 rounded-full"
                                        style={{
                                            background: selected
                                                ? '#FFFFFF'
                                                : categoryColor(category.name)
                                                      .dot,
                                        }}
                                    />
                                )}
                                {category.name}
                                {recordAppearance && selected && (
                                    <CheckIcon
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                )}
                            </button>
                        );
                    })}
                </div>
                <InputError id={categoryErrorId} message={errors.category_id} />
            </section>

            <section
                className={cn(
                    'grid gap-2.5',
                    desktopDate && 'lg:hidden',
                    recordAppearance && 'border-t border-hairline px-5 pt-3',
                )}
            >
                <h2
                    id={methodHeadingId}
                    className={cn(
                        'text-[13px] font-semibold text-muted-foreground',
                        recordAppearance && 'text-lg font-bold text-foreground',
                    )}
                >
                    Método de pago
                </h2>
                <div
                    role="group"
                    aria-labelledby={methodHeadingId}
                    aria-describedby={
                        errors.payment_method ? methodErrorId : undefined
                    }
                    className={
                        recordAppearance
                            ? 'grid grid-cols-6 gap-2'
                            : 'flex flex-wrap gap-2'
                    }
                >
                    {paymentMethods.map((method) => (
                        <button
                            key={method.value}
                            type="button"
                            data-test="payment-method-button"
                            aria-pressed={paymentMethod === method.value}
                            onClick={() => onMethodChange(method.value)}
                            className={cn(
                                chipClass(
                                    paymentMethod === method.value,
                                    compact,
                                    recordAppearance,
                                ),
                                recordAppearance &&
                                    'col-span-2 [&:nth-child(n+4)]:col-span-3',
                            )}
                        >
                            {method.label}
                            {recordAppearance &&
                                paymentMethod === method.value && (
                                    <CheckIcon
                                        className="size-4 shrink-0"
                                        aria-hidden="true"
                                    />
                                )}
                        </button>
                    ))}
                </div>
                <InputError
                    id={methodErrorId}
                    message={errors.payment_method}
                />
            </section>
            {desktopDate && (
                <div
                    className={cn(
                        'hidden grid-cols-2 items-start gap-2.5 lg:grid',
                        recordAppearance && 'px-5',
                    )}
                >
                    <div className="grid min-w-0 gap-1.5">
                        <Label
                            htmlFor="desktop-method"
                            className="text-[13px] font-semibold text-muted-foreground"
                        >
                            Método
                        </Label>
                        <select
                            id="desktop-method"
                            aria-invalid={
                                errors.payment_method ? true : undefined
                            }
                            aria-describedby={
                                errors.payment_method
                                    ? desktopMethodErrorId
                                    : undefined
                            }
                            className="locha-transition h-11 min-w-0 rounded-[10px] border border-border bg-card px-2.5 text-sm outline-none focus-visible:ring-[3px] focus-visible:ring-ring/50 aria-invalid:border-destructive"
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
                        <InputError
                            id={desktopMethodErrorId}
                            message={errors.payment_method}
                        />
                    </div>
                    {desktopDate}
                </div>
            )}

            <div
                className={cn(
                    'grid gap-1.5',
                    recordAppearance && 'relative px-5',
                )}
            >
                <Label
                    htmlFor="notes"
                    className={cn(
                        'text-[13px] font-semibold text-muted-foreground',
                        recordAppearance && 'sr-only',
                    )}
                >
                    {desktopDate && (
                        <span className="hidden lg:inline">Descripción</span>
                    )}
                    <span className={desktopDate ? 'lg:hidden' : undefined}>
                        Nota <span className="font-normal">(opcional)</span>
                    </span>
                </Label>
                {recordAppearance && (
                    <PencilIcon
                        className="pointer-events-none absolute top-3.5 left-9 size-5 text-primary lg:top-3"
                        aria-hidden="true"
                    />
                )}
                <Textarea
                    id="notes"
                    name="notes"
                    rows={1}
                    maxLength={500}
                    aria-invalid={errors.notes ? true : undefined}
                    aria-describedby={errors.notes ? notesErrorId : undefined}
                    placeholder={
                        recordAppearance
                            ? 'Nota opcional'
                            : 'Ej. mercado, gasolina…'
                    }
                    className={cn(
                        'min-h-12 resize-none rounded-xl bg-card px-3.5 py-3 text-base shadow-none',
                        desktopDate &&
                            'lg:min-h-11 lg:rounded-[10px] lg:px-3 lg:py-2.5 lg:text-sm',
                        recordAppearance && 'rounded-lg pl-11 lg:pl-11',
                    )}
                    value={notes}
                    onChange={(event) => onNotesChange(event.target.value)}
                />
                <InputError id={notesErrorId} message={errors.notes} />
            </div>
        </>
    );
}
