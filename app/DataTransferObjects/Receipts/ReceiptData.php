<?php

declare(strict_types=1);

namespace App\DataTransferObjects\Receipts;

use App\Enums\Currency;
use App\Enums\PaymentMethod;
use App\Exceptions\Receipts\ReceiptUnreadableException;
use Carbon\CarbonImmutable;

final readonly class ReceiptData
{
    /**
     * @param  numeric-string  $total
     * @param  list<ReceiptItemData>  $items
     */
    public function __construct(
        public string $total,
        public Currency $currency,
        public ?CarbonImmutable $spentOn,
        public ?string $merchant,
        public ?string $category,
        public ?PaymentMethod $paymentMethod,
        public array $items,
        public bool $lowConfidence,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     *
     * @throws ReceiptUnreadableException
     */
    public static function fromExtraction(array $payload): self
    {
        $total = self::parseTotal($payload['total'] ?? null);
        $currency = self::parseCurrency($payload['currency'] ?? null);

        return new self(
            total: $total,
            currency: $currency,
            spentOn: self::parseDate($payload['spent_on'] ?? null),
            merchant: self::parseNullableString($payload['merchant'] ?? null),
            category: self::parseNullableString($payload['category'] ?? null),
            paymentMethod: self::parsePaymentMethod($payload['payment_method'] ?? null),
            items: self::parseItems($payload['items'] ?? null),
            lowConfidence: ($payload['confidence'] ?? null) !== 'high',
        );
    }

    /**
     * @return numeric-string
     *
     * @throws ReceiptUnreadableException
     */
    private static function parseTotal(mixed $value): string
    {
        $numeric = self::parseNumericString($value);

        if ($numeric === null || (float) $numeric <= 0.0) {
            throw new ReceiptUnreadableException('Missing or invalid receipt total.');
        }

        return $numeric;
    }

    /**
     * @throws ReceiptUnreadableException
     */
    private static function parseCurrency(mixed $value): Currency
    {
        $currency = is_string($value) ? Currency::tryFrom(strtoupper(trim($value))) : null;

        if (!$currency instanceof Currency) {
            throw new ReceiptUnreadableException('Missing or unsupported receipt currency.');
        }

        return $currency;
    }

    private static function parseDate(mixed $value): ?CarbonImmutable
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $trimmed) !== 1) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('!Y-m-d', $trimmed);

        if (!$date instanceof CarbonImmutable || $date->format('Y-m-d') !== $trimmed) {
            return null;
        }

        return $date;
    }

    private static function parseNullableString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }

    private static function parsePaymentMethod(mixed $value): ?PaymentMethod
    {
        if (!is_string($value)) {
            return null;
        }

        return PaymentMethod::tryFrom(strtolower(trim($value)));
    }

    /**
     * @return list<ReceiptItemData>
     */
    private static function parseItems(mixed $value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $items = [];

        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }

            $description = self::parseNullableString($item['description'] ?? null);

            if ($description === null) {
                continue;
            }

            $items[] = new ReceiptItemData(
                description: $description,
                amount: self::parseNumericString($item['amount'] ?? null),
            );
        }

        return $items;
    }

    /**
     * @return numeric-string|null
     */
    private static function parseNumericString(mixed $value): ?string
    {
        if (is_int($value)) {
            return $value >= 0 ? (string) $value : null;
        }

        if (is_float($value)) {
            if (!is_finite($value) || $value < 0.0) {
                return null;
            }

            return number_format($value, 2, '.', '');
        }

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        if (preg_match('/^\d+(?:\.\d{1,2})?$/', $trimmed) !== 1 || !is_numeric($trimmed)) {
            return null;
        }

        return $trimmed;
    }
}
