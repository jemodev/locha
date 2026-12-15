<?php

declare(strict_types=1);

namespace App\Receipts;

use App\Enums\Currency;
use App\Enums\PaymentMethod;

final readonly class ReceiptPrompt
{
    /**
     * @param  list<string>  $categoryNames
     */
    public function instructions(array $categoryNames): string
    {
        $categories = $categoryNames === []
            ? 'none (always return null for category)'
            : implode(', ', $categoryNames);

        $paymentMethods = implode(', ', array_map(
            static fn (PaymentMethod $method): string => $method->value,
            PaymentMethod::cases(),
        ));

        return <<<PROMPT
        Extract structured expense data from this receipt image and return only JSON matching the schema.
        Rules:
        - total: final amount paid including taxes (IVA), positive decimal with up to 2 decimal places. Return null if unreadable.
        - currency: VES or USD. If the receipt shows the final total in both Bolivares (Bs/VES) and USD, always take the Bolivares total and set currency to VES. If it only shows USD, set currency to USD.
        - spent_on: receipt date in YYYY-MM-DD format, or null if unreadable.
        - merchant: store or business name, or null if unreadable.
        - category: pick ONLY one exact name from this list: {$categories}. If none fits, return null.
        - payment_method: pick ONLY one value from [{$paymentMethods}] if shown on the receipt, otherwise null.
        - items: list of purchased items with description and optional numeric amount.
        - confidence: "high" when the total and currency are clearly legible, otherwise "low".
        PROMPT;
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(): array
    {
        return [
            'type' => 'OBJECT',
            'required' => ['total', 'currency', 'confidence'],
            'properties' => [
                'total' => [
                    'type' => 'NUMBER',
                    'nullable' => true,
                ],
                'currency' => [
                    'type' => 'STRING',
                    'enum' => array_map(
                        static fn (Currency $currency): string => $currency->value,
                        Currency::cases(),
                    ),
                    'nullable' => true,
                ],
                'spent_on' => [
                    'type' => 'STRING',
                    'nullable' => true,
                ],
                'merchant' => [
                    'type' => 'STRING',
                    'nullable' => true,
                ],
                'category' => [
                    'type' => 'STRING',
                    'nullable' => true,
                ],
                'payment_method' => [
                    'type' => 'STRING',
                    'enum' => array_map(
                        static fn (PaymentMethod $method): string => $method->value,
                        PaymentMethod::cases(),
                    ),
                    'nullable' => true,
                ],
                'items' => [
                    'type' => 'ARRAY',
                    'items' => [
                        'type' => 'OBJECT',
                        'required' => ['description'],
                        'properties' => [
                            'description' => ['type' => 'STRING'],
                            'amount' => [
                                'type' => 'NUMBER',
                                'nullable' => true,
                            ],
                        ],
                    ],
                ],
                'confidence' => [
                    'type' => 'STRING',
                    'enum' => ['high', 'low'],
                ],
            ],
        ];
    }

    /**
     * Standard JSON Schema (strict mode) for OpenAI-compatible endpoints.
     *
     * @return array<string, mixed>
     */
    public function jsonSchema(): array
    {
        return [
            'type' => 'object',
            'additionalProperties' => false,
            'required' => [
                'total',
                'currency',
                'spent_on',
                'merchant',
                'category',
                'payment_method',
                'items',
                'confidence',
            ],
            'properties' => [
                'total' => [
                    'type' => ['number', 'null'],
                ],
                'currency' => [
                    'type' => ['string', 'null'],
                    'enum' => [
                        ...array_map(
                            static fn (Currency $currency): string => $currency->value,
                            Currency::cases(),
                        ),
                        null,
                    ],
                ],
                'spent_on' => [
                    'type' => ['string', 'null'],
                ],
                'merchant' => [
                    'type' => ['string', 'null'],
                ],
                'category' => [
                    'type' => ['string', 'null'],
                ],
                'payment_method' => [
                    'type' => ['string', 'null'],
                    'enum' => [
                        ...array_map(
                            static fn (PaymentMethod $method): string => $method->value,
                            PaymentMethod::cases(),
                        ),
                        null,
                    ],
                ],
                'items' => [
                    'type' => 'array',
                    'items' => [
                        'type' => 'object',
                        'additionalProperties' => false,
                        'required' => ['description', 'amount'],
                        'properties' => [
                            'description' => ['type' => 'string'],
                            'amount' => [
                                'type' => ['number', 'null'],
                            ],
                        ],
                    ],
                ],
                'confidence' => [
                    'type' => 'string',
                    'enum' => ['high', 'low'],
                ],
            ],
        ];
    }
}
