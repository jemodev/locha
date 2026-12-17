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

        return <<<PROMPT
        Extract receipt data. Use null for missing or unreadable values; never guess.
        total: positive final amount including IVA. Prefer VES (Bs) if both VES and USD totals appear; use USD if USD only. Match currency to total.
        spent_on: YYYY-MM-DD. merchant: business name.
        category: one exact match from [{$categories}] or null.
        payment_method: only if shown.
        items: preserve order and original descriptions.
        quantity: positive, up to 3 decimals. Money including unit_price: up to 2 decimals.
        discount: nonnegative line discount. For a per-unit discount, multiply it by quantity.
        line_total: printed amount after discount.
        confidence: high only if total and currency are clear, otherwise low.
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
                            'quantity' => [
                                'type' => 'NUMBER',
                                'nullable' => true,
                            ],
                            'unit_price' => [
                                'type' => 'NUMBER',
                                'nullable' => true,
                            ],
                            'discount' => [
                                'type' => 'NUMBER',
                                'nullable' => true,
                            ],
                            'line_total' => [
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
                        'required' => ['description', 'quantity', 'unit_price', 'discount', 'line_total'],
                        'properties' => [
                            'description' => ['type' => 'string'],
                            'quantity' => [
                                'type' => ['number', 'null'],
                            ],
                            'unit_price' => [
                                'type' => ['number', 'null'],
                            ],
                            'discount' => [
                                'type' => ['number', 'null'],
                            ],
                            'line_total' => [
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
