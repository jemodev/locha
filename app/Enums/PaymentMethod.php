<?php

declare(strict_types=1);

namespace App\Enums;

enum PaymentMethod: string
{
    case Cash = 'cash';
    case MobilePayment = 'mobile_payment';
    case Card = 'card';
    case Transfer = 'transfer';
    case UsdtBinance = 'usdt_binance';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Efectivo',
            self::MobilePayment => 'Pago móvil',
            self::Card => 'Tarjeta',
            self::Transfer => 'Transferencia',
            self::UsdtBinance => 'USDT (Binance)',
        };
    }
}
