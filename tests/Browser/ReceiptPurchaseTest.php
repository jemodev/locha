<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('completes the full purchase journey across Anotar, Gastos, Edit, and Month without duplicating totals', function (): void {
    Config::set('locha.receipts.enabled', true);
    Storage::fake('receipts');
    Http::fake();

    $this->seed(CategorySeeder::class);
    $today = now()->toDateString();
    $month = now()->format('Y-m');
    ExchangeRate::factory()->bcv()->create(['date' => $today, 'rate' => '36.5000']);

    $user = User::factory()->premium()->create();
    $salud = Category::query()->where('slug', 'salud')->firstOrFail();

    // Control expense without receipt in the same month
    Expense::factory()->for($user)->for($salud)->create([
        'amount' => '7.00',
        'currency' => Currency::Usd,
        'exchange_rate' => '36.5000',
        'amount_usd' => '7.00',
        'spent_on' => $today,
        'notes' => 'Control sin factura',
    ]);

    $scanCount = 0;
    app()->instance(ReceiptExtractor::class, new class($today, $scanCount) implements ReceiptExtractor
    {
        public function __construct(
            private readonly string $date,
            private int &$scanCount,
        ) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->scanCount++;

            return new ReceiptData(
                total: '12.00',
                currency: Currency::Usd,
                spentOn: CarbonImmutable::parse($this->date, 'America/Caracas'),
                merchant: 'Automercados Plaza',
                category: 'Mercado',
                paymentMethod: PaymentMethod::Card,
                items: [
                    new ReceiptItemData('Harina PAN', '1', '5.00', '1.00', '9.00'),
                    new ReceiptItemData('Galletas', '1', '3.00', null, '3.00'),
                ],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs($user);

    $page = visit('/');

    // Scan, edit quantity (1 -> 2), remove Galletas, add Queso (3.00)
    $page->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertVisible('[data-test="receipt-items-editor"]')
        ->click('[data-test="toggle-receipt-item-0"]')
        ->fill('[data-test="receipt-item-quantity-0"]', '2')
        ->click('[data-test="remove-receipt-item-1"]')
        ->click('[data-test="add-receipt-item"]')
        ->fill('[data-test="receipt-item-description-1"]', 'Queso')
        ->fill('[data-test="receipt-item-quantity-1"]', '1')
        ->fill('[data-test="receipt-item-unit-price-1"]', '3.00')
        ->fill('[data-test="receipt-item-line-total-1"]', '3.00')
        ->assertMissing('[data-test="receipt-reconciliation-alert"]')
        ->fill('amount', '13.00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 12,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 13,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 1,00')
        ->click('[data-test="save-expense"]')
        ->assertMissing('[data-test="receipt-items-editor"]')
        ->assertNoJavascriptErrors();

    $scannedExpense = Expense::query()
        ->where('user_id', $user->id)
        ->where('amount', '13.00')
        ->with('receipt.items')
        ->sole();

    $originalImageKey = $scannedExpense->receipt?->image_key;
    expect($scanCount)->toBe(1)
        ->and($originalImageKey)->toBeString();

    // Visit Gastos and verify both expenses appear
    $page->navigate(route('expenses.index', ['month' => $month], false))
        ->assertSee('13,00')
        ->assertSee('7,00')
        ->assertNoJavascriptErrors();

    // Visit Edit of the scanned expense and check items, image, and mismatch alert
    $page->navigate(route('expenses.edit', $scannedExpense, false))
        ->assertSeeIn('[data-test="receipt-item-row-0"]', 'Harina PAN')
        ->assertSeeIn('[data-test="receipt-item-row-0"]', '2.000')
        ->assertSeeIn('[data-test="receipt-item-row-1"]', 'Queso')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 12,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 13,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 1,00')
        ->click('[data-test="view-receipt-image"]')
        ->assertVisible('[data-test="receipt-image-preview"]')
        ->assertScript('() => { const img = document.querySelector("[data-test=receipt-image-preview]"); return Boolean(img && img.complete && img.naturalWidth > 0); }', true)
        ->keys('', ['Escape']);

    // Visit Month summary: USD 13 + USD 7 = USD 20,00 (counts 13 once, not 12)
    $page->navigate(route('expenses.month', ['month' => $month], false))
        ->assertSee('20,00')
        ->assertSee('13,00')
        ->assertSee('7,00')
        ->assertNoJavascriptErrors();

    // Correct item detail from 12 to 13, save, reload -> alert gone, same image, same scan count, same month total
    $page->navigate(route('expenses.edit', $scannedExpense, false))
        ->click('[data-test="toggle-receipt-item-1"]')
        ->fill('[data-test="receipt-item-line-total-1"]', '4.00')
        ->assertMissing('[data-test="receipt-reconciliation-alert"]')
        ->click('[data-test="save-receipt-items"]')
        ->assertSee('Productos actualizados.')
        ->navigate(route('expenses.edit', $scannedExpense, false))
        ->assertMissing('[data-test="receipt-reconciliation-alert"]')
        ->assertSeeIn('[data-test="receipt-item-row-1"]', '4,00')
        ->navigate(route('expenses.month', ['month' => $month], false))
        ->assertSee('20,00')
        ->assertNoJavascriptErrors();

    expect($scanCount)->toBe(1)
        ->and($scannedExpense->fresh()?->receipt?->image_key)->toBe($originalImageKey);
});
