<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptImageData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use App\Models\ExchangeRate;
use App\Models\Expense;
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

it('opens an accessible bottom sheet with camera and gallery options, privacy notice, cancel focus return, and direct input activation', function (): void {
    $this->seed(CategorySeeder::class);
    $today = now()->toDateString();
    ExchangeRate::factory()->bcv()->create(['date' => $today, 'rate' => '36.5000']);
    Http::fake();

    $this->actingAs(User::factory()->premium()->create());

    // Mobile 390x844
    $mobile = visit('/')->resize(390, 844);

    // Privacy notice lives inside the sheet, not cluttering the closed header
    $mobile->assertMissing('[data-test="scan-receipt-sheet"]')
        ->assertMissing('[data-test="scan-receipt-privacy"]')
        ->assertPresent('[data-test="scan-receipt-camera-input"]')
        ->assertPresent('[data-test="scan-receipt-gallery-input"]')
        ->assertScript('() => document.querySelector("[data-test=scan-receipt-camera-input]")?.getAttribute("capture")', 'environment')
        ->assertScript('() => document.querySelector("[data-test=scan-receipt-camera-input]")?.getAttribute("accept")', 'image/*')
        ->assertScript('() => !document.querySelector("[data-test=scan-receipt-gallery-input]")?.hasAttribute("capture")', true)
        ->assertScript('() => document.querySelector("[data-test=scan-receipt-gallery-input]")?.getAttribute("accept")', 'image/*')
        ->assertScript('() => !document.querySelector("[data-test=scan-receipt-camera-input]")?.closest("[data-slot=sheet-content]")', true)
        ->assertScript('() => !document.querySelector("[data-test=scan-receipt-gallery-input]")?.closest("[data-slot=sheet-content]")', true);

    // Open sheet, verify title, options, privacy notice linked to dialog and options, and no overflow
    $mobile->click('[data-test="scan-receipt-button"]')
        ->assertVisible('[data-test="scan-receipt-sheet"]')
        ->assertSeeIn('[data-test="scan-receipt-sheet"]', 'Escanear factura')
        ->assertSeeIn('[data-test="scan-receipt-sheet"]', 'Tomar una foto')
        ->assertSeeIn('[data-test="scan-receipt-sheet"]', 'Elegir de la galería')
        ->assertSeeIn('[data-test="scan-receipt-sheet"]', 'Cancelar')
        ->assertSeeIn(
            '[data-test="scan-receipt-privacy"]',
            'La foto se envía a un proveedor de IA para leerla y se conserva de forma privada al guardar el gasto.',
        )
        ->assertScript('() => {
            const sheet = document.querySelector("[data-test=scan-receipt-sheet]");
            const privacy = document.querySelector("[data-test=scan-receipt-privacy]");
            const cameraBtn = document.querySelector("[data-test=scan-receipt-camera-option]");
            const galleryBtn = document.querySelector("[data-test=scan-receipt-gallery-option]");
            if (!sheet || !privacy?.id || !cameraBtn || !galleryBtn) return false;
            const hasDesc = (el) => (el.getAttribute("aria-describedby") ?? "").split(/\s+/).includes(privacy.id);
            return hasDesc(sheet)
                && hasDesc(cameraBtn)
                && hasDesc(galleryBtn)
                && document.documentElement.scrollWidth <= window.innerWidth;
        }', true)
        ->screenshot(filename: 'scan-sheet-mobile');

    // Canceling closes sheet, keeps manual data, and restores focus to trigger button
    $mobile->click('[data-test="scan-receipt-cancel"]')
        ->assertMissing('[data-test="scan-receipt-sheet"]')
        ->assertScript('() => document.activeElement === document.querySelector("[data-test=scan-receipt-button]")', true);

    // Escape closes sheet and restores focus to trigger button
    $mobile->keys('[data-test="scan-receipt-button"]', ['Enter'])
        ->assertVisible('[data-test="scan-receipt-sheet"]')
        ->keys('[data-test="scan-receipt-sheet"]', ['Escape'])
        ->assertMissing('[data-test="scan-receipt-sheet"]')
        ->assertScript('() => document.activeElement === document.querySelector("[data-test=scan-receipt-button]")', true);

    // Verify direct synchronous click on camera & gallery inputs while closing the sheet without unmounting them
    $mobile->script('() => {
        window.__clickedInputs = [];
        for (const selector of ["[data-test=scan-receipt-camera-input]", "[data-test=scan-receipt-gallery-input]"]) {
            const input = document.querySelector(selector);
            if (!input) continue;
            const testId = input.dataset.test;
            input.click = () => {
                window.__clickedInputs.push(testId);
            };
        }
        return true;
    }');

    $mobile->click('[data-test="scan-receipt-button"]')
        ->click('[data-test="scan-receipt-camera-option"]')
        ->assertMissing('[data-test="scan-receipt-sheet"]')
        ->assertPresent('[data-test="scan-receipt-camera-input"]')
        ->assertScript('() => window.__clickedInputs', ['scan-receipt-camera-input']);

    $mobile->click('[data-test="scan-receipt-button"]')
        ->click('[data-test="scan-receipt-gallery-option"]')
        ->assertMissing('[data-test="scan-receipt-sheet"]')
        ->assertPresent('[data-test="scan-receipt-gallery-input"]')
        ->assertScript('() => window.__clickedInputs', ['scan-receipt-camera-input', 'scan-receipt-gallery-input'])
        ->assertNoJavascriptErrors();

    // Desktop 1280x800 visual check & no overflow
    $desktop = visit('/')->resize(1280, 800);
    $desktop->click('[data-test="scan-receipt-button"]')
        ->assertVisible('[data-test="scan-receipt-sheet"]')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->screenshot(filename: 'scan-sheet-desktop')
        ->assertNoJavascriptErrors();

    expect(Expense::query()->count())->toBe(0)
        ->and(Receipt::query()->count())->toBe(0)
        ->and(ReceiptItem::query()->count())->toBe(0);
});

