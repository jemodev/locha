<?php

declare(strict_types=1);

use App\Enums\PaymentMethod;

it('returns the label for each payment method', function (string $value, string $label): void {
    expect(PaymentMethod::from($value)->label())->toBe($label);
})->with([
    ['cash', 'Efectivo'],
    ['mobile_payment', 'Pago móvil'],
    ['card', 'Tarjeta'],
    ['transfer', 'Transferencia'],
    ['usdt_binance', 'USDT (Binance)'],
]);
