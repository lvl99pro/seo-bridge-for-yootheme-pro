<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use DateTimeImmutable;
use DateTimeZone;
use Throwable;

/**
 * Validation shared by the typed schema builders. Each helper returns null (or '') for a value
 * that would make invalid structured data, so the caller drops that key instead of guessing.
 */
final class Fields
{
    /** Google's availability values; short names map to https://schema.org/… URLs. */
    private const AVAILABILITY = [
        'in_stock' => 'InStock',
        'out_of_stock' => 'OutOfStock',
        'limited' => 'LimitedAvailability',
        'pre_order' => 'PreOrder',
        'back_order' => 'BackOrder',
        'sold_out' => 'SoldOut',
        'discontinued' => 'Discontinued',
    ];

    public static function date(mixed $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        // Free text such as "next friday" parses in PHP but is not a date anybody wrote down.
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}/', $value)) {
            return null;
        }

        try {
            return new DateTimeImmutable($value, $timezone);
        } catch (Throwable) {
            return null;
        }
    }

    /** @param (callable(string): string)|null $absolute */
    public static function url(mixed $value, ?callable $absolute): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if ($value !== '' && $absolute !== null && !preg_match('#^https?://#i', $value)) {
            $value = $absolute($value);
        }

        return preg_match('#^https?://\S+$#i', $value) ? $value : '';
    }

    /** @param array<string, string> $choices */
    public static function choice(mixed $value, array $choices, string $default): string
    {
        return is_string($value) && isset($choices[$value]) ? $value : $default;
    }

    /** A non-negative number with a dot decimal ("45,50" → "45.50"); no symbols or separators. */
    public static function price(mixed $value): ?string
    {
        $price = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';

        return is_numeric($price) && (float) $price >= 0 ? $price : null;
    }

    /** ISO 4217 code, upper-cased. */
    public static function currency(mixed $value): ?string
    {
        $currency = is_scalar($value) ? strtoupper(trim((string) $value)) : '';

        return preg_match('/^[A-Z]{3}$/', $currency) ? $currency : null;
    }

    /** Not specified or unknown → null: claiming stock is a promise, never assumed. */
    public static function availability(mixed $value): ?string
    {
        return is_string($value) && isset(self::AVAILABILITY[$value]) ? 'https://schema.org/' . self::AVAILABILITY[$value] : null;
    }
}
