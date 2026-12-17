<?php

declare(strict_types=1);

use App\Actions\Receipts\ScanReceiptAction;
use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\DataTransferObjects\Receipts\ScanReceiptData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\Expense;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

function bindFakeReceiptExtractor(ReceiptData $receipt, ?ReceiptImageData &$capturedImage = null): void
{
    app()->instance(ReceiptExtractor::class, new class($receipt, $capturedImage) implements ReceiptExtractor
    {
        public function __construct(
            private readonly ReceiptData $receipt,
            private ?ReceiptImageData &$capturedImage,
        ) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->capturedImage = $image;

            return $this->receipt;
        }
    });
}

it('normalizes a valid extraction into prefill data without creating an expense', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 15:00:00', 'America/Caracas'));

    $optica = Category::factory()->create(['name' => 'Óptica', 'slug' => 'optica', 'position' => 1]);
    Category::factory()->create(['name' => 'Salud', 'slug' => 'salud', 'position' => 2]);

    $capturedImage = null;
    bindFakeReceiptExtractor(new ReceiptData(
        total: '1250.75',
        currency: Currency::Ves,
        spentOn: CarbonImmutable::parse('2026-12-10', 'America/Caracas'),
        merchant: 'Automercados Plaza',
        category: 'óptica',
        paymentMethod: PaymentMethod::MobilePayment,
        items: [
            new ReceiptItemData('Harina PAN', '2', '5.00', '1.00', '9.00'),
            new ReceiptItemData('Queso blanco', '1', '3.00', null, '3.00'),
        ],
        lowConfidence: false,
    ), $capturedImage);

    $result = resolve(ScanReceiptAction::class)(new ScanReceiptData('jpeg-bytes', 'image/jpeg'));

    expect($capturedImage)->not->toBeNull()
        ->and($capturedImage?->categoryNames)->toBe(['Óptica', 'Salud'])
        ->and($result->amount)->toBe('1250.75')
        ->and($result->currency)->toBe(Currency::Ves)
        ->and($result->spentOn->format('Y-m-d'))->toBe('2026-12-10')
        ->and($result->categoryId)->toBe($optica->id)
        ->and($result->paymentMethod)->toBe(PaymentMethod::MobilePayment)
        ->and($result->notes)->toBe('Automercados Plaza — Harina PAN, Queso blanco')
        ->and($result->items)->toEqual([
            new ReceiptItemData('Harina PAN', '2', '5.00', '1.00', '9.00'),
            new ReceiptItemData('Queso blanco', '1', '3.00', null, '3.00'),
        ])
        ->and($result->lowConfidence)->toBeFalse()
        ->and(Expense::query()->count())->toBe(0);
});

it('sets categoryId to null when the suggested category does not exist', function (): void {
    Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado']);

    bindFakeReceiptExtractor(new ReceiptData(
        total: '20.00',
        currency: Currency::Usd,
        spentOn: null,
        merchant: null,
        category: 'Mascotas',
        paymentMethod: null,
        items: [],
        lowConfidence: true,
    ));

    $result = resolve(ScanReceiptAction::class)(new ScanReceiptData('bytes', 'image/jpeg'));

    expect($result->categoryId)->toBeNull()
        ->and($result->notes)->toBeNull()
        ->and($result->lowConfidence)->toBeTrue();
});

it('defaults null or future dates to today in America/Caracas', function (?string $extractedDate): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-14 22:30:00', 'America/Caracas'));

    bindFakeReceiptExtractor(new ReceiptData(
        total: '50.00',
        currency: Currency::Usd,
        spentOn: $extractedDate !== null ? CarbonImmutable::parse($extractedDate, 'America/Caracas') : null,
        merchant: 'Farmatodo',
        category: null,
        paymentMethod: null,
        items: [],
        lowConfidence: false,
    ));

    $result = resolve(ScanReceiptAction::class)(new ScanReceiptData('bytes', 'image/jpeg'));

    expect($result->spentOn->format('Y-m-d'))->toBe('2026-12-14')
        ->and($result->notes)->toBe('Farmatodo');
})->with([
    'missing date' => [null],
    'future date' => ['2026-12-15'],
]);

it('builds notes from items only when merchant is absent and truncates long notes to 500 characters', function (): void {
    $manyItems = array_map(
        static fn (int $index): ReceiptItemData => new ReceiptItemData(
            description: "Producto número {$index} con descripción larga",
            quantity: '1',
            unitPrice: '10.00',
            lineTotal: '10.00',
        ),
        range(1, 30),
    );

    bindFakeReceiptExtractor(new ReceiptData(
        total: '300.00',
        currency: Currency::Ves,
        spentOn: null,
        merchant: null,
        category: null,
        paymentMethod: null,
        items: $manyItems,
        lowConfidence: false,
    ));

    $result = resolve(ScanReceiptAction::class)(new ScanReceiptData('bytes', 'image/jpeg'));

    expect($result->notes)->not->toBeNull()
        ->and($result->notes)->toStartWith('Producto número 1')
        ->and(mb_strlen((string) $result->notes))->toBeLessThanOrEqual(500);
});
