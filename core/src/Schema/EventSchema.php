<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use DateTimeZone;
use SeoBridge\Core\Text;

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
        $start = Fields::date($props['event_start'] ?? null, $timezone);
        $attendance = Fields::choice($props['event_attendance'] ?? null, self::ATTENDANCE, 'offline');
        $location = self::location($props, $attendance, $absolute);

        if ($name === '' || $start === null || $location === null) {
            return null;
        }

        $node = [
            '@type' => 'Event',
            '@id' => strtok($pageUrl, '#') . ($index > 1 ? "#event-{$index}" : '#event'),
            'name' => $name,
            'startDate' => (string) Fields::iso($props['event_start'] ?? null, $timezone),
        ];

        $end = Fields::date($props['event_end'] ?? null, $timezone);

        if ($end !== null && $end >= $start) {
            $node['endDate'] = (string) Fields::iso($props['event_end'] ?? null, $timezone);
        }

        $description = Text::plain($props['event_description'] ?? '', 5000);

        if ($description !== '') {
            $node['description'] = $description;
        }

        $image = Fields::url($props['event_image'] ?? null, $absolute);

        if ($image !== '') {
            $node['image'] = [$image];
        }

        $node['eventAttendanceMode'] = 'https://schema.org/' . self::ATTENDANCE[$attendance];
        $node['eventStatus'] = 'https://schema.org/' . self::STATUS[Fields::choice($props['event_status'] ?? null, self::STATUS, 'scheduled')];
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

        $online = Fields::url($props['event_online_url'] ?? null, $absolute);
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
        $url = Fields::url($props['event_offer_url'] ?? null, $absolute);

        if ($url === '') {
            return null;
        }

        // A price means nothing without its currency: both or neither.
        $price = Fields::price($props['event_offer_price'] ?? null);
        $currency = Fields::currency($props['event_offer_currency'] ?? null);

        if ($price === null || $currency === null) {
            $price = $currency = null;
        }

        $offer = array_filter([
            '@type' => 'Offer',
            'url' => $url,
            'price' => $price,
            'priceCurrency' => $currency,
            'availability' => Fields::availability($props['event_offer_availability'] ?? null),
            // When tickets go on sale.
            'validFrom' => Fields::iso($props['event_offer_valid_from'] ?? null, $timezone),
        ], static fn(?string $v): bool => $v !== null);

        return $offer;
    }
}
