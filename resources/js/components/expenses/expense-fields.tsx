import InputError from '@/components/input-error';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { ToggleGroup, ToggleGroupItem } from '@/components/ui/toggle-group';
import { formatVeAmount } from '@/lib/money';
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
    onAmountChange: (value: string) => void;
    onCurrencyChange: (value: 'VES' | 'USD') => void;
    onCategoryChange: (value: number) => void;
    onMethodChange: (value: string) => void;
    onNotesChange: (value: string) => void;
};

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
    onAmountChange,
    onCurrencyChange,
    onCategoryChange,
    onMethodChange,
    onNotesChange,
}: Props) {
    return (
        <>
            <div className="grid gap-2">
                <div className="flex items-center justify-between gap-2">
                    <Label htmlFor="amount" className="sr-only">
                        Monto
                    </Label>
                    <ToggleGroup
                        type="single"
                        variant="outline"
                        value={currency}
                        onValueChange={(value) => {
                            if (value === 'VES' || value === 'USD') {
                                onCurrencyChange(value);
                            }
                        }}
                    >
                        <ToggleGroupItem value="VES" aria-label="Bolívares">
                            Bs
                        </ToggleGroupItem>
                        <ToggleGroupItem value="USD" aria-label="Dólares">
                            $
                        </ToggleGroupItem>
                    </ToggleGroup>
                </div>
                <Input
                    id="amount"
                    name="amount"
                    inputMode="decimal"
                    autoComplete="off"
                    placeholder="0,00"
                    className="h-16 text-3xl font-semibold"
                    value={amount}
                    onChange={(event) => onAmountChange(event.target.value)}
                />
                <InputError message={errors.amount} />
                <p
                    data-test="usd-equivalent"
                    className="text-sm text-muted-foreground"
                >
                    {estimated !== null
                        ? `≈ ${formatVeAmount(estimated)} $`
                        : 'Equivalente en $'}
                </p>
            </div>

            <div className="grid gap-2">
                <Label>Renglón</Label>
                <div className="grid grid-cols-3 gap-2">
                    {categories.map((category) => (
                        <Button
                            key={category.id}
                            type="button"
                            data-test="category-button"
                            variant={
                                categoryId === category.id
                                    ? 'default'
                                    : 'outline'
                            }
                            aria-pressed={categoryId === category.id}
                            onClick={() => onCategoryChange(category.id)}
                        >
                            {category.name}
                        </Button>
                    ))}
                </div>
                <InputError message={errors.category_id} />
            </div>

            <div className="grid gap-2">
                <Label>Método de pago</Label>
                <div className="flex flex-wrap gap-2">
                    {paymentMethods.map((method) => (
                        <Button
                            key={method.value}
                            type="button"
                            data-test="payment-method-button"
                            variant={
                                paymentMethod === method.value
                                    ? 'default'
                                    : 'outline'
                            }
                            aria-pressed={paymentMethod === method.value}
                            onClick={() => onMethodChange(method.value)}
                        >
                            {method.label}
                        </Button>
                    ))}
                </div>
                <InputError message={errors.payment_method} />
            </div>

            <div className="grid gap-2">
                <Label htmlFor="notes">Nota (opcional)</Label>
                <Input
                    id="notes"
                    name="notes"
                    maxLength={500}
                    value={notes}
                    onChange={(event) => onNotesChange(event.target.value)}
                />
                <InputError message={errors.notes} />
            </div>
        </>
    );
}