<?php

declare(strict_types=1);

namespace App\Actions\Expense;

use App\Models\Expense;
use App\Models\User;
use Carbon\CarbonImmutable;

final readonly class WriteExpensesCsvAction
{
    /**
     * @param  resource  $stream
     */
    public function __invoke(User $user, CarbonImmutable $month, $stream): void
    {
        fwrite($stream, "\xEF\xBB\xBF");

        $this->putRow($stream, ['fecha', 'renglón', 'método de pago', 'monto', 'moneda', 'tasa', 'fuente de tasa', 'USD']);

        $expenses = Expense::query()
            ->forUser($user)
            ->inMonth($month)
            ->with('category')
            ->chronological()
            ->get();

        foreach ($expenses as $expense) {
            $this->putRow($stream, [
                $expense->spent_on->format('d/m/Y'),
                $expense->category->name ?? '',
                $expense->payment_method->label(),
                str_replace('.', ',', $expense->amount),
                $expense->currency->value,
                str_replace('.', ',', $expense->exchange_rate),
                $expense->rate_source->value,
                str_replace('.', ',', $expense->amount_usd),
            ]);
        }
    }

    /**
     * @param  resource  $stream
     * @param  list<string>  $fields
     */
    private function putRow($stream, array $fields): void
    {
        $escaped = array_map(function (string $field): string {
            if (strpbrk($field, ";\"\n\r") !== false) {
                return '"'.str_replace('"', '""', $field).'"';
            }

            return $field;
        }, $fields);

        fwrite($stream, implode(';', $escaped)."\n");
    }
}
