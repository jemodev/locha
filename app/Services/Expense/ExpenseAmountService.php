<?php

declare(strict_types=1);

namespace App\Services\Expense;

use App\Enums\Currency;
use BcMath\Number;

final readonly class ExpenseAmountService
{
    /**
     * @param  numeric-string  $amount
     * @param  numeric-string  $rate
     */
    public function usdAmount(string $amount, Currency $currency, string $rate): string
    {
        $amountNumber = new Number($amount);

        if ($currency === Currency::Usd) {
            return (string) $amountNumber->round(2);
        }

        return (string) $amountNumber->div(new Number($rate), 8)->round(2);
    }
}
