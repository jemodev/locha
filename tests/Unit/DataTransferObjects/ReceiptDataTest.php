<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use Carbon\CarbonImmutable;

it('builds a receipt dto from a complete valid extraction payload with five item fields', function (): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => '12.00',
        'currency' => ' usd ',
        'spent_on' => '2026-12-14',
        'merchant' => 'Automercados Plaza',
        'category' => 'Mercado',
        'payment_method' => 'Mobile_Payment',
        'items' => [
            [
                'description' => 'Harina PAN',
                'quantity' => 2,
                'unit_price' => 5,
                'discount' => 1,
                'line_total' => 9,
            ],
            [
                'description' => 'Queso blanco',
                'quantity' => 0.333,
                'unit_price' => '9.00',
                'discount' => null,
                'line_total' => '3.00',
            ],
            [
                'description' => 'Bolsa',
                'quantity' => null,
                'unit_price' => null,
                'discount' => null,
                'line_total' => null,
            ],
        ],
        'confidence' => 'high',
    ]);

    expect($receipt->total)->toBe('12.00')
        ->and($receipt->currency)->toBe(Currency::Usd)
        ->and($receipt->spentOn)->toBeInstanceOf(CarbonImmutable::class)
        ->and($receipt->spentOn?->format('Y-m-d'))->toBe('2026-12-14')
        ->and($receipt->merchant)->toBe('Automercados Plaza')
        ->and($receipt->category)->toBe('Mercado')
        ->and($receipt->paymentMethod)->toBe(PaymentMethod::MobilePayment)
        ->and($receipt->items)->toHaveCount(3)
        ->and($receipt->items[0])->toEqual(new ReceiptItemData(
            description: 'Harina PAN',
            quantity: '2',
            unitPrice: '5',
            discount: '1',
            lineTotal: '9',
        ))
        ->and($receipt->items[1])->toEqual(new ReceiptItemData(
            description: 'Queso blanco',
            quantity: '0.333',
            unitPrice: '9.00',
            lineTotal: '3.00',
        ))
        ->and($receipt->items[2])->toEqual(new ReceiptItemData(
            description: 'Bolsa',
            quantity: '1',
        ))
        ->and($receipt->lowConfidence)->toBeFalse();
});

it('throws when total or currency is missing or invalid', function (array $payload): void {
    expect(fn (): ReceiptData => ReceiptData::fromExtraction($payload))
        ->toThrow(ReceiptUnreadableException::class);
})->with([
    'missing total' => [['currency' => 'VES']],
    'null total' => [['total' => null, 'currency' => 'VES']],
    'non-numeric total' => [['total' => 'abc', 'currency' => 'VES']],
    'zero total' => [['total' => 0, 'currency' => 'VES']],
    'zero string total' => [['total' => '0.00', 'currency' => 'VES']],
    'negative total' => [['total' => -15.5, 'currency' => 'VES']],
    'exponent total' => [['total' => '1e3', 'currency' => 'VES']],
    'three decimals total' => [['total' => '12.345', 'currency' => 'VES']],
    'infinite total' => [['total' => INF, 'currency' => 'VES']],
    'missing currency' => [['total' => '10.00']],
    'unknown currency' => [['total' => '10.00', 'currency' => 'EUR']],
    'non-string currency' => [['total' => '10.00', 'currency' => 123]],
]);

it('sets spent_on to null when date is unreadable or not Y-m-d', function (mixed $spentOn): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => 25.5,
        'currency' => 'USD',
        'spent_on' => $spentOn,
        'confidence' => 'high',
    ]);

    expect($receipt->spentOn)->toBeNull();
})->with([
    'null' => [null],
    'slash format' => ['14/12/2026'],
    'iso datetime' => ['2026-12-14T10:00:00Z'],
    'calendar overflow' => ['2026-02-30'],
    'random text' => ['ayer'],
    'integer' => [20261214],
]);

it('sets payment_method to null when outside PaymentMethod enum', function (): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => '40.00',
        'currency' => 'USD',
        'payment_method' => 'zelle',
        'confidence' => 'high',
    ]);

    expect($receipt->paymentMethod)->toBeNull();
});

it('discards malformed items one by one while keeping valid ones without inventing missing values', function (): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => '100',
        'currency' => 'VES',
        'items' => [
            'not-an-array',
            ['line_total' => '10.00'],
            ['description' => '   ', 'line_total' => '10.00'],
            ['description' => 123, 'line_total' => '10.00'],
            [
                'description' => 'Café',
                'quantity' => 0,
                'unit_price' => 'not-a-number',
                'discount' => -1,
                'line_total' => '12.345',
            ],
            [
                'description' => 'Pan',
                'quantity' => '1.500',
                'unit_price' => '17.00',
                'discount' => null,
                'line_total' => '25.50',
            ],
        ],
        'confidence' => 'high',
    ]);

    expect($receipt->items)->toHaveCount(2)
        ->and($receipt->items[0])->toEqual(new ReceiptItemData(
            description: 'Café',
        ))
        ->and($receipt->items[1])->toEqual(new ReceiptItemData(
            description: 'Pan',
            quantity: '1.500',
            unitPrice: '17.00',
            lineTotal: '25.50',
        ));
});

it('marks lowConfidence as true whenever confidence is not high', function (mixed $confidence): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => '15.00',
        'currency' => 'USD',
        'confidence' => $confidence,
    ]);

    expect($receipt->lowConfidence)->toBeTrue();
})->with([
    'missing' => [null],
    'low' => ['low'],
    'medium' => ['medium'],
    'boolean' => [true],
]);

it('completes missing item quantity and line total from the extracted values', function (array $item, ?string $quantity, ?string $lineTotal): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => '100.00',
        'currency' => 'VES',
        'items' => [['description' => 'Queso', ...$item]],
        'confidence' => 'high',
    ]);

    expect($receipt->items[0]->quantity)->toBe($quantity)
        ->and($receipt->items[0]->lineTotal)->toBe($lineTotal);
})->with([
    'weighted item rounds half up' => [['quantity' => 0.5, 'unit_price' => 9023.23], '0.5', '4511.62'],
    'discount is subtracted' => [['quantity' => 2, 'unit_price' => 5, 'discount' => 1], '2', '9.00'],
    'missing quantity defaults to one' => [['unit_price' => 1012.84], '1', '1012.84'],
    'printed line total wins' => [['quantity' => 2, 'unit_price' => 5, 'line_total' => 9.5], '2', '9.50'],
    'missing unit price leaves total empty' => [['quantity' => 2], '2', null],
    'invalid quantity is not replaced' => [['quantity' => 0, 'unit_price' => 5], null, null],
    'discount above price leaves total empty' => [['quantity' => 1, 'unit_price' => 5, 'discount' => 6], '1', null],
]);
