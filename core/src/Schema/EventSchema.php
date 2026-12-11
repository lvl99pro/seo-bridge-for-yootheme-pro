<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use DateTimeImmutable;
use DateTimeZone;
use SeoBridge\Core\Text;
use Throwable;

/**
 * schema.org Event node from the "Schema" element's props (type Event).
 *
 * Opt-in and backed by real fields only: when a field Google requires for an Event is missing or
 * invalid (name, start date, a location with an address or an online URL), no node is produced at
 * all. A partial Event is misleading structured data under Google's policies. Invalid optional
 * values (unparseable end date, non-numeric price, relative URL) are dropped one by one.
 */
final class EventSchema
{
    private const STATUS = [
        'scheduled' => 'EventScheduled',
        'cancelled' => 'EventCancelled',
        'postponed' => 'EventPostponed',
        'rescheduled' => 'EventRescheduled',
        'moved_online' => 'EventMovedOnline',
    ];

    private const ATTENDANCE = [
        'offline' => 'OfflineEventAttendanceMode',
        'online' => 'OnlineEventAttendanceMode',
        'mixed' => 'MixedEventAttendanceMode',
    ];

    // Not specified ('') stays out of the node: claiming tickets are in stock is a promise.
    private const AVAILABILITY = [
        'in_stock' => 'InStock',
        'limited' => 'LimitedAvailability',
        'pre_order' => 'PreOrder',
        'sold_out' => 'SoldOut',
    ];

    /**
     * @param array<string, mixed>           $props
     * @param string                         $pageUrl  absolute URL of the page; the node's @id hangs off it
     * @param DateTimeZone                   $timezone for dates given without an offset (the site's zone)
     * @param int                            $index    1 for the first Event on the page, 2 for the next…
     * @param (callable(string): string)|null $absolute turns a relative path/URL into an absolute URL
     *
     * @return ?array<string, mixed>
     */
    public static function fromProps(array $props, string $pageUrl, DateTimeZone $timezone, int $index = 1, ?callable $absolute = null): ?array
    {
        $name = Text::plain($props['event_name'] ?? '');
        $start = self::date($props['event_start'] ?? null, $timezone);
        $attendance = self::choice($props['event_attendance'] ?? null, self::ATTENDANCE, 'offline');
        $location = self::location($props, $attendance, $absolute);

        if ($name === '' || $start === null || $location === null) {
            return null;
        }

        $node = [
            '@type' => 'Event',
            '@id' => strtok($pageUrl, '#') . ($index > 1 ? "#event-{$index}" : '#event'),
            'name' => $name,
            'startDate' => $start->format('c'),
        ];

        $end = self::date($props['event_end'] ?? null, $timezone);

        if ($end !== null && $end >= $start) {
            $node['endDate'] = $end->format('c');
        }

        $description = Text::plain($props['event_description'] ?? '', 5000);

        if ($description !== '') {
            $node['description'] = $description;
        }

        $image = self::url($props['event_image'] ?? null, $absolute);

        if ($image !== '') {
            $node['image'] = [$image];
        }

        $node['eventAttendanceMode'] = 'https://schema.org/' . self::ATTENDANCE[$attendance];
        $node['eventStatus'] = 'https://schema.org/' . self::STATUS[self::choice($props['event_status'] ?? null, self::STATUS, 'scheduled')];
        $node['location'] = $location;

        if (($offer = self::offer($props, $timezone, $absolute)) !== null) {
            $node['offers'] = $offer;
        }

        foreach (['organizer' => 'Organization', 'performer' => 'PerformingGroup'] as $role => $type) {
            $value = Text::plain($props["event_{$role}"] ?? '');

            if ($value !== '') {
                $node[$role] = ['@type' => $type, 'name' => $value];
            }
        }

        return $node;
    }

    /**
     * @param array<string, mixed>           $props
     * @param (callable(string): string)|null $absolute
     *
     * @return array<string, mixed>|list<array<string, mixed>>|null
     */
    private static function location(array $props, string $attendance, ?callable $absolute): ?array
    {
        $place = null;
        $address = array_filter([
            'streetAddress' => Text::plain($props['event_street'] ?? ''),
            'addressLocality' => Text::plain($props['event_locality'] ?? ''),
            'postalCode' => Text::plain($props['event_postal_code'] ?? ''),
            'addressRegion' => Text::plain($props['event_region'] ?? ''),
            'addressCountry' => Text::plain($props['event_country'] ?? ''),
        ], static fn(string $v): bool => $v !== '');

        // Google needs a findable address: at least a street or a locality.
        if (isset($address['streetAddress']) || isset($address['addressLocality'])) {
            $place = array_filter([
                '@type' => 'Place',
                'name' => Text::plain($props['event_location_name'] ?? ''),
                'address' => ['@type' => 'PostalAddress'] + $address,
            ], static fn($v): bool => $v !== '');
        }

        $online = self::url($props['event_online_url'] ?? null, $absolute);
        $virtual = $online === '' ? null : ['@type' => 'VirtualLocation', 'url' => $online];

        return match ($attendance) {
            'online' => $virtual,
            'mixed' => $place !== null && $virtual !== null ? [$place, $virtual] : null,
            default => $place,
        };
    }

    /**
     * @param array<string, mixed>           $props
     * @param (callable(string): string)|null $absolute
     *
     * @return ?array<string, string>
     */
    private static function offer(array $props, DateTimeZone $timezone, ?callable $absolute): ?array
    {
        $url = self::url($props['event_offer_url'] ?? null, $absolute);

        if ($url === '') {
            return null;
        }

        $offer = ['@type' => 'Offer', 'url' => $url];
        $price = is_scalar($props['event_offer_price'] ?? null) ? str_replace(',', '.', trim((string) $props['event_offer_price'])) : '';

        if (is_numeric($price) && (float) $price >= 0) {
            $offer['price'] = $price;
        }

        $currency = is_scalar($props['event_offer_currency'] ?? null) ? strtoupper(trim((string) $props['event_offer_currency'])) : '';

        if (preg_match('/^[A-Z]{3}$/', $currency)) {
            $offer['priceCurrency'] = $currency;
        }

        $availability = $props['event_offer_availability'] ?? null;

        if (is_string($availability) && isset(self::AVAILABILITY[$availability])) {
            $offer['availability'] = 'https://schema.org/' . self::AVAILABILITY[$availability];
        }

        // When tickets go on sale.
        if (($validFrom = self::date($props['event_offer_valid_from'] ?? null, $timezone)) !== null) {
            $offer['validFrom'] = $validFrom->format('c');
        }

        return $offer;
    }

    private static function date(mixed $value, DateTimeZone $timezone): ?DateTimeImmutable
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
    private static function url(mixed $value, ?callable $absolute): string
    {
        $value = is_scalar($value) ? trim((string) $value) : '';

        if ($value !== '' && $absolute !== null && !preg_match('#^https?://#i', $value)) {
            $value = $absolute($value);
        }

        return preg_match('#^https?://\S+$#i', $value) ? $value : '';
    }

    /**
     * @param array<string, string> $choices
     */
    private static function choice(mixed $value, array $choices, string $default): string
    {
        return is_string($value) && isset($choices[$value]) ? $value : $default;
    }
}
