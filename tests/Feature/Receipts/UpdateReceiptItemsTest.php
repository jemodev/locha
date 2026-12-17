<?php

declare(strict_types=1);

use App\Actions\Receipts\UpdateReceiptItemsAction;
use App\DataTransferObjects\Receipts\ConfirmedReceiptItemData;
use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\UpdateReceiptItemsData;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Http::fake();
});

it('replaces ordered receipt items without modifying the expense, its rate, its image, or calling the extractor', function (): void {
    Storage::fake('receipts');

    $extractorCalled = false;
    app()->instance(ReceiptExtractor::class, new class($extractorCalled) implements ReceiptExtractor
    {
        public function __construct(private bool &$called) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->called = true;

            throw new RuntimeException('Extractor must not be called.');
        }
    });

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create([
        'amount' => '13.00',
        'exchange_rate' => '36.5000',
        'notes' => 'Nota original',
    ]);
    $imageKey = resolve(ReceiptImageService::class)->store('private-jpeg-bytes');
    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $imageKey]);

    ReceiptItem::factory()->for($receipt)->create([
        'position' => 0,
        'description' => 'Producto viejo',
        'quantity' => '1.000',
        'unit_price' => '10.00',
        'discount' => null,
        'line_total' => '10.00',
    ]);

    $response = $this->actingAs($owner)->put(route('expenses.receipt.items.update', $expense), [
        'items' => [
            [
                'description' => 'Harina PAN',
                'quantity' => '2',
                'unit_price' => '5.00',
                'discount' => '1.00',
                'line_total' => '9.00',
            ],
            [
                'description' => 'Queso',
                'quantity' => '0.500',
                'unit_price' => '6.00',
                'discount' => null,
                'line_total' => '3.00',
            ],
        ],
    ]);

    $response->assertRedirect(route('expenses.edit', $expense));

    $reloadedExpense = Expense::query()->with('receipt.items')->findOrFail($expense->id);

    expect($extractorCalled)->toBeFalse()
        ->and($reloadedExpense->amount)->toBe('13.00')
        ->and($reloadedExpense->exchange_rate)->toBe('36.5000')
        ->and($reloadedExpense->category_id)->toBe($expense->category_id)
        ->and($reloadedExpense->notes)->toBe('Nota original')
        ->and($reloadedExpense->receipt?->image_key)->toBe($imageKey)
        ->and(Storage::disk('receipts')->exists($imageKey))->toBeTrue()
        ->and($reloadedExpense->receipt?->items)->toHaveCount(2)
        ->and($reloadedExpense->receipt?->items[0]->position)->toBe(0)
        ->and($reloadedExpense->receipt?->items[0]->description)->toBe('Harina PAN')
        ->and($reloadedExpense->receipt?->items[0]->discount)->toBe('1.00')
        ->and($reloadedExpense->receipt?->items[1]->position)->toBe(1)
        ->and($reloadedExpense->receipt?->items[1]->description)->toBe('Queso')
        ->and($reloadedExpense->receipt?->items[1]->discount)->toBeNull();
});

it('removes all items when given an empty list while preserving the receipt and private image', function (): void {
    Storage::fake('receipts');

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();
    $imageKey = resolve(ReceiptImageService::class)->store('keep-this-image');
    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $imageKey]);
    ReceiptItem::factory()->for($receipt)->create(['position' => 0]);

    $this->actingAs($owner)
        ->put(route('expenses.receipt.items.update', $expense), ['items' => []])
        ->assertRedirect(route('expenses.edit', $expense));

    expect(Receipt::query()->whereKey($receipt->id)->exists())->toBeTrue()
        ->and(ReceiptItem::query()->where('receipt_id', $receipt->id)->count())->toBe(0)
        ->and(Storage::disk('receipts')->exists($imageKey))->toBeTrue();
});

it('rejects omitted items, invalid fields, foreign ids, image fields, and expense fields without modifying data', function (array $payload, string $expectedError): void {
    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();
    $receipt = Receipt::factory()->for($expense)->create();
    ReceiptItem::factory()->for($receipt)->create([
        'position' => 0,
        'description' => 'Intacto',
    ]);

    $this->actingAs($owner)
        ->put(route('expenses.receipt.items.update', $expense), $payload)
        ->assertSessionHasErrors($expectedError);

    expect($receipt->fresh()?->items->pluck('description')->all())->toBe(['Intacto']);
})->with([
    'missing items' => [[], 'items'],
    'zero quantity' => [['items' => [['description' => 'Pan', 'quantity' => '0', 'unit_price' => '1.00', 'line_total' => '0.00']]], 'items.0.quantity'],
    'foreign item id' => [['items' => [['id' => 999, 'description' => 'Pan', 'quantity' => '1', 'unit_price' => '1.00', 'line_total' => '1.00']]], 'items.0.id'],
    'item category' => [['items' => [['description' => 'Pan', 'quantity' => '1', 'unit_price' => '1.00', 'line_total' => '1.00', 'category_id' => 1]]], 'items.0.category_id'],
    'image_key attempt' => [['items' => [], 'image_key' => 'receipts/hack.jpg'], 'image_key'],
    'expense amount attempt' => [['items' => [], 'amount' => '999.00'], 'amount'],
]);

it('blocks intruders, guests, unverified users, and expenses without a receipt', function (): void {
    $owner = User::factory()->create();
    $intruder = User::factory()->create();
    $unverified = User::factory()->unverified()->create();

    $expense = Expense::factory()->for($owner)->create();
    $receipt = Receipt::factory()->for($expense)->create();
    ReceiptItem::factory()->for($receipt)->create(['position' => 0, 'description' => 'Original']);

    $expenseWithoutReceipt = Expense::factory()->for($owner)->create();
    $unverifiedExpense = Expense::factory()->for($unverified)->create();
    Receipt::factory()->for($unverifiedExpense)->create();

    $this->put(route('expenses.receipt.items.update', $expense), ['items' => []])
        ->assertRedirect(route('login'));

    $this->actingAs($intruder)
        ->put(route('expenses.receipt.items.update', $expense), ['items' => []])
        ->assertForbidden();

    $this->actingAs($unverified)
        ->put(route('expenses.receipt.items.update', $unverifiedExpense), ['items' => []])
        ->assertRedirect(route('verification.notice'));

    $this->actingAs($owner)
        ->put(route('expenses.receipt.items.update', $expenseWithoutReceipt), ['items' => []])
        ->assertNotFound();

    expect($receipt->fresh()?->items->pluck('description')->all())->toBe(['Original'])
        ->and($expenseWithoutReceipt->fresh()?->receipt)->toBeNull();
});

it('rolls back cleanly if item creation fails mid-write', function (): void {
    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create();
    $receipt = Receipt::factory()->for($expense)->create();
    ReceiptItem::factory()->for($receipt)->create([
        'position' => 0,
        'description' => 'Persistente',
    ]);

    $listener = static function (ReceiptItem $item): void {
        if ($item->position === 1) {
            throw new RuntimeException('Simulated DB failure on second item');
        }
    };

    ReceiptItem::creating($listener);

    try {
        expect(fn (): Receipt => resolve(UpdateReceiptItemsAction::class)(
            $expense,
            new UpdateReceiptItemsData([
                new ConfirmedReceiptItemData('Primero', '1', '5.00', null, '5.00'),
                new ConfirmedReceiptItemData('Segundo', '1', '5.00', null, '5.00'),
            ]),
        ))->toThrow(RuntimeException::class);
    } finally {
        ReceiptItem::flushEventListeners();
    }

    expect($receipt->fresh()?->items->pluck('description')->all())->toBe(['Persistente']);
});
