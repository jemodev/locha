<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

final readonly class ReceiptImageData
{
    /**
     * @param  list<string>  $categoryNames
     */
    public function __construct(
        public string $contents,
        public string $mimeType,
        public array $categoryNames,
    ) {}
}
