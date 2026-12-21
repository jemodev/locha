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
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Receipts\ReceiptExtractor;
use App\Services\Receipts\ReceiptImageService;
use Carbon\CarbonImmutable;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('links ExpenseFields errors with unique stable IDs and aria-invalid only when invalid on Anotar', function (): void {
    $this->seed(CategorySeeder::class);
    ExchangeRate::factory()->bcv()->create(['date' => now()->toDateString(), 'rate' => '36.5000']);
    Http::fake();
    $this->actingAs(User::factory()->create());

    $desktop = visit('/');

    $desktop->assertScript('() => {
        const ids = [...document.querySelectorAll("[id]")].map((el) => el.id);
        return new Set(ids).size === ids.length;
    }', true)
        ->assertScript('() => !document.querySelector("#amount")?.hasAttribute("aria-invalid")', true)
        ->assertScript('() => !document.querySelector("#desktop-method")?.hasAttribute("aria-invalid")', true)
        ->assertScript('() => !document.querySelector("#notes")?.hasAttribute("aria-invalid")', true)
        ->click('[data-test="save-expense"]')
        ->assertSee('El campo monto es obligatorio.')
        ->assertScript('() => document.querySelector("#amount")?.getAttribute("aria-invalid")', 'true')
        ->assertScript('() => document.querySelector("#desktop-method")?.getAttribute("aria-invalid")', 'true')
        ->assertScript('() => !document.querySelector("#notes")?.hasAttribute("aria-invalid")', true)
        ->assertScript('() => {
            const ids = [...document.querySelectorAll("[id]")].map((el) => el.id);
            if (new Set(ids).size !== ids.length) return false;

            const resolvesWithText = (el) => {
                const raw = el?.getAttribute("aria-describedby") ?? "";
                const tokens = raw.split(/\s+/).filter(Boolean);
                if (tokens.length === 0) return false;
                return tokens.every((id) => {
                    const node = document.getElementById(id);
                    return Boolean(node && node.textContent.trim().length > 0);
                });
            };

            const amount = document.querySelector("#amount");
            const desktopMethod = document.querySelector("#desktop-method");
            const categoryGroup = document.querySelector("[data-test=category-button]")?.closest("[role=group]");
            const methodGroup = document.querySelector("[data-test=payment-method-button]")?.closest("[role=group]");

            if (!categoryGroup || !methodGroup) return false;
            if (!categoryGroup.getAttribute("aria-labelledby") || !methodGroup.getAttribute("aria-labelledby")) return false;
            if (categoryGroup.hasAttribute("aria-invalid") || methodGroup.hasAttribute("aria-invalid")) return false;

            const desktopMethodDesc = desktopMethod?.getAttribute("aria-describedby") ?? "";
            const mobileMethodDesc = methodGroup.getAttribute("aria-describedby") ?? "";
            if (desktopMethodDesc === mobileMethodDesc) return false;

            return resolvesWithText(amount)
                && resolvesWithText(desktopMethod)
                && resolvesWithText(categoryGroup)
                && resolvesWithText(methodGroup);
        }', true)
        ->fill('amount', '15,00')
        ->click('Mercado')
        ->select('#desktop-method', 'cash')
        ->click('[data-test="save-expense"]')
        ->assertSee('Gasto guardado.')
        ->assertScript('() => !document.querySelector("#amount")?.hasAttribute("aria-invalid")', true)
        ->assertScript('() => !document.querySelector("#desktop-method")?.hasAttribute("aria-invalid")', true)
        ->assertScript('() => !document.querySelector("#amount")?.getAttribute("aria-describedby")', true)
        ->assertScript('() => !document.querySelector("#desktop-method")?.getAttribute("aria-describedby")', true)
        ->assertNoJavascriptErrors();

    $mobile = visit('/')->on()->mobile();

    $mobile->click('[data-test="save-expense"]')
        ->assertSee('El campo monto es obligatorio.')
        ->assertScript('() => {
            const methodGroup = document.querySelector("[data-test=payment-method-button]")?.closest("[role=group]");
            if (!methodGroup) return false;
            const describedBy = methodGroup.getAttribute("aria-describedby") ?? "";
            const tokens = describedBy.split(/\s+/).filter(Boolean);
            if (tokens.length === 0) return false;
            const errorEl = document.getElementById(tokens[0]);
            if (!errorEl) return false;
            const rect = errorEl.getBoundingClientRect();
            return rect.width > 0 && rect.height > 0 && errorEl.textContent.trim().length > 0;
        }', true)
        ->assertNoJavascriptErrors();
});

