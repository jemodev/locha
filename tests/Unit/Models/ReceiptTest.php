<?php

declare(strict_types=1);

use App\Models\Expense;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

uses(TestCase::class, RefreshDatabase::class);

it('prevents attaching more than one receipt to the same expense', function (): void {
    $expense = Expense::factory()->create();
    Receipt::factory()->for($expense)->create();

    expect(fn (): Receipt => Receipt::factory()->for($expense)->create())
        ->toThrow(QueryException::class);
});

it('preserves item order, fractional quantities, monetary precision, and nullable discount on reload', function (): void {
    $expense = Expense::factory()->create();
    $receipt = Receipt::factory()->for($expense)->create();

    ReceiptItem::factory()->for($receipt)->create([
        'position' => 2,
        'description' => 'Queso blanco',
        'quantity' => '0.333',
        'unit_price' => '12.00',
        'discount' => null,
        'line_total' => '4.00',
    ]);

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
        'description' => 'Manzanas',
        'quantity' => '1.250',
        'unit_price' => '2.40',
        'discount' => null,
        'line_total' => '3.00',
    ]);

    $reloaded = Expense::query()->with('receipt.items')->findOrFail($expense->id);

    expect($reloaded->receipt)->toBeInstanceOf(Receipt::class);
    expect($reloaded->receipt?->expense->is($expense))->toBeTrue();

    $items = $reloaded->receipt?->items;
    expect($items)->toHaveCount(3);
    expect($items?->pluck('description')->all())->toBe([
        'Harina PAN',
        'Manzanas',
        'Queso blanco',
    ]);

    $first = $items?->get(0);
    $second = $items?->get(1);
    $third = $items?->get(2);

    expect($first?->position)->toBe(0)
        ->and($first?->quantity)->toBe('2.000')
        ->and($first?->unit_price)->toBe('5.00')
        ->and($first?->discount)->toBe('1.00')
        ->and($first?->line_total)->toBe('9.00')
        ->and($first?->receipt->is($receipt))->toBeTrue();

    expect($second?->position)->toBe(1)
        ->and($second?->quantity)->toBe('1.250')
        ->and($second?->unit_price)->toBe('2.40')
        ->and($second?->discount)->toBeNull()
        ->and($second?->line_total)->toBe('3.00');

    expect($third?->position)->toBe(2)
        ->and($third?->quantity)->toBe('0.333')
        ->and($third?->unit_price)->toBe('12.00')
        ->and($third?->discount)->toBeNull()
        ->and($third?->line_total)->toBe('4.00');
});

it('cascades deletion from expense to receipt and receipt items', function (): void {
    $expense = Expense::factory()->create();
    $receipt = Receipt::factory()->for($expense)->create();
    $item = ReceiptItem::factory()->for($receipt)->create(['position' => 0]);

    $expense->delete();

    expect(Receipt::query()->whereKey($receipt->id)->exists())->toBeFalse()
        ->and(ReceiptItem::query()->whereKey($item->id)->exists())->toBeFalse();
});

it('keeps expenses without a receipt working even when they have notes', function (): void {
    $expense = Expense::factory()->create([
        'notes' => 'Compra de supermercado sin factura',
    ]);

    $reloaded = Expense::query()->with('receipt')->findOrFail($expense->id);

    expect($reloaded->notes)->toBe('Compra de supermercado sin factura')
        ->and($reloaded->receipt)->toBeNull();
});

it('stores only private object keys without image blobs or public urls and hides image_key on serialization', function (): void {
    $receiptColumns = Schema::getColumnListing('receipts');
    $itemColumns = Schema::getColumnListing('receipt_items');

    expect($receiptColumns)->not->toContain('image', 'image_data', 'public_url', 'url', 'currency', 'user_id', 'category_id')
        ->and($itemColumns)->not->toContain('image', 'image_data', 'public_url', 'url', 'currency', 'user_id', 'category_id');

    $receipt = Receipt::factory()->create(['image_key' => 'receipts/private-key.jpg']);

    expect($receipt->image_key)->toBe('receipts/private-key.jpg')
        ->and($receipt->toArray())->not->toHaveKey('image_key');
});
