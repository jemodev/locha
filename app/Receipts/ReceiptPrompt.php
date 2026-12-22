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
        Extract receipt data from Venezuelan fiscal/commercial receipts. Use null for missing or unreadable values; never guess.

        NUMBER FORMAT:
        - Receipts use dot (.) for thousands and comma (,) for decimals (e.g., "Bs 15.753,06" -> 15753.06; "0,500" -> 0.5).
        - Output standard JSON numbers only (no currency symbols or thousands separators).

        TOTALS & METADATA:
        - subtotal: printed pre-tax subtotal (SUBTTL) if shown, else null.
        - total: positive final amount paid including IVA. Prefer VES (Bs) if both VES and USD totals appear; use USD if USD only. Match currency to total.
        - spent_on: YYYY-MM-DD.
        - merchant: business name.
        - category: one exact match from [{$categories}] or null.
        - payment_method: only if shown.
        - confidence: high only if total and currency are clear, otherwise low.

        ITEMS, WEIGHTS & LINE TOTALS:
        - Preserve order and original descriptions (strip trailing tax flags like "(E)" or "(G)").
        - Weighted items often span TWO consecutive lines:
          Line 1: "<weight>x<unit_price>" (e.g., "0,500xBs 9.023,23")
          Line 2: "<description> <printed_line_total>" (e.g., "Q MOZZARELLA ARTESANAL (E) Bs 4.511,62")
        - quantity: positive number, up to 3 decimals (e.g., 0.5 for half kilo, 1 for 1 kg). If no weight/quantity is shown, ALWAYS default to 1.
        - unit_price: price per 1 kg or 1 unit, up to 2 decimals. If omitted, equals line_total.
        - discount: nonnegative line discount (if per-unit, multiply by quantity). Default 0 or null if none.
        - line_total: final amount for that item after weight and discount, up to 2 decimals.
          CRITICAL: When quantity != 1 (e.g., 0.5 kg), line_total MUST equal round((quantity * unit_price) - discount, 2). Never output the 1 kg unit_price as line_total.

        EXAMPLE:
        Input:
        0,500xBs 9.023,23
        Q MOZZARELLA ARTESANAL (E)   Bs 4.511,62
        COTUFA FRESA 60GR CALI (G)   Bs 1.012,84

        Output items:
        [
          {"description": "Q MOZZARELLA ARTESANAL", "quantity": 0.5, "unit_price": 9023.23, "discount": null, "line_total": 4511.62},
          {"description": "COTUFA FRESA 60GR CALI", "quantity": 1, "unit_price": 1012.84, "discount": null, "line_total": 1012.84}
        ]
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
                'subtotal' => [
                    'type' => 'NUMBER',
                    'nullable' => true,
                ],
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
                        'required' => ['description', 'quantity', 'line_total'],
                        'properties' => [
                            'description' => ['type' => 'STRING'],
                            'quantity' => ['type' => 'NUMBER'],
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
                'subtotal',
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
                'subtotal' => [
                    'type' => ['number', 'null'],
                ],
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
                            'quantity' => ['type' => 'number'],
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
