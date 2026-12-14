<?php

declare(strict_types=1);

namespace App\Receipts;

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\Exceptions\Receipts\ReceiptUnreadableException;

interface ReceiptExtractor
{
    /**
     * @throws ReceiptUnreadableException
     */
    public function extract(ReceiptImageData $image): ReceiptData;
}
