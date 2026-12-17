<?php

declare(strict_types=1);

use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use App\Models\User;
use Illuminate\Support\Facades\Http;

it('redirects guests to login', function (): void {
    $this->get(route('expenses.export'))->assertRedirect(route('login'));
});

it('streams the month csv with bom, header and chronological rows', function (): void {
    Http::fake();
    $user = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado']);
    ExchangeRate::factory()->bcv()->create(['date' => '2026-11-01', 'rate' => '36.5000']);
    Expense::factory()->for($user)->create([
        'category_id' => $category->id,
        'amount' => '245.60',
        'currency' => 'VES',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '6.73',
        'payment_method' => 'cash',
        'spent_on' => '2026-11-03',
    ]);
    Expense::factory()->for($user)->create([
        'category_id' => $category->id,
        'amount' => '10.00',
        'currency' => 'USD',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '10.00',
        'payment_method' => 'usdt_binance',
        'spent_on' => '2026-11-01',
    ]);
    Expense::factory()->for($user)->create(['spent_on' => '2026-12-01']);

    $response = $this->actingAs($user)
        ->get(route('expenses.export', ['month' => '2026-11']));

    $response->assertOk();
    $response->assertHeader('Content-Disposition', 'attachment; filename=gastos-2026-11.csv');

    $content = $response->streamedContent();

    expect(str_starts_with($content, "\xEF\xBB\xBF"))->toBeTrue();

    $lines = explode("\n", trim(substr($content, 3)));

    expect($lines[0])->toBe('fecha;renglón;método de pago;monto;moneda;tasa;fuente de tasa;USD')
        ->and($lines[1])->toBe('01/11/2026;Mercado;USDT (Binance);10,00;USD;36,5000;bcv;10,00')
        ->and($lines[2])->toBe('03/11/2026;Mercado;Efectivo;245,60;VES;36,5000;bcv;6,73')
        ->and($lines)->toHaveCount(3);
});

it('exports only the authenticated user expenses in csv', function (): void {
    Http::fake();
    $alice = User::factory()->create();
    $bob = User::factory()->create();
    $category = Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado']);
    Expense::factory()->for($alice)->create([
        'category_id' => $category->id,
        'amount' => '10.00',
        'currency' => 'USD',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '10.00',
        'payment_method' => 'cash',
        'spent_on' => '2026-11-03',
    ]);
    Expense::factory()->for($bob)->create([
        'category_id' => $category->id,
        'amount' => '99.00',
        'currency' => 'USD',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '99.00',
        'payment_method' => 'cash',
        'spent_on' => '2026-11-04',
    ]);

    $response = $this->actingAs($alice)->get(route('expenses.export', ['month' => '2026-11']));

    $response->assertOk();
    $lines = explode("\n", trim(substr($response->streamedContent(), 3)));

    expect($lines)->toHaveCount(2)
        ->and($lines[1])->toBe('03/11/2026;Mercado;Efectivo;10,00;USD;36,5000;bcv;10,00');
});

it('streams only the header for an empty month', function (): void {
    Http::fake();

    $response = $this->actingAs(User::factory()->create())
        ->get(route('expenses.export', ['month' => '2026-11']));

    $response->assertOk();

    $content = $response->streamedContent();

    expect($content)->toBe("\xEF\xBB\xBF".'fecha;renglón;método de pago;monto;moneda;tasa;fuente de tasa;USD'."\n");
});

it('rejects an invalid month', function (): void {
    $this->actingAs(User::factory()->create())
        ->get(route('expenses.export', ['month' => '2026-13']))
        ->assertInvalid(['month']);
});

it('exports one row per expense at its official amount even when a receipt has multiple items with a different sum', function (): void {
    Http::fake();
    $user = User::factory()->create();
    $market = Category::factory()->create(['name' => 'Mercado', 'slug' => 'mercado']);
    $health = Category::factory()->create(['name' => 'Salud', 'slug' => 'salud']);

    $withReceipt = Expense::factory()->for($user)->create([
        'category_id' => $market->id,
        'amount' => '13.00',
        'currency' => 'USD',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '13.00',
        'payment_method' => 'card',
        'spent_on' => '2026-11-05',
    ]);
    $receipt = Receipt::factory()->for($withReceipt)->create();
    ReceiptItem::factory()->for($receipt)->create(['position' => 0, 'line_total' => '9.00']);
    ReceiptItem::factory()->for($receipt)->create(['position' => 1, 'line_total' => '3.00']);

    Expense::factory()->for($user)->create([
        'category_id' => $health->id,
        'amount' => '7.00',
        'currency' => 'USD',
        'exchange_rate' => '36.5000',
        'rate_source' => 'bcv',
        'amount_usd' => '7.00',
        'payment_method' => 'cash',
        'spent_on' => '2026-11-06',
    ]);

    $response = $this->actingAs($user)->get(route('expenses.export', ['month' => '2026-11']));
    $response->assertOk();

    $lines = explode("\n", trim(substr($response->streamedContent(), 3)));

    expect($lines)->toHaveCount(3)
        ->and($lines[1])->toBe('05/11/2026;Mercado;Tarjeta;13,00;USD;36,5000;bcv;13,00')
        ->and($lines[2])->toBe('06/11/2026;Salud;Efectivo;7,00;USD;36,5000;bcv;7,00');
});
