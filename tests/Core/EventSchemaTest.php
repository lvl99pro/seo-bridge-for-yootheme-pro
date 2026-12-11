<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Schema\EventSchema;

final class EventSchemaTest extends TestCase
{
    private const PAGE = 'https://example.test/events/concert/';

    /**
     * @param array<string, mixed> $props
     *
     * @return ?array<string, mixed>
     */
    private static function node(array $props): ?array
    {
        return EventSchema::fromProps($props, self::PAGE, new DateTimeZone('America/Sao_Paulo'));
    }

    /** @return array<string, mixed> */
    private static function minimal(): array
    {
        return [
            'event_name' => 'Spring concert',
            'event_start' => '2027-03-20 19:30',
            'event_location_name' => 'City Hall',
            'event_locality' => 'Curitiba',
        ];
    }

    public function testMinimalPhysicalEvent(): void
    {
        self::assertSame([
            '@type' => 'Event',
            '@id' => self::PAGE . '#event',
            'name' => 'Spring concert',
            'startDate' => '2027-03-20T19:30:00-03:00',
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'eventStatus' => 'https://schema.org/EventScheduled',
            'location' => [
                '@type' => 'Place',
                'name' => 'City Hall',
                'address' => ['@type' => 'PostalAddress', 'addressLocality' => 'Curitiba'],
            ],
        ], self::node(self::minimal()));
    }

    /** @return iterable<string, array{string}> */
    public static function requiredFields(): iterable
    {
        yield 'name' => ['event_name'];
        yield 'start date' => ['event_start'];
    }

    #[DataProvider('requiredFields')]
    public function testMissingRequiredFieldGivesNoNode(string $field): void
    {
        // A partial Event is misleading schema (Google policy): emit nothing instead.
        self::assertNull(self::node([$field => ''] + self::minimal()));
    }

    public function testPhysicalEventNeedsAnAddress(): void
    {
        self::assertNull(self::node(['event_locality' => ''] + self::minimal()));
    }

    public function testUnparseableDateGivesNoNode(): void
    {
        self::assertNull(self::node(['event_start' => 'next friday-ish'] + self::minimal()));
    }

    public function testDateWithOffsetKeepsIt(): void
    {
        $node = self::node(['event_start' => '2027-03-20T19:30:00+01:00'] + self::minimal());

        self::assertSame('2027-03-20T19:30:00+01:00', $node['startDate'] ?? null);
    }

    public function testOnlineEventUsesAVirtualLocation(): void
    {
        $node = self::node([
            'event_attendance' => 'online',
            'event_online_url' => 'https://stream.example.test/live',
            'event_location_name' => '',
            'event_locality' => '',
        ] + self::minimal());

        self::assertSame('https://schema.org/OnlineEventAttendanceMode', $node['eventAttendanceMode'] ?? null);
        self::assertSame(['@type' => 'VirtualLocation', 'url' => 'https://stream.example.test/live'], $node['location'] ?? null);
    }

    public function testOnlineEventWithoutUrlGivesNoNode(): void
    {
        self::assertNull(self::node(['event_attendance' => 'online'] + self::minimal()));
    }

    public function testMixedEventListsBothLocations(): void
    {
        $node = self::node(['event_attendance' => 'mixed', 'event_online_url' => 'https://stream.example.test/'] + self::minimal());

        self::assertSame('Place', self::at($node, 'location', 0, '@type'));
        self::assertSame('VirtualLocation', self::at($node, 'location', 1, '@type'));
    }

