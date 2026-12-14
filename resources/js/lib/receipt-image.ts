const MAX_DIMENSION = 1600;
const JPEG_QUALITY = 0.8;

export async function compressReceiptImage(file: File): Promise<Blob> {
    const bitmap = await createImageBitmap(file);

    try {
        const largestSide = Math.max(bitmap.width, bitmap.height);
        const scale =
            largestSide > MAX_DIMENSION ? MAX_DIMENSION / largestSide : 1;
        const width = Math.max(1, Math.round(bitmap.width * scale));
        const height = Math.max(1, Math.round(bitmap.height * scale));

        const canvas = document.createElement('canvas');
        canvas.width = width;
        canvas.height = height;

        const context = canvas.getContext('2d');
        if (!context) {
            throw new Error('Canvas 2D context is not available.');
        }

        context.drawImage(bitmap, 0, 0, width, height);

        const blob = await new Promise<Blob | null>((resolve) => {
            canvas.toBlob(resolve, 'image/jpeg', JPEG_QUALITY);
        });

        if (!blob) {
            throw new Error('Could not encode receipt image as JPEG.');
        }

        return blob;
    } finally {
        bitmap.close();
    }
}
