<?php

declare(strict_types=1);

namespace App\Actions\Receipts;

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\DataTransferObjects\Receipts\ScannedReceiptData;
use App\DataTransferObjects\Receipts\ScanReceiptData;
use App\Models\Category;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

final readonly class ScanReceiptAction
{
    private const int MAX_NOTES_LENGTH = 500;

    public function __construct(
        private ReceiptExtractor $extractor,
    ) {}

    public function __invoke(ScanReceiptData $data): ScannedReceiptData
    {
        $categories = Category::query()
            ->ordered()
            ->get(['id', 'name']);

        $categoryNames = array_values(
            $categories
                ->map(static fn (Category $category): string => $category->name)
                ->all(),
        );

        $receipt = $this->extractor->extract(new ReceiptImageData(
            contents: $data->contents,
            mimeType: $data->mimeType,
            categoryNames: $categoryNames,
        ));

        return new ScannedReceiptData(
            amount: $receipt->total,
            currency: $receipt->currency,
            spentOn: $this->resolveSpentOn($receipt->spentOn),
            categoryId: $this->resolveCategoryId($categories, $receipt->category),
            paymentMethod: $receipt->paymentMethod,
            notes: $this->buildNotes($receipt),
            lowConfidence: $receipt->lowConfidence,
            items: $receipt->items,
        );
    }

    /**
     * @param  Collection<int, Category>  $categories
     */
    private function resolveCategoryId(Collection $categories, ?string $categoryName): ?int
    {
        if ($categoryName === null) {
            return null;
        }

        $target = mb_strtolower(trim($categoryName));

        return $categories->first(
            static fn (Category $category): bool => mb_strtolower($category->name) === $target,
        )?->id;
    }

    private function resolveSpentOn(?CarbonImmutable $spentOn): CarbonImmutable
    {
        $today = CarbonImmutable::today('America/Caracas');

        if (!$spentOn instanceof CarbonImmutable || $spentOn->format('Y-m-d') > $today->format('Y-m-d')) {
            return $today;
        }

        return $spentOn;
    }

    private function buildNotes(ReceiptData $receipt): ?string
    {
        $itemsSummary = implode(', ', array_map(
            static fn (ReceiptItemData $item): string => $item->description,
            $receipt->items,
        ));

        $parts = array_values(array_filter(
            [$receipt->merchant, $itemsSummary !== '' ? $itemsSummary : null],
            static fn (?string $part): bool => $part !== null,
        ));

        if ($parts === []) {
            return null;
        }

        $raw = implode(' — ', $parts);

        if (mb_strlen($raw) <= self::MAX_NOTES_LENGTH) {
            return $raw;
        }

        return Str::limit($raw, self::MAX_NOTES_LENGTH - 1, '…');
    }
}
