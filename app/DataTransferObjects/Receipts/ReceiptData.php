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
     * @param  array<mixed>  $payload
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
        $numeric = self::parseDecimalString($value, maxDecimals: 2, requirePositive: true);

        if ($numeric === null) {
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

            $quantity = self::parseDecimalString($item['quantity'] ?? 1, maxDecimals: 3, requirePositive: true);
            $unitPrice = self::parseDecimalString($item['unit_price'] ?? null, maxDecimals: 2);
            $discount = self::parseDecimalString($item['discount'] ?? null, maxDecimals: 2);

            $items[] = new ReceiptItemData(
                description: $description,
                quantity: $quantity,
                unitPrice: $unitPrice,
                discount: $discount,
                lineTotal: self::parseDecimalString($item['line_total'] ?? null, maxDecimals: 2)
                    ?? self::calculateLineTotal($quantity, $unitPrice, $discount),
            );
        }

        return $items;
    }

    /**
     * @param  numeric-string|null  $quantity
     * @param  numeric-string|null  $unitPrice
     * @param  numeric-string|null  $discount
     * @return numeric-string|null
     */
    private static function calculateLineTotal(?string $quantity, ?string $unitPrice, ?string $discount): ?string
    {
        if ($quantity === null || $unitPrice === null) {
            return null;
        }

        $lineTotal = bcround(bcsub(bcmul($quantity, $unitPrice, 5), $discount ?? '0', 5), 2);

        return bccomp($lineTotal, '0', 2) >= 0 ? $lineTotal : null;
    }

    /**
     * @return numeric-string|null
     */
    private static function parseDecimalString(mixed $value, int $maxDecimals, bool $requirePositive = false): ?string
    {
        if (is_int($value)) {
            $valid = $requirePositive ? $value > 0 : $value >= 0;

            return $valid ? (string) $value : null;
        }

        if (is_float($value)) {
            $valid = is_finite($value) && ($requirePositive ? $value > 0.0 : $value >= 0.0);

            if (!$valid) {
                return null;
            }

            $formatted = number_format($value, $maxDecimals, '.', '');

            if ($maxDecimals > 2) {
                $formatted = rtrim(rtrim($formatted, '0'), '.');
            }

            if (!is_numeric($formatted) || ($requirePositive && (float) $formatted <= 0.0)) {
                return null;
            }

            return $formatted;
        }

        if (!is_string($value)) {
            return null;
        }

        $trimmed = trim($value);
        $pattern = '/^\d+(?:\.\d{1,'.$maxDecimals.'})?$/';

        if (preg_match($pattern, $trimmed) !== 1 || !is_numeric($trimmed)) {
            return null;
        }

        if ($requirePositive && (float) $trimmed <= 0.0) {
            return null;
        }

        return $trimmed;
    }
}
