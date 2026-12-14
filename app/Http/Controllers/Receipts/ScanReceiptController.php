<?php

declare(strict_types=1);

namespace App\Http\Controllers\Receipts;

use App\Actions\Receipts\ScanReceiptAction;
use App\Http\Controllers\Controller;
use App\Http\Requests\Receipts\ScanReceiptRequest;
use App\Http\Resources\Receipts\ScannedReceiptResource;

final class ScanReceiptController extends Controller
{
    public function __invoke(ScanReceiptRequest $request, ScanReceiptAction $scanReceipt): ScannedReceiptResource
    {
        return new ScannedReceiptResource($scanReceipt($request->toDto()));
    }
}