it('scans through both camera and gallery inputs, preserves data on cancel, retries after failure, and allows reselecting the same file', function (): void {
    $this->seed(CategorySeeder::class);
    $today = now()->toDateString();
    ExchangeRate::factory()->bcv()->create(['date' => $today, 'rate' => '36.5000']);
    Http::fake();

    $calls = 0;
    app()->instance(ReceiptExtractor::class, new class($today, $calls) implements ReceiptExtractor
    {
        public function __construct(
            private readonly string $date,
            private int &$calls,
        ) {}

        public function extract(ReceiptImageData $image): ReceiptData
        {
            $this->calls++;

            if ($this->calls === 1) {
                throw new ReceiptUnreadableException('Provider failed');
            }

            return new ReceiptData(
                total: $this->calls === 2 ? '11.00' : '22.00',
                currency: Currency::Usd,
                spentOn: CarbonImmutable::parse($this->date, 'America/Caracas'),
                merchant: 'Comercio Local',
                category: 'Mercado',
                paymentMethod: PaymentMethod::Cash,
                items: [
                    new ReceiptItemData('Producto '.$this->calls, '1', $this->calls === 2 ? '11.00' : '22.00', null, $this->calls === 2 ? '11.00' : '22.00'),
                ],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs(User::factory()->premium()->create());

    $page = visit('/');

    // Enter manual values first
    $page->fill('amount', '55.00')
        ->fill('notes', 'Gasto manual');

    // Open and cancel sheet -> manual values preserved, zero scans
    $page->click('[data-test="scan-receipt-button"]')
        ->click('[data-test="scan-receipt-cancel"]')
        ->assertValue('input[name="amount"]', '55.00')
        ->assertValue('textarea[name="notes"]', 'Gasto manual');

    expect($calls)->toBe(0);

    // First attempt via camera fails -> visible single alert, preserves data
    $page->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertSeeIn('[data-test="scan-receipt-error"]', 'No pudimos leer la factura. Anótala a mano.')
        ->assertValue('input[name="amount"]', '55.00')
        ->assertValue('textarea[name="notes"]', 'Gasto manual')
        ->assertScript('() => {
            const err = document.querySelector("[data-test=scan-receipt-error]");
            const toastMatches = [...document.querySelectorAll("[data-sonner-toast]")]
                .filter((t) => t.textContent.includes("No pudimos leer la factura")).length;
            return err?.getAttribute("role") === "alert" && toastMatches === 0;
        }', true);

    // Retry with the exact same file via camera -> succeeds and clears error
    $page->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertValue('input[name="amount"]', '11.00')
        ->assertScript('() => document.querySelector("[data-test=scan-receipt-error]")?.textContent?.trim()', '');

    // Select the exact same file via gallery -> succeeds with fresh scan data
    $page->attach('[data-test="scan-receipt-gallery-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertValue('input[name="amount"]', '22.00')
        ->assertNoJavascriptErrors();

    expect($calls)->toBe(3)
        ->and(Expense::query()->count())->toBe(0)
        ->and(Storage::disk('receipts')->allFiles())->toBeEmpty();
});
