import { useForm } from '@inertiajs/react';
import { ImageIcon, RefreshCw } from 'lucide-react';
import { useState, type FormEvent } from 'react';
import { ReceiptItemsEditor } from '@/components/expenses/receipt-items-editor';
import { Button } from '@/components/ui/button';
import { extractReceiptMerchant } from '@/lib/expense-ledger';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import {
    toEditableReceiptItems,
    toReceiptItemPayloads,
} from '@/lib/receipt-totals';
import { image as receiptImage } from '@/routes/expenses/receipt';
import { update as updateReceiptItems } from '@/routes/expenses/receipt/items';
import type {
    EditableReceiptItem,
    ExpenseReceipt,
    ReceiptItemPayload,
} from '@/types/expenses';

type ReceiptDetailsSectionProps = {
    expenseId: number;
    expenseAmount: string;
    currency: 'VES' | 'USD';
    receipt: ExpenseReceipt;
    online: boolean;
    spentOn?: string | null;
    notes?: string | null;
};

export function ReceiptDetailsSection({
    expenseId,
    expenseAmount,
    currency,
    receipt,
    online,
    spentOn = null,
    notes = null,
}: ReceiptDetailsSectionProps) {
    const [items, setItems] = useState<EditableReceiptItem[]>(() =>
        toEditableReceiptItems(receipt.items),
    );
    const [imageDialogOpen, setImageDialogOpen] = useState(false);
    const [imageError, setImageError] = useState(false);
    const [imageAttempt, setImageAttempt] = useState(0);

    const { put, processing, errors, clearErrors, transform } = useForm<{
        items: ReceiptItemPayload[];
    }>({
        items: [],
    });

    const baseImageUrl = receiptImage.url(expenseId);
    const imageUrl =
        imageAttempt > 0
            ? `${baseImageUrl}?retry=${imageAttempt}`
            : baseImageUrl;

    function handleCancel(): void {
        setItems(toEditableReceiptItems(receipt.items));
        clearErrors();
    }

    function handleSubmit(event: FormEvent): void {
        event.preventDefault();

        transform(() => ({
            items: toReceiptItemPayloads(items),
        }));

        put(updateReceiptItems.url(expenseId), {
            preserveScroll: true,
        });
    }

    return (
        <section
            data-test="receipt-details-section"
            className="flex flex-col gap-4 border-t border-hairline pt-6"
        >
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 className="font-display text-lg font-bold text-foreground">
                        Comprobante de compra
                    </h2>
                    <p className="text-sm text-muted-foreground">
                        Imagen privada y detalle alineado de productos.
                    </p>
                </div>

                <Dialog
                    open={imageDialogOpen}
                    onOpenChange={(open) => {
                        setImageDialogOpen(open);
                        if (open) {
                            setImageError(false);
                        }
                    }}
                >
                    <DialogTrigger asChild>
                        <Button
                            type="button"
                            variant="outline"
                            size="sm"
                            disabled={!online}
                            data-test="view-receipt-image"
                        >
                            <ImageIcon className="size-4" />
                            Ver comprobante
                        </Button>
                    </DialogTrigger>
                    <DialogContent className="max-h-[90vh] overflow-y-auto sm:max-w-lg">
                        <DialogHeader>
                            <DialogTitle>Comprobante de compra</DialogTitle>
                            <DialogDescription>
                                Imagen privada asociada a este gasto.
                            </DialogDescription>
                        </DialogHeader>

                        {imageError ? (
                            <div
                                className="flex flex-col items-center gap-3 rounded-lg border border-dashed border-border p-6 text-center"
                                data-test="receipt-image-error"
                            >
                                <p className="text-sm text-muted-foreground">
                                    No pudimos cargar la imagen del comprobante.
                                </p>
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => {
                                        setImageError(false);
                                        setImageAttempt((prev) => prev + 1);
                                    }}
                                    data-test="retry-receipt-image"
                                >
                                    <RefreshCw className="size-4" />
                                    Reintentar
                                </Button>
                            </div>
                        ) : (
                            <img
                                key={imageAttempt}
                                src={imageUrl}
                                alt="Comprobante de compra"
                                className="w-full rounded-lg border border-border object-contain"
                                data-test="receipt-image-preview"
                                onError={() => setImageError(true)}
                            />
                        )}
                    </DialogContent>
                </Dialog>
            </div>

            <form onSubmit={handleSubmit} className="flex flex-col gap-4">
                <ReceiptItemsEditor
                    items={items}
                    currency={currency}
                    expenseAmount={expenseAmount}
                    merchant={extractReceiptMerchant(notes)}
                    receiptDate={spentOn}
                    errors={errors}
                    errorPrefix="items"
                    disabled={processing}
                    onChange={setItems}
                />

                <div className="flex flex-wrap items-center justify-end gap-2">
                    <Button
                        type="button"
                        variant="outline"
                        disabled={processing}
                        onClick={handleCancel}
                        data-test="cancel-receipt-items"
                    >
                        Cancelar cambios
                    </Button>
                    <Button
                        type="submit"
                        disabled={!online || processing}
                        data-test="save-receipt-items"
                    >
                        {!online
                            ? 'Guardar productos · Requiere conexión'
                            : processing
                              ? 'Guardando…'
                              : 'Guardar productos'}
                    </Button>
                </div>
            </form>
        </section>
    );
}
