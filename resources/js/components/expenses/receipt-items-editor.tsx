import { AlertTriangle, Plus, Trash2 } from 'lucide-react';
import { useEffect, useId, useRef } from 'react';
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

type PendingFocus =
    | { type: 'item'; localId: string }
    | { type: 'add-button' }
    | null;

function joinIds(
    ...ids: Array<string | undefined | false>
): string | undefined {
    const value = ids.filter(Boolean).join(' ');

    return value === '' ? undefined : value;
}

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
    const headingId = `${editorId}-heading`;
    const sumId = `${editorId}-sum`;
    const listErrorId = `${editorId}-list-error`;
    const addButtonRef = useRef<HTMLButtonElement>(null);
    const descriptionRefs = useRef<Map<string, HTMLInputElement>>(new Map());
    const pendingFocusRef = useRef<PendingFocus>(null);
    const reconciliation = reconcileReceiptTotals(
        items,
        expenseAmount,
        currency,
    );
    const currencyLabel = currency === 'USD' ? 'USD' : 'Bs';

    useEffect(() => {
        const target = pendingFocusRef.current;

        if (target === null) {
            return;
        }

        pendingFocusRef.current = null;

        if (target.type === 'add-button') {
            addButtonRef.current?.focus();
            return;
        }

        descriptionRefs.current.get(target.localId)?.focus();
    }, [items]);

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
        const nextItem = createEmptyEditableReceiptItem();
        pendingFocusRef.current = { type: 'item', localId: nextItem.localId };
        onChange([...items, nextItem]);
    }

    function removeItem(localId: string): void {
        const removedIndex = items.findIndex(
            (item) => item.localId === localId,
        );
        const nextItems = items.filter((item) => item.localId !== localId);

        if (removedIndex !== -1) {
            if (nextItems.length === 0) {
                pendingFocusRef.current = { type: 'add-button' };
            } else {
                const fallbackIndex =
                    removedIndex < nextItems.length
                        ? removedIndex
                        : nextItems.length - 1;
                pendingFocusRef.current = {
                    type: 'item',
                    localId: nextItems[fallbackIndex].localId,
                };
            }
        }

        onChange(nextItems);
    }

    const listError = errors[errorPrefix];

    return (
        <div
            role="group"
            aria-labelledby={headingId}
            aria-describedby={joinIds(
                sumId,
                listError ? listErrorId : undefined,
            )}
            className="flex flex-col gap-4"
            data-test="receipt-items-editor"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h3
                        id={headingId}
                        className="text-sm font-medium text-foreground"
                    >
                        Productos de la factura ({currencyLabel})
                    </h3>
                    <p id={sumId} className="text-xs text-muted-foreground">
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
                    ref={addButtonRef}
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

            <InputError id={listErrorId} message={listError} />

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
                        const fieldKey = (name: EditableField): string =>
                            `${errorPrefix}.${index}.${name}`;
                        const inputId = (name: EditableField): string =>
                            `${editorId}-${item.localId}-${name}`;
                        const errorId = (name: EditableField): string =>
                            `${editorId}-${item.localId}-${name}-error`;
                        const descriptionError =
                            errors[fieldKey('description')];
                        const quantityError = errors[fieldKey('quantity')];
                        const unitPriceError = errors[fieldKey('unit_price')];
                        const discountError = errors[fieldKey('discount')];
                        const lineTotalError = errors[fieldKey('line_total')];

                        return (
                            <div
                                key={item.localId}
                                role="group"
                                aria-label={`Producto ${index + 1}`}
                                className="flex flex-col gap-3 rounded-lg border border-border bg-card p-3"
                                data-test={`receipt-item-row-${index}`}
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="flex-1">
                                        <Label htmlFor={inputId('description')}>
                                            Descripción
                                        </Label>
                                        <Input
                                            ref={(node) => {
                                                if (node) {
                                                    descriptionRefs.current.set(
                                                        item.localId,
                                                        node,
                                                    );
                                                } else {
                                                    descriptionRefs.current.delete(
                                                        item.localId,
                                                    );
                                                }
                                            }}
                                            id={inputId('description')}
                                            type="text"
                                            value={item.description}
                                            disabled={disabled}
                                            placeholder="Ej. Harina PAN"
                                            aria-invalid={
                                                descriptionError
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                descriptionError
                                                    ? errorId('description')
                                                    : undefined
                                            }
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
                                            id={errorId('description')}
                                            message={descriptionError}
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

                                <div className="grid grid-cols-2 gap-3">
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
                                            aria-invalid={
                                                quantityError ? true : undefined
                                            }
                                            aria-describedby={
                                                quantityError
                                                    ? errorId('quantity')
                                                    : undefined
                                            }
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
                                            id={errorId('quantity')}
                                            message={quantityError}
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
                                            aria-invalid={
                                                unitPriceError
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                unitPriceError
                                                    ? errorId('unit_price')
                                                    : undefined
                                            }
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
                                            id={errorId('unit_price')}
                                            message={unitPriceError}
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
                                            aria-invalid={
                                                discountError ? true : undefined
                                            }
                                            aria-describedby={
                                                discountError
                                                    ? errorId('discount')
                                                    : undefined
                                            }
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
                                            id={errorId('discount')}
                                            message={discountError}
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
                                            aria-invalid={
                                                lineTotalError
                                                    ? true
                                                    : undefined
                                            }
                                            aria-describedby={
                                                lineTotalError
                                                    ? errorId('line_total')
                                                    : undefined
                                            }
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
                                            id={errorId('line_total')}
                                            message={lineTotalError}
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
