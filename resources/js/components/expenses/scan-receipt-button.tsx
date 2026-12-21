import { useHttp } from '@inertiajs/react';
import { CameraIcon, ImagesIcon, ScanTextIcon } from 'lucide-react';
import {
    useEffect,
    useId,
    useRef,
    useState,
    type ChangeEvent,
    type RefObject,
} from 'react';
import { Button } from '@/components/ui/button';
import {
    Sheet,
    SheetClose,
    SheetContent,
    SheetDescription,
    SheetHeader,
    SheetTitle,
    SheetTrigger,
} from '@/components/ui/sheet';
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
    const cameraInputRef = useRef<HTMLInputElement>(null);
    const galleryInputRef = useRef<HTMLInputElement>(null);
    const [open, setOpen] = useState(false);
    const [compressing, setCompressing] = useState(false);
    const [scanError, setScanError] = useState<string | null>(null);
    const http = useHttp<ScanPayload, ScanResponse>({ image: null });

    const busy = compressing || http.processing;
    const isDisabled = disabled || !online || busy;
    const effectiveOpen = open && !isDisabled;

    useEffect(() => {
        onBusyChange?.(busy);
    }, [busy, onBusyChange]);

    function handleOpenChange(nextOpen: boolean): void {
        if (nextOpen && isDisabled) {
            return;
        }

        setOpen(nextOpen);
    }

    function triggerSource(inputRef: RefObject<HTMLInputElement | null>): void {
        if (isDisabled) {
            return;
        }

        inputRef.current?.click();
        setOpen(false);
    }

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
                ref={cameraInputRef}
                type="file"
                accept="image/*"
                capture="environment"
                tabIndex={-1}
                data-test="scan-receipt-camera-input"
                className="hidden"
                onChange={(event) => void handleFileChange(event)}
            />
            <input
                ref={galleryInputRef}
                type="file"
                accept="image/*"
                tabIndex={-1}
                data-test="scan-receipt-gallery-input"
                className="hidden"
                onChange={(event) => void handleFileChange(event)}
            />

            <Sheet open={effectiveOpen} onOpenChange={handleOpenChange}>
                <SheetTrigger asChild>
                    <Button
                        type="button"
                        data-test="scan-receipt-button"
                        aria-describedby={scanError ? errorId : undefined}
                        disabled={isDisabled}
                        className="locha-transition h-auto min-h-14 w-full justify-start gap-3 rounded-xl bg-brand-soft text-left whitespace-normal text-ink hover:bg-brand-soft/90 focus-visible:ring-background motion-safe:active:scale-[0.98]"
                    >
                        {busy ? (
                            <>
                                <Spinner />
                                <span>Leyendo factura…</span>
                            </>
                        ) : (
                            <>
                                <ScanTextIcon
                                    className="size-6"
                                    aria-hidden="true"
                                />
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
                </SheetTrigger>

                <SheetContent
                    side="bottom"
                    aria-describedby={privacyId}
                    data-test="scan-receipt-sheet"
                    className="expense-shell mx-auto w-full max-w-lg gap-5 rounded-t-3xl bg-background px-5 pt-5 pb-[max(env(safe-area-inset-bottom),1.5rem)] text-foreground"
                >
                    <SheetHeader className="p-0 pr-8 text-left">
                        <SheetTitle className="font-display text-xl font-bold text-foreground">
                            Escanear factura
                        </SheetTitle>
                        <SheetDescription
                            id={privacyId}
                            data-test="scan-receipt-privacy"
                            className="text-sm leading-relaxed text-muted-foreground"
                        >
                            La foto se envía a un proveedor de IA para leerla y
                            se conserva de forma privada al guardar el gasto.
                        </SheetDescription>
                    </SheetHeader>

                    <div className="grid gap-2.5">
                        <button
                            type="button"
                            data-test="scan-receipt-camera-option"
                            aria-describedby={privacyId}
                            disabled={isDisabled}
                            onClick={() => triggerSource(cameraInputRef)}
                            className="locha-transition flex min-h-16 w-full items-center gap-3.5 rounded-2xl border border-border bg-surface px-4 py-3 text-left text-foreground outline-none hover:border-primary hover:bg-brand-soft/45 focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:opacity-50"
                        >
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-primary">
                                <CameraIcon
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span className="grid gap-0.5">
                                <span className="text-base leading-tight font-semibold">
                                    Tomar una foto
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    Abre la cámara para fotografiar el recibo.
                                </span>
                            </span>
                        </button>

                        <button
                            type="button"
                            data-test="scan-receipt-gallery-option"
                            aria-describedby={privacyId}
                            disabled={isDisabled}
                            onClick={() => triggerSource(galleryInputRef)}
                            className="locha-transition flex min-h-16 w-full items-center gap-3.5 rounded-2xl border border-border bg-surface px-4 py-3 text-left text-foreground outline-none hover:border-primary hover:bg-brand-soft/45 focus-visible:ring-[3px] focus-visible:ring-ring/50 disabled:pointer-events-none disabled:opacity-50"
                        >
                            <span className="flex size-10 shrink-0 items-center justify-center rounded-xl bg-brand-soft text-primary">
                                <ImagesIcon
                                    className="size-5"
                                    aria-hidden="true"
                                />
                            </span>
                            <span className="grid gap-0.5">
                                <span className="text-base leading-tight font-semibold">
                                    Elegir de la galería
                                </span>
                                <span className="text-sm text-muted-foreground">
                                    Usa una imagen guardada en tu dispositivo.
                                </span>
                            </span>
                        </button>
                    </div>

                    <SheetClose asChild>
                        <Button
                            type="button"
                            variant="outline"
                            data-test="scan-receipt-cancel"
                            className="h-12 w-full rounded-xl"
                        >
                            Cancelar
                        </Button>
                    </SheetClose>
                </SheetContent>
            </Sheet>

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
        </div>
    );
}
