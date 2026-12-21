import { useHttp } from '@inertiajs/react';
import { CameraIcon } from 'lucide-react';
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
        <div className="flex flex-col gap-1.5">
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
                variant="outline"
                data-test="scan-receipt-button"
                aria-describedby={
                    scanError ? `${privacyId} ${errorId}` : privacyId
                }
                disabled={disabled || !online || busy}
                onClick={() => inputRef.current?.click()}
                className="h-11 w-full rounded-xl"
            >
                {busy ? (
                    <>
                        <Spinner />
                        <span>Leyendo factura…</span>
                    </>
                ) : (
                    <>
                        <CameraIcon aria-hidden="true" />
                        <span>Escanear factura</span>
                    </>
                )}
            </Button>
            <p
                id={errorId}
                role="alert"
                aria-atomic="true"
                data-test="scan-receipt-error"
                className={
                    scanError
                        ? 'text-sm text-red-600 dark:text-red-400'
                        : 'sr-only'
                }
            >
                {scanError ?? ''}
            </p>
            <p
                id={privacyId}
                data-test="scan-receipt-privacy"
                className="text-xs text-muted-foreground"
            >
                La foto se envía a un proveedor de IA para leerla y se conserva
                de forma privada al guardar el gasto.
            </p>
        </div>
    );
}
