import { AlertTriangle, Plus, Trash2 } from 'lucide-react';
import { useId } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import {
    createEmptyEditableReceiptItem,
    reconcileReceiptTotals,
} from '@/lib/receipt-totals';
import type { EditableReceiptItem } from '@/types/expenses';

export type ReceiptItemsEditorProps = {
    items: EditableReceiptItem[];
    currency: 'VES' | 'USD';
    expenseAmount: string;
    errors?: Record<string, string | undefined>;
    errorPrefix?: string;
    disabled?: boolean;
    onChange: (items: EditableReceiptItem[]) => void;
};

type EditableField = keyof Omit<EditableReceiptItem, 'localId'>;

export function ReceiptItemsEditor({
    items,
    currency,
    expenseAmount,
    errors = {},
    errorPrefix = 'items',
    disabled = false,
    onChange,
}: ReceiptItemsEditorProps) {
    const editorId = useId();
    const reconciliation = reconcileReceiptTotals(
        items,
        expenseAmount,
        currency,
    );
    const currencyLabel = currency === 'USD' ? 'USD' : 'Bs';

    function updateField(
        localId: string,
        field: EditableField,
        value: string,
    ): void {
        onChange(
            items.map((item) =>
                item.localId === localId ? { ...item, [field]: value } : item,
            ),
        );
    }

    function addItem(): void {
        onChange([...items, createEmptyEditableReceiptItem()]);
    }

    function removeItem(localId: string): void {
        onChange(items.filter((item) => item.localId !== localId));
    }

    const listError = errors[errorPrefix];

    return (
        <div className="flex flex-col gap-4" data-test="receipt-items-editor">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3 className="text-sm font-medium text-foreground">
                        Productos de la factura ({currencyLabel})
                    </h3>
                    <p className="text-xs text-muted-foreground">
                        Suma de productos:{' '}
                        <span
                            className="font-medium text-foreground tabular-nums"
                            data-test="receipt-items-sum"
                        >
                            {reconciliation.formattedItemsTotal}
                        </span>
                    </p>
                </div>

                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={disabled}
                    onClick={addItem}
                    data-test="add-receipt-item"
                >
                    <Plus className="size-4" />
                    Agregar producto
                </Button>
            </div>

            <InputError message={listError} />

            {reconciliation.hasIncompleteItems ? (
                <p
                    className="text-xs text-muted-foreground"
                    data-test="receipt-incomplete-items-notice"
                >
                    Hay productos sin importe final válido. Completa los
                    importes para comparar con el monto del gasto.
                </p>
            ) : (
                reconciliation.hasMismatch &&
                reconciliation.formattedExpenseAmount !== null &&
                reconciliation.formattedDifference !== null && (
                    <Alert
                        variant="default"
                        className="border-amber-500/40 bg-amber-500/10 text-foreground"
                        data-test="receipt-reconciliation-alert"
                    >
                        <AlertTriangle className="size-4 text-amber-600 dark:text-amber-400" />
                        <AlertTitle>
                            El detalle no coincide con el monto del gasto
                        </AlertTitle>
                        <AlertDescription>
                            Productos: {reconciliation.formattedItemsTotal} ·
                            Gasto: {reconciliation.formattedExpenseAmount} ·
                            Diferencia: {reconciliation.formattedDifference}.
                            Puedes guardar igualmente el monto correcto.
                        </AlertDescription>
                    </Alert>
                )
            )}

            {items.length === 0 ? (
                <p
                    className="rounded-md border border-dashed border-border p-4 text-center text-sm text-muted-foreground"
                    data-test="receipt-items-empty"
                >
                    Sin productos registrados en esta factura.
                </p>
            ) : (
                <div className="flex flex-col gap-3">
                    {items.map((item, index) => {
                        const fieldKey = (name: string): string =>
                            `${errorPrefix}.${index}.${name}`;
                        const inputId = (name: string): string =>
                            `${editorId}-${index}-${name}`;

                        return (
                            <div
                                key={item.localId}
                                className="flex flex-col gap-3 rounded-lg border border-border bg-card p-3"
                                data-test={`receipt-item-row-${index}`}
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="flex-1">
                                        <Label htmlFor={inputId('description')}>
                                            Descripción
                                        </Label>
                                        <Input
                                            id={inputId('description')}
                                            type="text"
                                            value={item.description}
                                            disabled={disabled}
                                            placeholder="Ej. Harina PAN"
                                            data-test={`receipt-item-description-${index}`}
                                            onChange={(e) =>
                                                updateField(
                                                    item.localId,
                                                    'description',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[fieldKey('description')]
                                            }
                                        />
                                    </div>

                                    <Button
                                        type="button"
                                        variant="ghost"
                                        size="icon"
                                        className="mt-5 shrink-0 text-muted-foreground hover:text-destructive"
                                        disabled={disabled}
                                        aria-label={`Quitar producto ${index + 1}`}
                                        data-test={`remove-receipt-item-${index}`}
                                        onClick={() => removeItem(item.localId)}
                                    >
                                        <Trash2 className="size-4" />
                                    </Button>
                                </div>

                                <div className="grid grid-cols-2 gap-3 sm:grid-cols-4">
                                    <div>
                                        <Label htmlFor={inputId('quantity')}>
                                            Cantidad
                                        </Label>
                                        <Input
                                            id={inputId('quantity')}
                                            type="text"
                                            inputMode="decimal"
                                            value={item.quantity}
                                            disabled={disabled}
                                            placeholder="1"
                                            data-test={`receipt-item-quantity-${index}`}
                                            onChange={(e) =>
                                                updateField(
                                                    item.localId,
                                                    'quantity',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[fieldKey('quantity')]
                                            }
                                        />
                                    </div>

                                    <div>
                                        <Label htmlFor={inputId('unit_price')}>
                                            Precio unitario
                                        </Label>
                                        <Input
                                            id={inputId('unit_price')}
                                            type="text"
                                            inputMode="decimal"
                                            value={item.unit_price}
                                            disabled={disabled}
                                            placeholder="0,00"
                                            data-test={`receipt-item-unit-price-${index}`}
                                            onChange={(e) =>
                                                updateField(
                                                    item.localId,
                                                    'unit_price',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[fieldKey('unit_price')]
                                            }
                                        />
                                    </div>

                                    <div>
                                        <Label htmlFor={inputId('discount')}>
                                            Descuento (línea)
                                        </Label>
                                        <Input
                                            id={inputId('discount')}
                                            type="text"
                                            inputMode="decimal"
                                            value={item.discount}
                                            disabled={disabled}
                                            placeholder="Opcional"
                                            data-test={`receipt-item-discount-${index}`}
                                            onChange={(e) =>
                                                updateField(
                                                    item.localId,
                                                    'discount',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[fieldKey('discount')]
                                            }
                                        />
                                    </div>

                                    <div>
                                        <Label htmlFor={inputId('line_total')}>
                                            Importe final
                                        </Label>
                                        <Input
                                            id={inputId('line_total')}
                                            type="text"
                                            inputMode="decimal"
                                            value={item.line_total}
                                            disabled={disabled}
                                            placeholder="0,00"
                                            data-test={`receipt-item-line-total-${index}`}
                                            onChange={(e) =>
                                                updateField(
                                                    item.localId,
                                                    'line_total',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                        <InputError
                                            message={
                                                errors[fieldKey('line_total')]
                                            }
                                        />
                                    </div>
                                </div>
                            </div>
                        );
                    })}
                </div>
            )}
        </div>
    );
}
