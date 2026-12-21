import { AlertTriangle, Check, Pencil, Plus, Trash2 } from 'lucide-react';
import { useEffect, useId, useRef, useState } from 'react';
import InputError from '@/components/input-error';
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { formatLongDay } from '@/lib/dates';
import { calculateReceiptDiscountsCents } from '@/lib/expense-ledger';
import {
    createEmptyEditableReceiptItem,
    formatReceiptMoney,
    parseMoneyToCents,
    reconcileReceiptTotals,
} from '@/lib/receipt-totals';
import type { EditableReceiptItem } from '@/types/expenses';

export type ReceiptItemsEditorProps = {
    items: EditableReceiptItem[];
    currency: 'VES' | 'USD';
    expenseAmount: string;
    merchant?: string | null;
    receiptDate?: string | null;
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

function formatLineSummaryAmount(
    value: string,
    currency: 'VES' | 'USD',
): string | null {
    const cents = parseMoneyToCents(value);

    if (cents === null) {
        return null;
    }

    return formatReceiptMoney(cents, currency);
}

export function ReceiptItemsEditor({
    items,
    currency,
    expenseAmount,
    merchant = null,
    receiptDate = null,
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
    const toggleRefs = useRef<Map<string, HTMLButtonElement>>(new Map());
    const pendingFocusRef = useRef<PendingFocus>(null);
    const [expandedIds, setExpandedIds] = useState<Set<string>>(
        () => new Set(),
    );

    const reconciliation = reconcileReceiptTotals(
        items,
        expenseAmount,
        currency,
    );
    const discountsTotalCents = calculateReceiptDiscountsCents(items);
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

        const descriptionInput = descriptionRefs.current.get(target.localId);

        if (descriptionInput) {
            descriptionInput.focus();
            return;
        }

        toggleRefs.current.get(target.localId)?.focus();
    }, [items, expandedIds]);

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

    function toggleItem(localId: string, isCurrentlyExpanded: boolean): void {
        setExpandedIds((prev) => {
            const next = new Set(prev);

            if (isCurrentlyExpanded) {
                next.delete(localId);
            } else {
                next.add(localId);
                pendingFocusRef.current = { type: 'item', localId };
            }

            return next;
        });
    }

    function addItem(): void {
        const nextItem = createEmptyEditableReceiptItem();
        setExpandedIds((prev) => {
            const next = new Set(prev);
            next.add(nextItem.localId);
            return next;
        });
        pendingFocusRef.current = { type: 'item', localId: nextItem.localId };
        onChange([...items, nextItem]);
    }

    function removeItem(localId: string): void {
        const removedIndex = items.findIndex(
            (item) => item.localId === localId,
        );
        const nextItems = items.filter((item) => item.localId !== localId);

        setExpandedIds((prev) => {
            if (!prev.has(localId)) {
                return prev;
            }

            const next = new Set(prev);
            next.delete(localId);
            return next;
        });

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
            className="flex flex-col gap-3 rounded-2xl bg-surface p-4"
            data-test="receipt-items-editor"
        >
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="grid min-w-0 gap-0.5">
                    <h3
                        id={headingId}
                        className="font-display text-base font-bold text-foreground"
                    >
                        Productos de la factura ({currencyLabel})
                    </h3>
                    {(merchant || receiptDate) && (
                        <p
                            data-test="receipt-header-meta"
                            className="text-sm [overflow-wrap:anywhere] text-muted-foreground tabular-nums"
                        >
                            {merchant && (
                                <span className="font-medium text-foreground">
                                    {merchant}
                                </span>
                            )}
                            {merchant && receiptDate && ' · '}
                            {receiptDate && formatLongDay(receiptDate)}
                        </p>
                    )}
                </div>

                <Button
                    ref={addButtonRef}
                    type="button"
                    variant="outline"
                    size="sm"
                    disabled={disabled}
                    onClick={addItem}
                    data-test="add-receipt-item"
                    className="locha-transition bg-card"
                >
                    <Plus className="size-4" aria-hidden="true" />
                    Agregar producto
                </Button>
            </div>

            <InputError id={listErrorId} message={listError} />

            {items.length === 0 ? (
                <p
                    className="locha-receipt-rule py-5 text-center text-sm text-muted-foreground"
                    data-test="receipt-items-empty"
                >
                    Sin productos registrados en esta factura.
                </p>
            ) : (
                <div className="locha-receipt-rule divide-y divide-hairline">
                    {items.map((item, index) => {
                        const fieldKey = (name: EditableField): string =>
                            `${errorPrefix}.${index}.${name}`;
                        const inputId = (name: EditableField): string =>
                            `${editorId}-${item.localId}-${name}`;
                        const errorId = (name: EditableField): string =>
                            `${editorId}-${item.localId}-${name}-error`;
                        const panelId = `${editorId}-${item.localId}-panel`;
                        const descriptionError =
                            errors[fieldKey('description')];
                        const quantityError = errors[fieldKey('quantity')];
                        const unitPriceError = errors[fieldKey('unit_price')];
                        const discountError = errors[fieldKey('discount')];
                        const lineTotalError = errors[fieldKey('line_total')];
                        const hasRowErrors = Boolean(
                            descriptionError ||
                            quantityError ||
                            unitPriceError ||
                            discountError ||
                            lineTotalError,
                        );
                        const isExpanded =
                            expandedIds.has(item.localId) || hasRowErrors;
                        const formattedTotal = formatLineSummaryAmount(
                            item.line_total,
                            currency,
                        );
                        const formattedUnit = formatLineSummaryAmount(
                            item.unit_price,
                            currency,
                        );
                        const discountCents = parseMoneyToCents(item.discount);
                        const hasDiscount =
                            discountCents !== null && discountCents > 0;
                        const displayDescription =
                            item.description.trim() !== ''
                                ? item.description
                                : `Producto ${index + 1} (sin descripción)`;

                        return (
                            <div
                                key={item.localId}
                                role="group"
                                aria-label={`Producto ${index + 1}`}
                                className="flex flex-col gap-3 py-3"
                                data-test={`receipt-item-row-${index}`}
                            >
                                <div className="flex items-start justify-between gap-2">
                                    <div className="grid min-w-0 flex-1 gap-0.5">
                                        <span className="text-sm font-semibold [overflow-wrap:anywhere] text-foreground">
                                            {displayDescription}
                                        </span>
                                        <span className="text-xs text-muted-foreground tabular-nums">
                                            {item.quantity !== ''
                                                ? `${item.quantity} × `
                                                : ''}
                                            {formattedUnit ?? 'sin precio'}
                                            {hasDiscount &&
                                                ` · Desc. −${formatReceiptMoney(discountCents, currency)}`}
                                        </span>
                                    </div>

                                    <div className="flex shrink-0 flex-col items-end gap-0.5 sm:flex-row sm:items-center sm:gap-1">
                                        <span className="min-w-16 text-right font-display text-sm font-bold text-foreground tabular-nums">
                                            {formattedTotal ?? '—'}
                                        </span>
                                        <div className="flex items-center gap-0.5">
                                            <Button
                                                ref={(node) => {
                                                    if (node) {
                                                        toggleRefs.current.set(
                                                            item.localId,
                                                            node,
                                                        );
                                                    } else {
                                                        toggleRefs.current.delete(
                                                            item.localId,
                                                        );
                                                    }
                                                }}
                                                type="button"
                                                variant="ghost"
                                                size="sm"
                                                className="locha-transition h-8 gap-1 px-2 text-xs text-primary hover:bg-brand-soft/60"
                                                disabled={
                                                    disabled || hasRowErrors
                                                }
                                                aria-expanded={isExpanded}
                                                aria-controls={panelId}
                                                aria-label={
                                                    isExpanded
                                                        ? `Cerrar edición de producto ${index + 1}`
                                                        : `Editar producto ${index + 1}`
                                                }
                                                data-test={`toggle-receipt-item-${index}`}
                                                onClick={() =>
                                                    toggleItem(
                                                        item.localId,
                                                        isExpanded,
                                                    )
                                                }
                                            >
                                                {isExpanded ? (
                                                    <>
                                                        <Check
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        <span>Listo</span>
                                                    </>
                                                ) : (
                                                    <>
                                                        <Pencil
                                                            className="size-3.5"
                                                            aria-hidden="true"
                                                        />
                                                        <span>Editar</span>
                                                    </>
                                                )}
                                            </Button>
                                            <Button
                                                type="button"
                                                variant="ghost"
                                                size="icon"
                                                className="locha-transition size-8 shrink-0 text-muted-foreground hover:text-destructive"
                                                disabled={disabled}
                                                aria-label={`Quitar producto ${index + 1}`}
                                                data-test={`remove-receipt-item-${index}`}
                                                onClick={() =>
                                                    removeItem(item.localId)
                                                }
                                            >
                                                <Trash2
                                                    className="size-4"
                                                    aria-hidden="true"
                                                />
                                            </Button>
                                        </div>
                                    </div>
                                </div>

                                {isExpanded && (
                                    <div
                                        id={panelId}
                                        className="locha-panel-enter flex flex-col gap-3 rounded-xl bg-card p-3"
                                    >
                                        <div>
                                            <Label
                                                htmlFor={inputId('description')}
                                            >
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

                                        <div className="grid grid-cols-2 gap-3">
                                            <div>
                                                <Label
                                                    htmlFor={inputId(
                                                        'quantity',
                                                    )}
                                                >
                                                    Cantidad
                                                </Label>
                                                <Input
                                                    id={inputId('quantity')}
                                                    type="text"
                                                    inputMode="decimal"
                                                    value={item.quantity}
                                                    disabled={disabled}
                                                    placeholder="1"
                                                    className="tabular-nums"
                                                    aria-invalid={
                                                        quantityError
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        quantityError
                                                            ? errorId(
                                                                  'quantity',
                                                              )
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
                                                <Label
                                                    htmlFor={inputId(
                                                        'unit_price',
                                                    )}
                                                >
                                                    Precio unitario
                                                </Label>
                                                <Input
                                                    id={inputId('unit_price')}
                                                    type="text"
                                                    inputMode="decimal"
                                                    value={item.unit_price}
                                                    disabled={disabled}
                                                    placeholder="0,00"
                                                    className="tabular-nums"
                                                    aria-invalid={
                                                        unitPriceError
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        unitPriceError
                                                            ? errorId(
                                                                  'unit_price',
                                                              )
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
                                                <Label
                                                    htmlFor={inputId(
                                                        'discount',
                                                    )}
                                                >
                                                    Descuento (línea)
                                                </Label>
                                                <Input
                                                    id={inputId('discount')}
                                                    type="text"
                                                    inputMode="decimal"
                                                    value={item.discount}
                                                    disabled={disabled}
                                                    placeholder="Opcional"
                                                    className="tabular-nums"
                                                    aria-invalid={
                                                        discountError
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        discountError
                                                            ? errorId(
                                                                  'discount',
                                                              )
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
                                                <Label
                                                    htmlFor={inputId(
                                                        'line_total',
                                                    )}
                                                >
                                                    Importe final
                                                </Label>
                                                <Input
                                                    id={inputId('line_total')}
                                                    type="text"
                                                    inputMode="decimal"
                                                    value={item.line_total}
                                                    disabled={disabled}
                                                    placeholder="0,00"
                                                    className="tabular-nums"
                                                    aria-invalid={
                                                        lineTotalError
                                                            ? true
                                                            : undefined
                                                    }
                                                    aria-describedby={
                                                        lineTotalError
                                                            ? errorId(
                                                                  'line_total',
                                                              )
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
                                )}
                            </div>
                        );
                    })}
                </div>
            )}

            <dl className="locha-receipt-rule grid gap-1.5 pt-3 text-sm tabular-nums">
                {discountsTotalCents > 0 && (
                    <div className="flex items-center justify-between gap-2 text-muted-foreground">
                        <dt>Descuentos en líneas</dt>
                        <dd data-test="receipt-discounts-sum">
                            −{formatReceiptMoney(discountsTotalCents, currency)}
                        </dd>
                    </div>
                )}
                <div
                    id={sumId}
                    className="flex items-center justify-between gap-2"
                >
                    <dt className="text-muted-foreground">Suma de productos</dt>
                    <dd>
                        <span
                            className="font-semibold text-foreground"
                            data-test="receipt-items-sum"
                        >
                            {reconciliation.formattedItemsTotal}
                        </span>
                    </dd>
                </div>
                {reconciliation.formattedExpenseAmount !== null && (
                    <div className="flex items-center justify-between gap-2 border-t border-hairline pt-2 font-display text-base font-bold text-primary">
                        <dt>Total oficial del gasto</dt>
                        <dd data-test="receipt-official-total">
                            {reconciliation.formattedExpenseAmount}
                        </dd>
                    </div>
                )}
            </dl>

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
                        className="border-warn-line bg-warn-soft text-warn-ink"
                        data-test="receipt-reconciliation-alert"
                    >
                        <AlertTriangle
                            className="size-4 text-warn"
                            aria-hidden="true"
                        />
                        <AlertTitle>
                            El detalle no coincide con el monto del gasto
                        </AlertTitle>
                        <AlertDescription className="text-warn-ink tabular-nums">
                            Productos: {reconciliation.formattedItemsTotal} ·
                            Gasto: {reconciliation.formattedExpenseAmount} ·
                            Diferencia: {reconciliation.formattedDifference}.
                            Puedes guardar igualmente el monto correcto.
                        </AlertDescription>
                    </Alert>
                )
            )}
        </div>
    );
}
