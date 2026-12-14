<?php

declare(strict_types=1);

use App\DataTransferObjects\Receipts\ReceiptData;
use App\DataTransferObjects\Receipts\ReceiptItemData;
use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use Carbon\CarbonImmutable;

it('builds a receipt dto from a complete valid extraction payload', function (): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => '1250.75',
        'currency' => ' ves ',
        'spent_on' => '2026-12-14',
        'merchant' => 'Automercados Plaza',
        'category' => 'Mercado',
        'payment_method' => 'Mobile_Payment',
        'items' => [
            ['description' => 'Harina PAN', 'amount' => '120.50'],
            ['description' => 'Queso blanco', 'amount' => 350],
            ['description' => 'Café', 'amount' => 12.5],
            ['description' => 'Bolsa', 'amount' => null],
        ],
        'confidence' => 'high',
    ]);

    expect($receipt->total)->toBe('1250.75')
        ->and($receipt->currency)->toBe(Currency::Ves)
        ->and($receipt->spentOn)->toBeInstanceOf(CarbonImmutable::class)
        ->and($receipt->spentOn?->format('Y-m-d'))->toBe('2026-12-14')
        ->and($receipt->merchant)->toBe('Automercados Plaza')
        ->and($receipt->category)->toBe('Mercado')
        ->and($receipt->paymentMethod)->toBe(PaymentMethod::MobilePayment)
        ->and($receipt->items)->toHaveCount(4)
        ->and($receipt->items[0])->toEqual(new ReceiptItemData('Harina PAN', '120.50'))
        ->and($receipt->items[1])->toEqual(new ReceiptItemData('Queso blanco', '350'))
        ->and($receipt->items[2])->toEqual(new ReceiptItemData('Café', '12.50'))
        ->and($receipt->items[3])->toEqual(new ReceiptItemData('Bolsa', null))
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

it('discards malformed items one by one while keeping valid ones', function (): void {
    $receipt = ReceiptData::fromExtraction([
        'total' => '100',
        'currency' => 'VES',
        'items' => [
            'not-an-array',
            ['amount' => '10.00'],
            ['description' => '   ', 'amount' => '10.00'],
            ['description' => 123, 'amount' => '10.00'],
            ['description' => 'Café', 'amount' => 'not-a-number'],
            ['description' => 'Pan', 'amount' => '25.50'],
        ],
        'confidence' => 'high',
    ]);

    expect($receipt->items)->toHaveCount(2)
        ->and($receipt->items[0])->toEqual(new ReceiptItemData('Café', null))
        ->and($receipt->items[1])->toEqual(new ReceiptItemData('Pan', '25.50'));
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
