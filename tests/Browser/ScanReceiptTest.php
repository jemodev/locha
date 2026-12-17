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
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use Carbon\CarbonImmutable;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Config::set('locha.receipts.enabled', true);
});

it('prefills the record form from a scanned receipt and saves only when submitted', function (): void {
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
                total: '365.00',
                currency: Currency::Ves,
                spentOn: CarbonImmutable::parse($this->date, 'America/Caracas'),
                merchant: 'Automercados Plaza',
                category: 'Mercado',
                paymentMethod: PaymentMethod::MobilePayment,
                items: [
                    new ReceiptItemData('Harina PAN', '1', '120.00', null, '120.00'),
                    new ReceiptItemData('Queso', '1', '245.00', null, '245.00'),
                ],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs($user);

    $page = visit('/');

    $page->assertSee('Escanear factura')
        ->assertSeeIn('[data-test="scan-receipt-privacy"]', 'La foto se envía a un proveedor de IA externo para leerla y no se guarda.')
        ->attach('[data-test="scan-receipt-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertValue('input[name="amount"]', '365.00')
        ->assertValue('input[name="notes"]', 'Automercados Plaza — Harina PAN, Queso')
        ->assertMissing('[data-test="low-confidence-alert"]')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(0);

    $page->click('[data-test="save-expense"]')
        ->assertSee('365,00')
        ->assertNoJavascriptErrors();

    $this->assertDatabaseHas('expenses', [
        'user_id' => $user->id,
        'amount' => 365.00,
        'currency' => 'VES',
        'category_id' => $mercado->id,
        'payment_method' => 'mobile_payment',
        'notes' => 'Automercados Plaza — Harina PAN, Queso',
    ]);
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

    $page->attach('[data-test="scan-receipt-input"]', base_path('tests/Fixtures/receipt.jpg'))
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
        ->attach('[data-test="scan-receipt-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertSee('No pudimos leer la factura. Anótala a mano.')
        ->assertValue('input[name="amount"]', '99.00')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(0);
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
