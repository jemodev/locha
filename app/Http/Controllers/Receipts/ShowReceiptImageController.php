<?php

declare(strict_types=1);

namespace App\Http\Controllers\Receipts;

use App\Exceptions\Receipts\ReceiptImageStorageException;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Models\Receipt;
use App\Services\Receipts\ReceiptImageService;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\StreamedResponse;

final class ShowReceiptImageController extends Controller
{
    public function __invoke(
        Expense $expense,
        ReceiptImageService $receiptImages,
        LoggerInterface $logger,
    ): StreamedResponse {
        $receipt = $expense->receipt;

        if (!$receipt instanceof Receipt) {
            abort(404);
        }

        try {
            $stream = $receiptImages->readStream($receipt->image_key);
        } catch (ReceiptImageStorageException) {
            $logger->warning('Unable to read private receipt image.', [
                'expense_id' => $expense->id,
            ]);

            abort(503);
        }

        if (!is_resource($stream)) {
            abort(404);
        }

        $header = fread($stream, 12);
        $headerBytes = is_string($header) ? $header : '';
        $mimeType = $this->detectMimeType($headerBytes);

        return response()->stream(
            static function () use ($headerBytes, $stream): void {
                try {
                    if ($headerBytes !== '') {
                        echo $headerBytes;
                    }

                    fpassthru($stream);
                } finally {
                    if (is_resource($stream)) {
                        fclose($stream);
                    }
                }
            },
            200,
            [
                'Content-Type' => $mimeType,
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ],
        );
    }

    private function detectMimeType(string $header): string
    {
        if (str_starts_with($header, "\x89PNG\r\n\x1a\n")) {
            return 'image/png';
        }

        if (strlen($header) >= 12 && str_starts_with($header, 'RIFF') && substr($header, 8, 4) === 'WEBP') {
            return 'image/webp';
        }

        return 'image/jpeg';
    }
}
