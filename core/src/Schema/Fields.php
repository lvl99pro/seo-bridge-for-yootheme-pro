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
    private const DATE = '/^(\d{4})-(\d{2})-(\d{2})(?:[ T]((?:[01]\d|2[0-3]):[0-5]\d(?::[0-5]\d(?:\.\d{1,6})?)?)(Z|[+-](?:[01]\d|2[0-3]):?[0-5]\d)?)?$/';

    private const AVAILABILITY = [
        'in_stock' => 'InStock',
        'out_of_stock' => 'OutOfStock',
        'limited' => 'LimitedAvailability',
        'pre_order' => 'PreOrder',
        'back_order' => 'BackOrder',
        'sold_out' => 'SoldOut',
        'discontinued' => 'Discontinued',
    ];

    /**
     * The whole value must be a real date: YYYY-MM-DD, optionally a time (HH:MM[:SS[.fraction]])
     * and an offset. Impossible dates (2026-02-31) and relative text ("2026-12-11 +1 week") are rejected
     * instead of being rolled over by PHP.
     */
    public static function date(mixed $value, DateTimeZone $timezone): ?DateTimeImmutable
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if (!preg_match(self::DATE, $value, $m) || !checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        try {
            $date = new DateTimeImmutable($value, $timezone);

            // UTC ("Z") is what YOOtheme's calendar field stores after converting from the site's
            // zone: show it back in that zone, so a date-only output (priceValidUntil) is the day
            // the user picked. Any other explicit offset is kept (an event in another country).
            return ($m[5] ?? '') === 'Z' ? $date->setTimezone($timezone) : $date;
        } catch (Throwable) {
            return null;
        }
    }

    /** ISO 8601 for output: a date stays a date (all-day), a date with a time gets its offset. */
    public static function iso(mixed $value, DateTimeZone $timezone): ?string
    {
        $date = self::date($value, $timezone);

        if ($date === null) {
            return null;
        }

        return self::hasTime($value) ? $date->format('c') : $date->format('Y-m-d');
    }

    public static function hasTime(mixed $value): bool
    {
        return is_scalar($value) && preg_match(self::DATE, trim((string) $value), $m) === 1 && ($m[4] ?? '') !== '';
    }

    /**
     * An absolute http(s) URL, safe to print in any JSON-LD block: spaces and non-ASCII are
     * percent-encoded; quotes, angle brackets, backslashes and backticks reject the URL, so no
     * value can close the <script> element even where a host prints JSON with unescaped slashes.
     *
     * @param (callable(string): string)|null $absolute
     */
    public static function url(mixed $value, ?callable $absolute): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if ($value !== '' && $absolute !== null && !preg_match('#^https?://#i', $value)) {
            $value = $absolute($value);
        }

        $value = (string) preg_replace_callback('/[^\x21-\x7E]/', static fn(array $m): string => rawurlencode($m[0]), $value);

        if (!preg_match('~^https?://[^/?#]+~i', $value) || preg_match('/[<>"\'\\\\`]/', $value)) {
            return '';
        }

        return filter_var($value, FILTER_VALIDATE_URL) !== false ? $value : '';
    }

    /**
     * Percent-encodes every character a URL may not hold raw (RFC 3986), plus quotes. For the page
     * URL, which is built from the request: a crafted path ("/x/\"</script>") must not reach a host
     * that prints JSON with unescaped slashes.
     */
    public static function encodeUnsafe(string $url): string
    {
        return (string) preg_replace_callback(
            "~[^A-Za-z0-9\\-._\\~:/?#\\[\\]@!$&()*+,;=%]~",
            static fn(array $m): string => rawurlencode($m[0]),
            $url,
        );
    }

    /** Tracking parameters carry no meaning for an entity URL and must not leak into the markup. */
    public static function withoutTracking(string $url): string
    {
        $parts = explode('?', $url, 2);

        if (count($parts) < 2) {
            return $url;
        }

        $query = (string) strtok($parts[1], '#');
        $fragment = str_contains($parts[1], '#') ? substr($parts[1], strpos($parts[1], '#') + 1) : null;
        $kept = array_filter(explode('&', $query), static fn(string $pair): bool => $pair !== '' && !preg_match('/^(utm_[^=]*|fbclid|gclid|dclid|msclkid|mc_cid|mc_eid|_ga|_gl)(=|$)/i', $pair));

        return $parts[0] . ($kept !== [] ? '?' . implode('&', $kept) : '') . ($fragment !== null ? "#{$fragment}" : '');
    }

    /** @param array<string, string> $choices */
    public static function choice(mixed $value, array $choices, string $default): string
    {
        return is_string($value) && isset($choices[$value]) ? $value : $default;
    }

    /** A non-negative number with a dot decimal ("45,50" → "45.50"). */
    public static function price(mixed $value): ?string
    {
        $price = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';

        // Digits with an optional decimal part: no sign, exponent ("1e3"), symbol or separator.
        return preg_match('/^\d+(\.\d+)?$/', $price) ? $price : null;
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
