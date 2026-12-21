<?php

declare(strict_types=1);

use App\Enums\Currency;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use App\Services\Receipts\ReceiptImageService;
use Database\Seeders\CategorySeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

it('renders Anotar, Gastos ledger, Facturas digital receipt, and Mes chart cleanly on desktop and 390x844 mobile without overflow', function (): void {
    Storage::fake('receipts');
    Http::fake();
    $this->seed(CategorySeeder::class);
    $this->travelTo('2026-12-21 12:00:00');

    $user = User::factory()->premium()->create();
    $mercado = Category::query()->where('slug', 'mercado')->firstOrFail();
    $salud = Category::query()->where('slug', 'salud')->firstOrFail();
    $servicios = Category::query()->where('slug', 'servicios')->firstOrFail();

    ExchangeRate::factory()->bcv()->create(['date' => '2026-11-10', 'rate' => '34.5000']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-10', 'rate' => '36.5000']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-12-21', 'rate' => '38.2500']);

    // Previous month expenses (for MTD comparison)
    Expense::factory()->for($user)->for($mercado)->create([
        'amount' => '150.00',
        'currency' => Currency::Usd,
        'amount_usd' => '150.00',
        'spent_on' => '2026-11-05',
        'notes' => 'Mercado noviembre',
    ]);

    // Current month mixed currency day (must NOT sum Bs + USD together)
    $mixedVes = Expense::factory()->for($user)->for($mercado)->create([
        'amount' => '3650.00',
        'currency' => Currency::Ves,
        'exchange_rate' => '36.5000',
        'amount_usd' => '100.00',
        'spent_on' => '2026-12-10',
        'notes' => 'Automercados Plaza — Harina PAN, Queso',
    ]);
    $imageKey = resolve(ReceiptImageService::class)->store((string) file_get_contents(base_path('tests/Fixtures/receipt.jpg')));
    $receipt = Receipt::factory()->for($mixedVes)->create(['image_key' => $imageKey]);
    ReceiptItem::factory()->for($receipt)->create([
        'position' => 0,
        'description' => 'Harina PAN Extra Grande Empaque Familiar',
        'quantity' => '2.000',
        'unit_price' => '1000.00',
        'discount' => '200.00',
        'line_total' => '1800.00',
    ]);
    ReceiptItem::factory()->for($receipt)->create([
        'position' => 1,
        'description' => 'Queso blanco',
        'quantity' => '1.000',
        'unit_price' => '1850.00',
        'discount' => null,
        'line_total' => '1850.00',
    ]);

    Expense::factory()->for($user)->for($salud)->create([
        'amount' => '45.00',
        'currency' => Currency::Usd,
        'amount_usd' => '45.00',
        'spent_on' => '2026-12-10',
        'notes' => 'Farmatodo',
    ]);

    // VES-only day (should show both USD and Bs subtotal)
    Expense::factory()->for($user)->for($servicios)->create([
        'amount' => '1234567.89',
        'currency' => Currency::Ves,
        'exchange_rate' => '38.2500',
        'amount_usd' => '32276.28',
        'spent_on' => '2026-12-21',
        'notes' => 'Pago largo en bolívares',
    ]);

    $this->actingAs($user);

    // 1. Anotar desktop + mobile
    $anotarDesktop = visit('/')->resize(1280, 800);
    $anotarDesktop->assertSee('Anotar gasto')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'redesign-anotar-desktop');

    $anotarMobile = visit('/')->resize(390, 844);
    $anotarMobile->assertSee('Anotar gasto')
        ->fill('amount', '1234567,89')
        ->assertSeeIn('[data-test="usd-equivalent"]', '32.276,28')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'redesign-anotar-mobile');

    // 2. Gastos ledger desktop + mobile
    $gastosDesktop = visit(route('expenses.index', ['month' => '2026-12'], false))->resize(1280, 800);
    $gastosDesktop->assertSeeIn('[data-test="paid-in-usd"]', 'Pagado en $')
        ->assertScript('() => document.querySelector("[data-test=paid-in-usd]")?.textContent?.trim()', 'Pagado en $')
        ->assertSeeIn('[data-test="day-ledger-group"]:nth-of-type(1) [data-test="day-subtotal-ves"]', 'Bs 1.234.567,89')
        ->assertMissing('[data-test="day-ledger-group"]:nth-of-type(2) [data-test="day-subtotal-ves"]')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'redesign-gastos-desktop');

    $gastosMobile = visit(route('expenses.index', ['month' => '2026-12'], false))->resize(390, 844);
    $gastosMobile->assertSee('Pagado en $')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'redesign-gastos-mobile');

    // 3. Facturas digital receipt on Edit
    $editMobile = visit(route('expenses.edit', $mixedVes, false))->resize(390, 844);
    $editMobile->assertSeeIn('[data-test="receipt-header-meta"]', 'Automercados Plaza')
        ->assertSeeIn('[data-test="receipt-discounts-sum"]', '200,00')
        ->assertSeeIn('[data-test="receipt-official-total"]', '3.650,00')
        ->assertMissing('[data-test="receipt-item-description-0"]')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'redesign-factura-mobile');

    // 4. Mes summary + comparison + chart + accessible table
    $mesDesktop = visit(route('expenses.month', ['month' => '2026-12'], false))->resize(1280, 800);
    $mesDesktop->assertVisible('[data-test="month-comparison"]')
        ->assertVisible('[data-test="daily-spending-chart"]')
        ->assertVisible('[data-test="comparison-percent"]')
        ->click('[data-test="daily-spending-table-details"] summary')
        ->assertSee('Total USD')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'redesign-mes-desktop');

    $mesMobile = visit(route('expenses.month', ['month' => '2026-12'], false))->resize(390, 844);
    $mesMobile->assertVisible('[data-test="month-comparison"]')
        ->assertVisible('[data-test="daily-spending-chart"]')
        ->assertScript('() => document.documentElement.scrollWidth <= window.innerWidth', true)
        ->assertNoJavascriptErrors()
        ->screenshot(filename: 'redesign-mes-mobile');

    // 5. Empty future month shows helpful state without misleading percentages
    $emptyMes = visit(route('expenses.month', ['month' => '2027-01'], false))->resize(390, 844);
    $emptyMes->assertVisible('[data-test="empty-month"]')
        ->assertSee('Anotar gasto')
        ->assertMissing('[data-test="comparison-percent"]')
        ->assertMissing('[data-test="daily-spending-chart"]')
        ->assertNoJavascriptErrors();
});
