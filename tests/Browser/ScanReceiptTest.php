<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\PendingReceiptImageDeletion;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

beforeEach(function (): void {
    Config::set('locha.receipts.enabled', true);
    Storage::fake('receipts');
});

it('shows updated privacy notice, reviews five item fields, supports cancel, and confirms edited items with mismatch allowed', function (): void {
    $this->seed(CategorySeeder::class);
    $today = now()->toDateString();
    ExchangeRate::factory()->bcv()->create(['date' => $today, 'rate' => '36.5000']);
    Http::fake();

    $user = User::factory()->premium()->create();
    $mercado = Category::query()->where('name', 'Mercado')->firstOrFail();

    app()->instance(ReceiptExtractor::class, new readonly class($today) implements ReceiptExtractor
    {
        public function __construct(private string $date) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            return new ReceiptData(
                total: '13.00',
                currency: Currency::Usd,
                spentOn: CarbonImmutable::parse($this->date, 'America/Caracas'),
                merchant: 'Automercados Plaza',
                category: 'Mercado',
                paymentMethod: PaymentMethod::MobilePayment,
                items: [
                    new ReceiptItemData('Harina PAN', '2', '5.00', '1.00', '9.00'),
                    new ReceiptItemData('Queso', '1', '3.00', null, '3.00'),
                ],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs($user);

    $page = visit('/');

    $page->assertSee('Escanear factura')
        ->click('[data-test="scan-receipt-button"]')
        ->assertSeeIn(
            '[data-test="scan-receipt-privacy"]',
            'La foto se envía a un proveedor de IA para leerla y se conserva de forma privada al guardar el gasto.',
        )
        ->click('[data-test="scan-receipt-cancel"]')
        ->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertValue('input[name="amount"]', '13.00')
        ->assertValue('[name="notes"]', 'Automercados Plaza — Harina PAN, Queso')
        ->assertVisible('[data-test="receipt-items-editor"]')
        ->click('[data-test="toggle-receipt-item-0"]')
        ->assertValue('[data-test="receipt-item-description-0"]', 'Harina PAN')
        ->assertValue('[data-test="receipt-item-quantity-0"]', '2')
        ->assertValue('[data-test="receipt-item-unit-price-0"]', '5.00')
        ->assertValue('[data-test="receipt-item-discount-0"]', '1.00')
        ->assertValue('[data-test="receipt-item-line-total-0"]', '9.00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 12,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 13,00')
        ->assertSeeIn('[data-test="receipt-reconciliation-alert"]', 'USD 1,00')
        ->assertMissing('[data-test="low-confidence-alert"]')
        ->assertNoJavascriptErrors();

    // Before confirming: nothing persisted
    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(ReceiptItem::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty();

    // Cancel discards the draft without persisting anything
    $page->click('[data-test="cancel-receipt-draft"]')
        ->assertMissing('[data-test="receipt-items-editor"]')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty();

    // Scan again, remove second item, add a new item, and confirm even with total mismatch
    $page->attach('[data-test="scan-receipt-gallery-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertVisible('[data-test="receipt-items-editor"]')
        ->click('[data-test="remove-receipt-item-1"]')
        ->click('[data-test="add-receipt-item"]')
        ->fill('[data-test="receipt-item-description-1"]', 'Café')
        ->fill('[data-test="receipt-item-quantity-1"]', '1')
        ->fill('[data-test="receipt-item-unit-price-1"]', '3.00')
        ->fill('[data-test="receipt-item-line-total-1"]', '3.00')
        ->click('[data-test="save-expense"]')
        ->assertSee('13,00')
        ->assertMissing('[data-test="receipt-items-editor"]')
        ->assertNoJavascriptErrors();

    $expense = Expense::query()->with('receipt.items')->sole();

    expect($expense->user_id)->toBe($user->id)
        ->and($expense->amount)->toBe('13.00')
        ->and($expense->category_id)->toBe($mercado->id)
        ->and($expense->receipt)->not->toBeNull()
        ->and($expense->receipt?->items->pluck('description')->all())->toBe(['Harina PAN', 'Café'])
        ->and(Storage::disk('receipts')->allFiles())->toBe([$expense->receipt?->image_key]);
});

it('does not enqueue a scanned receipt expense into offline queue when going offline before save', function (): void {
    $this->seed(CategorySeeder::class);
    $today = now()->toDateString();
    ExchangeRate::factory()->bcv()->create(['date' => $today, 'rate' => '36.5000']);
    Http::fake();

    app()->instance(ReceiptExtractor::class, new readonly class($today) implements ReceiptExtractor
    {
        public function __construct(private string $date) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            return new ReceiptData(
                total: '20.00',
                currency: Currency::Usd,
                spentOn: CarbonImmutable::parse($this->date, 'America/Caracas'),
                merchant: 'Farmatodo',
                category: 'Salud',
                paymentMethod: PaymentMethod::Card,
                items: [new ReceiptItemData('Vitamina C', '1', '20.00', null, '20.00')],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs(User::factory()->premium()->create());

    $page = visit('/');

    $page->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertVisible('[data-test="receipt-items-editor"]');

    $page->offline();

    $page->assertDisabled('[data-test="save-expense"]')
        ->assertSee('Requiere conexión')
        ->assertVisible('[data-test="receipt-items-editor"]')
        ->assertNoJavascriptErrors();

    $page->online();

    $page->assertEnabled('[data-test="save-expense"]')
        ->click('[data-test="save-expense"]')
        ->assertMissing('[data-test="receipt-items-editor"]')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(1)
        ->and(Receipt::query()->count())->toBe(1)
        ->and(Storage::disk('receipts')->allFiles())->toHaveCount(1);
});

it('shows the low confidence warning until the expense is saved', function (): void {
    $this->seed(CategorySeeder::class);
    $today = now()->toDateString();
    ExchangeRate::factory()->bcv()->create(['date' => $today, 'rate' => '36.5000']);
    Http::fake();

    app()->instance(ReceiptExtractor::class, new readonly class($today) implements ReceiptExtractor
    {
        public function __construct(private string $date) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            return new ReceiptData(
                total: '20.00',
                currency: Currency::Usd,
                spentOn: CarbonImmutable::parse($this->date, 'America/Caracas'),
                merchant: 'Farmatodo',
                category: 'Salud',
                paymentMethod: PaymentMethod::Card,
                items: [],
                lowConfidence: true,
            );
        }
    });

    $this->actingAs(User::factory()->premium()->create());

    $page = visit('/');

    $page->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertSeeIn('[data-test="low-confidence-alert"]', 'Revisa los datos con cuidado')
        ->assertValue('input[name="amount"]', '20.00')
        ->click('[data-test="save-expense"]')
        ->assertMissing('[data-test="low-confidence-alert"]')
        ->assertNoJavascriptErrors();
});

it('shows an error toast and keeps existing form values when reading fails', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();

    app()->instance(ReceiptExtractor::class, new class implements ReceiptExtractor
    {
        public function extract(ReceiptImageData $image): ReceiptData
        {
            throw new ReceiptUnreadableException('Provider failed');
        }
    });

    $this->actingAs(User::factory()->premium()->create());

    $page = visit('/');

    $page->fill('amount', '99.00')
        ->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertSee('No pudimos leer la factura. Anótala a mano.')
        ->assertValue('input[name="amount"]', '99.00')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(ReceiptItem::query()->count())->toBe(0)
        ->and(PendingReceiptImageDeletion::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty();
});

it('disables the scan receipt button when offline', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->premium()->create());

    $page = visit('/');
    $page->assertSee('Totales del mes por renglón')
        ->assertEnabled('[data-test="scan-receipt-button"]');

    $page->offline();

    $page->assertDisabled('[data-test="scan-receipt-button"]')
        ->assertNoJavascriptErrors();
});

it('hides the scan receipt button for non-premium users', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->create());

    $page = visit('/');
    $page->assertSee('Totales del mes por renglón')
        ->assertMissing('[data-test="scan-receipt-button"]')
        ->assertNoJavascriptErrors();
});
