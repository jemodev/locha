<?php

declare(strict_types=1);

return [
    'max_users' => (int) env('LOCHA_MAX_USERS', 100),

    'receipts' => [
        'provider' => env('LOCHA_RECEIPT_PROVIDER', 'gemini'),
        'daily_limit' => (int) env('LOCHA_RECEIPT_DAILY_LIMIT', 20),
        'max_kilobytes' => (int) env('LOCHA_RECEIPT_MAX_KB', 4096),
    ],
];
