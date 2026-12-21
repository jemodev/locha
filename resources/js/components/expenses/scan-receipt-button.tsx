import { useHttp } from '@inertiajs/react';
import { ScanTextIcon } from 'lucide-react';
import { useEffect, useId, useRef, useState, type ChangeEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Spinner } from '@/components/ui/spinner';
import { useOnlineStatus } from '@/hooks/use-online-status';
import { compressReceiptImage } from '@/lib/receipt-image';
import { scan } from '@/routes/expenses/receipts';
import type { ScannedReceipt } from '@/types/expenses';

const FALLBACK_ERROR = 'No pudimos leer la factura. Anótala a mano.';

type Props = {
    onScanned: (receipt: ScannedReceipt, imageFile: File) => void;
    onBusyChange?: (busy: boolean) => void;
    disabled?: boolean;
};

type ScanPayload = {
    image: File | null;
};

type ScanResponse = {
    data: ScannedReceipt;
};

function extractServerMessage(data: unknown): string | null {
    if (typeof data !== 'object' || data === null) {
        return null;
    }

    if (
        'message' in data &&
        typeof data.message === 'string' &&
        data.message.trim() !== ''
    ) {
        return data.message;
    }

    return null;
}

export default function ScanReceiptButton({
    onScanned,
    onBusyChange,
    disabled = false,
}: Props) {
    const online = useOnlineStatus();
    const baseId = useId();
    const privacyId = `${baseId}-privacy`;
    const errorId = `${baseId}-error`;
    const inputRef = useRef<HTMLInputElement>(null);
    const [compressing, setCompressing] = useState(false);
    const [scanError, setScanError] = useState<string | null>(null);
    const http = useHttp<ScanPayload, ScanResponse>({ image: null });

    const busy = compressing || http.processing;

    useEffect(() => {
        onBusyChange?.(busy);
    }, [busy, onBusyChange]);

    async function handleFileChange(
        event: ChangeEvent<HTMLInputElement>,
    ): Promise<void> {
        const file = event.target.files?.[0];
        event.target.value = '';

        if (!file) {
            return;
        }

        setScanError(null);

        let compressedFile: File;

        try {
            setCompressing(true);
            const blob = await compressReceiptImage(file);
            compressedFile = new File([blob], 'receipt.jpg', {
                type: 'image/jpeg',
            });
        } catch {
            setScanError(FALLBACK_ERROR);
            return;
        } finally {
            setCompressing(false);
        }

        http.transform(() => ({ image: compressedFile }));

        void http
            .post(scan.url(), {
                onSuccess: (response) => {
                    setScanError(null);
                    onScanned(response.data, compressedFile);
                },
                onError: (errors) => {
                    setScanError(errors.image ?? FALLBACK_ERROR);
                },
                onHttpException: (response) => {
                    setScanError(
                        extractServerMessage(response.data) ?? FALLBACK_ERROR,
                    );
                    return false;
                },
                onNetworkError: () => {
                    setScanError(FALLBACK_ERROR);
                    return false;
                },
            })
            .catch(() => {});
    }

    return (
        <div className="mt-3 flex flex-col gap-1.5">
            <input
                ref={inputRef}
                type="file"
                accept="image/*"
                capture="environment"
                data-test="scan-receipt-input"
                className="hidden"
                onChange={(event) => void handleFileChange(event)}
            />
            <Button
                type="button"
                data-test="scan-receipt-button"
                aria-describedby={
                    scanError ? `${privacyId} ${errorId}` : privacyId
                }
                disabled={disabled || !online || busy}
                onClick={() => inputRef.current?.click()}
                className="locha-transition h-auto min-h-14 w-full justify-start gap-3 rounded-xl bg-brand-soft text-left whitespace-normal text-ink hover:bg-brand-soft/90 focus-visible:ring-background motion-safe:active:scale-[0.98]"
            >
                {busy ? (
                    <>
                        <Spinner />
                        <span>Leyendo factura…</span>
                    </>
                ) : (
                    <>
                        <ScanTextIcon className="size-6" aria-hidden="true" />
                        <span className="grid">
                            <span className="text-base leading-5 font-semibold">
                                Escanear factura
                            </span>
                            <span className="text-[13px] leading-4 font-normal">
                                {online
                                    ? 'Completa el gasto con una foto'
                                    : 'Requiere conexión'}
                            </span>
                        </span>
                    </>
                )}
            </Button>
            <p
                id={errorId}
                role="alert"
                aria-atomic="true"
                data-test="scan-receipt-error"
                className={
                    scanError ? 'text-sm text-destructive-on-ink' : 'sr-only'
                }
            >
                {scanError ?? ''}
            </p>
            <p
                id={privacyId}
                data-test="scan-receipt-privacy"
                className="text-[13px] leading-4 text-background/85"
            >
                La foto se envía a un proveedor de IA para leerla y se conserva
                de forma privada al guardar el gasto.
            </p>
        </div>
    );
}