it('links ReceiptItemsEditor errors across multiple rows and manages focus without stealing on load or edit', function (): void {
    Storage::fake('receipts');
    Http::fake();

    $owner = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-14', 'rate' => '36.5000']);

    $expense = Expense::factory()->for($owner)->for($category)->create([
        'amount' => '13.00',
        'currency' => Currency::Usd,
        'spent_on' => '2026-12-14',
        'notes' => 'Compra original',
    ]);

    $imageBytes = (string) file_get_contents(base_path('tests/Fixtures/receipt.jpg'));
    $imageKey = resolve(ReceiptImageService::class)->store($imageBytes);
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
        'unit_price' => '4.00',
        'discount' => null,
        'line_total' => '4.00',
    ]);

    $this->actingAs($owner);

    $page = visit(route('expenses.edit', $expense, false));

    // Must not steal focus on load
    $page->assertScript('() => {
        const editor = document.querySelector("[data-test=receipt-items-editor]");
        return editor !== null && !editor.contains(document.activeElement);
    }', true);

    // Editor group links heading and preserves sum helper in aria-describedby
    $page->assertScript('() => {
        const editor = document.querySelector("[data-test=receipt-items-editor]");
        const sumEl = document.querySelector("[data-test=receipt-items-sum]")?.closest("[id]");
        if (!editor || editor.getAttribute("role") !== "group" || !sumEl?.id) return false;
        const describedBy = (editor.getAttribute("aria-describedby") ?? "").split(/\s+/).filter(Boolean);
        return Boolean(editor.getAttribute("aria-labelledby")) && describedBy.includes(sumEl.id);
    }', true);

    // ExpenseFields error on Edit
    $page->fill('amount', '')
        ->click('[data-test="update-expense"]')
        ->assertSee('El campo monto es obligatorio.')
        ->assertScript('() => {
            const amount = document.querySelector("#amount");
            if (!amount || amount.getAttribute("aria-invalid") !== "true") return false;
            const desc = amount.getAttribute("aria-describedby") ?? "";
            const target = document.getElementById(desc);
            return Boolean(target && target.textContent.trim().length > 0);
        }', true)
        ->fill('amount', '13.00');

    // Multi-row validation errors in ReceiptItemsEditor (rows start collapsed; open on demand)
    $page->click('[data-test="toggle-receipt-item-0"]')
        ->click('[data-test="toggle-receipt-item-1"]')
        ->fill('[data-test="receipt-item-quantity-0"]', '0')
        ->fill('[data-test="receipt-item-description-1"]', '')
        ->click('[data-test="save-receipt-items"]')
        ->assertSee('mayor que 0')
        ->assertScript('() => {
            const ids = [...document.querySelectorAll("[id]")].map((el) => el.id);
            if (new Set(ids).size !== ids.length) return false;

            const qty0 = document.querySelector("[data-test=receipt-item-quantity-0]");
            const desc0 = document.querySelector("[data-test=receipt-item-description-0]");
            const desc1 = document.querySelector("[data-test=receipt-item-description-1]");
            const qty1 = document.querySelector("[data-test=receipt-item-quantity-1]");

            const hasLinkedError = (el) => {
                if (!el || el.getAttribute("aria-invalid") !== "true") return false;
                const target = document.getElementById(el.getAttribute("aria-describedby") ?? "");
                return Boolean(target && target.textContent.trim().length > 0);
            };

            return hasLinkedError(qty0)
                && hasLinkedError(desc1)
                && !desc0?.hasAttribute("aria-invalid")
                && !qty1?.hasAttribute("aria-invalid")
                && qty0.getAttribute("aria-describedby") !== desc1.getAttribute("aria-describedby");
        }', true);

    // Fix row 0 only -> row 0 clears ARIA error while row 1 remains linked
    $page->fill('[data-test="receipt-item-quantity-0"]', '2')
        ->click('[data-test="save-receipt-items"]')
        ->assertDontSee('mayor que 0')
        ->assertScript('() => {
            const qty0 = document.querySelector("[data-test=receipt-item-quantity-0]");
            const desc1 = document.querySelector("[data-test=receipt-item-description-1]");
            const desc1Error = document.getElementById(desc1?.getAttribute("aria-describedby") ?? "");
            return !qty0?.hasAttribute("aria-invalid")
                && !qty0?.getAttribute("aria-describedby")
                && desc1?.getAttribute("aria-invalid") === "true"
                && Boolean(desc1Error && desc1Error.textContent.trim().length > 0);
        }', true);

    // Cancel clears all errors
    $page->click('[data-test="cancel-receipt-items"]')
        ->click('[data-test="toggle-receipt-item-1"]')
        ->assertScript('() => {
            const desc1 = document.querySelector("[data-test=receipt-item-description-1]");
            return !desc1?.hasAttribute("aria-invalid") && !desc1?.getAttribute("aria-describedby");
        }', true)
        ->click('[data-test="toggle-receipt-item-1"]');

    // Keyboard focus: Add opens new row and focuses its description input
    $page->script('document.querySelector("[data-test=add-receipt-item]").focus()');
    $page->keys('[data-test="add-receipt-item"]', ['Enter'])
        ->assertVisible('[data-test="receipt-item-row-2"]')
        ->assertVisible('[data-test="receipt-item-description-2"]')
        ->assertScript('() => document.activeElement === document.querySelector("[data-test=receipt-item-description-2]")', true);

    // Keyboard focus: Removing middle row (index 1 of 0,1,2) focuses next row (now index 1, which is open)
    $page->script('document.querySelector("[data-test=remove-receipt-item-1]").focus()');
    $page->keys('[data-test="remove-receipt-item-1"]', ['Enter'])
        ->assertMissing('[data-test="receipt-item-row-2"]')
        ->assertScript('() => document.activeElement === document.querySelector("[data-test=receipt-item-description-1]")', true);

    // Keyboard focus: Removing last row (index 1 of 0,1) focuses previous row's edit toggle (collapsed)
    $page->script('document.querySelector("[data-test=remove-receipt-item-1]").focus()');
    $page->keys('[data-test="remove-receipt-item-1"]', ['Enter'])
        ->assertMissing('[data-test="receipt-item-row-1"]')
        ->assertScript('() => document.activeElement === document.querySelector("[data-test=toggle-receipt-item-0]")', true);

    // Keyboard focus: Removing only remaining row focuses add button
    $page->script('document.querySelector("[data-test=remove-receipt-item-0]").focus()');
    $page->keys('[data-test="remove-receipt-item-0"]', ['Enter'])
        ->assertVisible('[data-test="receipt-items-empty"]')
        ->assertScript('() => document.activeElement === document.querySelector("[data-test=add-receipt-item]")', true)
        ->assertNoJavascriptErrors();
});

