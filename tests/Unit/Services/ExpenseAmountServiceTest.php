<?php

declare(strict_types=1);

use App\Enums\Currency;
use App\Services\Expense\ExpenseAmountService;

it('calculates the usd amount for the currency and rate', function (string $amount, Currency $currency, string $rate, string $expected): void {
    $service = new ExpenseAmountService;

    expect($service->usdAmount($amount, $currency, $rate))->toBe($expected);
})->with([
    'CA-2.1 ves at bcv rate' => ['245.60', Currency::Ves, '36.5000', '6.73'],
    'CA-6.1 ves at manual rate' => ['245.60', Currency::Ves, '40.0000', '6.14'],
    'CA-2.2 usd ignores the rate' => ['10', Currency::Usd, '36.5000', '10.00'],
    'half-up on exact .xx5' => ['245.00', Currency::Ves, '40.0000', '6.13'],
    'tiny ves amount rounds to zero' => ['0.01', Currency::Ves, '36.5000', '0.00'],
    'usd keeps two decimals' => ['10.5', Currency::Usd, '1.0000', '10.50'],
]);
