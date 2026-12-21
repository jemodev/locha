<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\Enums\Currency;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use App\Services\Receipts\ReceiptImageService;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('views the private receipt image, edits and cancels items, reconciles totals, and saves without invoking AI', function (): void {
    Storage::fake('receipts');
    Http::fake();

    $extractorCalled = false;
    app()->instance(ReceiptExtractor::class, new class($extractorCalled) implements ReceiptExtractor
    {
        public function __construct(private bool &$called) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->called = true;

            throw new RuntimeException('Extractor must not be called on edit.');
        }
    });

    $owner = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);

    $expense = Expense::factory()->for($owner)->for($category)->create([
        'amount' => '13.00',
        'currency' => Currency::Usd,
        'spent_on' => '2026-12-14',
        'notes' => 'Compra original',
    ]);

    $imageBytes = file_get_contents(base_path('tests/Fixtures/receipt.jpg'));
    expect($imageBytes)->toBeString();
    $imageKey = resolve(ReceiptImageService::class)->store((string) $imageBytes);

    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $imageKey]);
    ReceiptItem::factory()->for($receipt)->create([
        'position' => 0,
        'description' => 'Harina PAN',
        'quantity' => '2.000',
        'unit_price' => '5.00',
        'discount' => '1.00',
        'line_total' => '9.00',
    ]);
    ReceiptItem::factory()->for($receipt)->create([
        'position' => 1,
        'description' => 'Queso',
        'quantity' => '1.000',
        'unit_price' => '3.00',
        'discount' => null,
        'line_total' => '3.00',
    ]);

    $this->actingAs($owner);

    $page = visit(route('expenses.edit', $expense, false));

    // Reconciliation mismatch alert is visible (12 vs 13, diff 1)
    $page->assertVisible('[data-test="receipt-details-section"]')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 12,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 13,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 1,00')
        ->assertNoJavascriptErrors();

    // Open private image dialog
    $page->click('[data-test="view-receipt-image"]')
        ->assertVisible('[data-test="receipt-image-preview"]')
        ->assertScript('() => { const img = document.querySelector("[data-test=receipt-image-preview]"); return Boolean(img && img.complete && img.naturalWidth > 0); }', true)
        ->keys('', ['Escape']);

    // Edit item and cancel -> restores persisted value
    $page->click('[data-test="toggle-receipt-item-0"]')
        ->fill('[data-test="receipt-item-description-0"]', 'Cambio temporal')
        ->click('[data-test="cancel-receipt-items"]')
        ->assertSeeIn('[data-test="receipt-item-row-0"]', 'Harina PAN');

    // Validation error preserves typed input alongside field error (row stays open on error)
    $page->click('[data-test="toggle-receipt-item-0"]')
        ->fill('[data-test="receipt-item-quantity-0"]', '0')
        ->click('[data-test="save-receipt-items"]')
        ->assertValue('[data-test="receipt-item-quantity-0"]', '0')
        ->assertSee('mayor que 0')
        ->click('[data-test="cancel-receipt-items"]')
        ->assertSeeIn('[data-test="receipt-item-row-0"]', '2.000');

    // Add a third item (auto-opens), then remove it, and update second item line_total from 3.00 to 4.00 (total 13.00 -> alert disappears)
    $page->click('[data-test="add-receipt-item"]')
        ->fill('[data-test="receipt-item-description-2"]', 'Bolsa')
        ->click('[data-test="remove-receipt-item-2"]')
        ->click('[data-test="toggle-receipt-item-1"]')
        ->fill('[data-test="receipt-item-line-total-1"]', '4.00')
        ->assertMissing('[data-test="receipt-reconciliation-alert"]')
        ->click('[data-test="save-receipt-items"]')
        ->assertSee('Productos actualizados.')
        ->assertNoJavascriptErrors();

    // Reload and verify persisted items, unchanged amount, and unchanged photo
    $page->navigate(route('expenses.edit', $expense, false))
        ->assertSeeIn('[data-test="receipt-item-row-0"]', 'Harina PAN')
        ->assertSeeIn('[data-test="receipt-item-row-1"]', '4,00')
        ->assertMissing('[data-test="receipt-reconciliation-alert"]')
        ->assertValue('input[name="amount"]', '13.00')
        ->assertNoJavascriptErrors();

    expect($extractorCalled)->toBeFalse()
        ->and($expense->fresh()?->amount)->toBe('13.00')
        ->and($receipt->fresh()?->image_key)->toBe($imageKey)
        ->and(Storage::disk('receipts')->exists($imageKey))->toBeTrue();
});

it('saves an empty items list while keeping the private receipt image viewable', function (): void {
    Storage::fake('receipts');
    Http::fake();

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create(['currency' => Currency::Usd, 'amount' => '10.00']);
    $imageBytes = (string) file_get_contents(base_path('tests/Fixtures/receipt.jpg'));
    $imageKey = resolve(ReceiptImageService::class)->store($imageBytes);
    $receipt = Receipt::factory()->for($expense)->create(['image_key' => $imageKey]);
    ReceiptItem::factory()->for($receipt)->create(['position' => 0, 'description' => 'Único', 'line_total' => '10.00']);

    $this->actingAs($owner);

    $page = visit(route('expenses.edit', $expense, false));

    $page->click('[data-test="remove-receipt-item-0"]')
        ->assertVisible('[data-test="receipt-items-empty"]')
        ->click('[data-test="save-receipt-items"]')
        ->assertSee('Productos actualizados.')
        ->click('[data-test="view-receipt-image"]')
        ->assertVisible('[data-test="receipt-image-preview"]')
        ->assertNoJavascriptErrors();

    expect(ReceiptItem::query()->where('receipt_id', $receipt->id)->count())->toBe(0)
        ->and(Storage::disk('receipts')->exists($imageKey))->toBeTrue();
});

it('keeps the standard edit form for historical expenses without a receipt', function (): void {
    Http::fake();

    $owner = User::factory()->create();
    $expense = Expense::factory()->for($owner)->create(['notes' => 'Gasto manual histórico']);

    $this->actingAs($owner);

    $page = visit(route('expenses.edit', $expense, false));

    $page->assertSee('Editar gasto')
        ->assertValue('input[name="notes"]', 'Gasto manual histórico')
        ->assertMissing('[data-test="receipt-details-section"]')
        ->assertNoJavascriptErrors();
});