it('shows scan error inline once, preserves privacy helper and form data, clears on retry/success, and does not steal focus on scan', function (): void {
    Config::set('locha.receipts.enabled', true);
    Storage::fake('receipts');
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
                total: '12.00',
                currency: Currency::Usd,
                spentOn: CarbonImmutable::parse($this->date, 'America/Caracas'),
                merchant: 'Automercados Plaza',
                category: 'Mercado',
                paymentMethod: PaymentMethod::Card,
                items: [
                    new ReceiptItemData('Harina PAN', '1', '5.00', null, '5.00'),
                    new ReceiptItemData('Queso', '1', '7.00', null, '7.00'),
                ],
                lowConfidence: false,
            );
        }
    });

    $this->actingAs(User::factory()->premium()->create());

    $page = visit('/');

    // Before error: error region is empty and hidden; privacy notice lives in the sheet
    $page->assertScript('() => {
        const btn = document.querySelector("[data-test=scan-receipt-button]");
        const err = document.querySelector("[data-test=scan-receipt-error]");
        if (!btn || !err?.id) return false;
        const tokens = (btn.getAttribute("aria-describedby") ?? "").split(/\s+/).filter(Boolean);
        return !tokens.includes(err.id)
            && err.getAttribute("role") === "alert"
            && err.textContent.trim() === "";
    }', true);

    // Open sheet to confirm privacy notice is visible and linked to dialog and options
    $page->click('[data-test="scan-receipt-button"]')
        ->assertVisible('[data-test="scan-receipt-privacy"]')
        ->assertScript('() => {
            const sheet = document.querySelector("[data-test=scan-receipt-sheet]");
            const privacy = document.querySelector("[data-test=scan-receipt-privacy]");
            const cameraBtn = document.querySelector("[data-test=scan-receipt-camera-option]");
            const galleryBtn = document.querySelector("[data-test=scan-receipt-gallery-option]");
            if (!sheet || !privacy?.id || !cameraBtn || !galleryBtn) return false;
            const hasDesc = (el) => (el.getAttribute("aria-describedby") ?? "").split(/\s+/).includes(privacy.id);
            return hasDesc(sheet) && hasDesc(cameraBtn) && hasDesc(galleryBtn);
        }', true)
        ->click('[data-test="scan-receipt-cancel"]')
        ->assertMissing('[data-test="scan-receipt-sheet"]');

    // Preserve manual data on failed scan, show visible inline alert once (no duplicate toast)
    $page->fill('amount', '99.00')
        ->fill('notes', 'Compra manual')
        ->attach('[data-test="scan-receipt-camera-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertSeeIn('[data-test="scan-receipt-error"]', 'No pudimos leer la factura. Anótala a mano.')
        ->assertValue('input[name="amount"]', '99.00')
        ->assertValue('textarea[name="notes"]', 'Compra manual')
        ->assertScript('() => {
            const btn = document.querySelector("[data-test=scan-receipt-button]");
            const err = document.querySelector("[data-test=scan-receipt-error]");
            if (!btn || !err?.id) return false;
            const rect = err.getBoundingClientRect();
            const tokens = (btn.getAttribute("aria-describedby") ?? "").split(/\s+/).filter(Boolean);
            const toastMatches = [...document.querySelectorAll("[data-sonner-toast]")]
                .filter((t) => t.textContent.includes("No pudimos leer la factura")).length;
            return rect.width > 0
                && rect.height > 0
                && err.getAttribute("role") === "alert"
                && tokens.includes(err.id)
                && toastMatches === 0;
        }', true);

    // Focus amount before retry scan -> success clears error and MUST NOT steal focus into receipt items
    $page->script('document.querySelector("#amount").focus()');
    $page->attach('[data-test="scan-receipt-gallery-input"]', base_path('tests/Fixtures/receipt.jpg'))
        ->assertVisible('[data-test="receipt-items-editor"]')
        ->assertScript('() => {
            const btn = document.querySelector("[data-test=scan-receipt-button]");
            const err = document.querySelector("[data-test=scan-receipt-error]");
            if (!btn || !err?.id) return false;
            const tokens = (btn.getAttribute("aria-describedby") ?? "").split(/\s+/).filter(Boolean);
            return err.textContent.trim() === ""
                && !tokens.includes(err.id)
                && document.activeElement === document.querySelector("#amount");
        }', true);

    // Multi-row server validation errors on Anotar with scanned receipt (open on demand)
    $page->click('[data-test="toggle-receipt-item-0"]')
        ->click('[data-test="toggle-receipt-item-1"]')
        ->fill('[data-test="receipt-item-description-0"]', '')
        ->fill('[data-test="receipt-item-quantity-1"]', '0')
        ->click('[data-test="save-expense"]')
        ->assertSee('mayor que 0')
        ->assertScript('() => {
            const ids = [...document.querySelectorAll("[id]")].map((el) => el.id);
            if (new Set(ids).size !== ids.length) return false;
            const desc0 = document.querySelector("[data-test=receipt-item-description-0]");
            const qty1 = document.querySelector("[data-test=receipt-item-quantity-1]");
            const desc0Err = document.getElementById(desc0?.getAttribute("aria-describedby") ?? "");
            const qty1Err = document.getElementById(qty1?.getAttribute("aria-describedby") ?? "");
            return desc0?.getAttribute("aria-invalid") === "true"
                && qty1?.getAttribute("aria-invalid") === "true"
                && Boolean(desc0Err && desc0Err.textContent.trim().length > 0)
                && Boolean(qty1Err && qty1Err.textContent.trim().length > 0);
        }', true);

    // Offline disables scan button while preserving form data
    $page->offline();
    $page->assertDisabled('[data-test="scan-receipt-button"]')
        ->assertValue('input[name="amount"]', '12.00')
        ->assertNoJavascriptErrors();
});
