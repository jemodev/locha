<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

final readonly class ScanReceiptData
{
    public function __construct(
        public string $contents,
        public string $mimeType,
    ) {}
}