    public function testOptionalFields(): void
    {
        $node = self::node([
            'event_end' => '2027-03-20 22:00',
            'event_description' => '<p>An evening of <b>music</b>.</p>',
            'event_image' => 'https://example.test/poster.jpg',
            'event_status' => 'postponed',
            'event_street' => 'Rua XV, 100',
            'event_postal_code' => '80000-000',
            'event_region' => 'PR',
            'event_country' => 'BR',
            'event_offer_url' => 'https://example.test/tickets',
            'event_offer_price' => '45,50',
            'event_offer_currency' => 'brl',
            'event_offer_availability' => 'pre_order',
            'event_offer_valid_from' => '2027-01-10 09:00',
            'event_organizer' => 'Music Society',
            'event_performer' => 'City Orchestra',
        ] + self::minimal());

        self::assertSame('2027-03-20T22:00:00-03:00', $node['endDate'] ?? null);
        self::assertSame('An evening of music.', $node['description'] ?? null);
        self::assertSame(['https://example.test/poster.jpg'], $node['image'] ?? null);
        self::assertSame('https://schema.org/EventPostponed', $node['eventStatus'] ?? null);
        self::assertSame([
            '@type' => 'PostalAddress',
            'streetAddress' => 'Rua XV, 100',
            'addressLocality' => 'Curitiba',
            'postalCode' => '80000-000',
            'addressRegion' => 'PR',
            'addressCountry' => 'BR',
        ], self::at($node, 'location', 'address'));
        self::assertSame([
            '@type' => 'Offer',
            'url' => 'https://example.test/tickets',
            'price' => '45.50',
            'priceCurrency' => 'BRL',
            'availability' => 'https://schema.org/PreOrder',
            'validFrom' => '2027-01-10T09:00:00-03:00',
        ], $node['offers'] ?? null);
        self::assertSame(['@type' => 'Organization', 'name' => 'Music Society'], $node['organizer'] ?? null);
        self::assertSame(['@type' => 'PerformingGroup', 'name' => 'City Orchestra'], $node['performer'] ?? null);
    }

    public function testPriceWithoutAValidCurrencyIsDropped(): void
    {
        $node = self::node(['event_offer_url' => 'https://example.test/t', 'event_offer_price' => '10', 'event_offer_currency' => 'R$'] + self::minimal());

        self::assertSame(['@type' => 'Offer', 'url' => 'https://example.test/t'], $node['offers'] ?? null);
    }

    public function testAllDayEventKeepsDates(): void
    {
        $node = self::node(['event_start' => '2027-03-20', 'event_end' => '2027-03-22'] + self::minimal());

        self::assertSame('2027-03-20', $node['startDate'] ?? null);
        self::assertSame('2027-03-22', $node['endDate'] ?? null);
    }

    public function testEndBeforeStartIsDropped(): void
    {
        $node = self::node(['event_end' => '2027-03-19 10:00'] + self::minimal());

        self::assertArrayNotHasKey('endDate', $node ?? []);
    }

    public function testBadOfferValuesAreDropped(): void
    {
        $node = self::node([
            'event_offer_url' => 'https://example.test/t',
            'event_offer_price' => 'free-ish',
            'event_offer_currency' => 'reais',
            'event_offer_availability' => 'plenty',
            'event_offer_valid_from' => 'next monday',
        ] + self::minimal());

        self::assertSame(['@type' => 'Offer', 'url' => 'https://example.test/t'], $node['offers'] ?? null);
    }

    public function testRelativeImageAndUrlsAreDropped(): void
    {
        $node = self::node(['event_image' => 'images/poster.jpg', 'event_offer_url' => '/tickets'] + self::minimal());

        self::assertArrayNotHasKey('image', $node ?? []);
        self::assertArrayNotHasKey('offers', $node ?? []);
    }

    public function testIdSuffixForASecondEvent(): void
    {
        $node = EventSchema::fromProps(self::minimal(), self::PAGE, new DateTimeZone('UTC'), 2);

        self::assertSame(self::PAGE . '#event-2', $node['@id'] ?? null);
    }

    /** Value at a nested path, asserting every level on the way is an array. */
    private static function at(mixed $value, int|string ...$path): mixed
    {
        foreach ($path as $key) {
            self::assertIsArray($value);
            $value = $value[$key] ?? null;
        }

        return $value;
    }
}
