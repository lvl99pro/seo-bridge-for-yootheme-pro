<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use DateTimeZone;
use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Schema\TypedNodes;

final class TypedNodesTest extends TestCase
{
    private const PAGE = 'https://example.test/e/';

    /** @return array<string, string> */
    private static function event(string $name): array
    {
        return ['schema_type' => 'Event', 'event_name' => $name, 'event_start' => '2027-01-01', 'event_locality' => 'Rome'];
    }

    public function testBuildsOneNodePerValidElementWithDistinctIds(): void
    {
        $nodes = TypedNodes::build([self::event('A'), ['event_name' => 'invalid'], self::event('B')], self::PAGE, new DateTimeZone('UTC'));

        self::assertSame([self::PAGE . '#event', self::PAGE . '#event-2'], array_column($nodes, '@id'));
    }

    public function testEventsAndProductsAreCountedApart(): void
    {
        $product = ['schema_type' => 'Product', 'product_name' => 'Mug', 'product_offer_price' => '10', 'product_offer_currency' => 'EUR'];
        $nodes = TypedNodes::build([self::event('A'), $product, $product], self::PAGE, new DateTimeZone('UTC'));

        self::assertSame([self::PAGE . '#event', self::PAGE . '#product', self::PAGE . '#product-2'], array_column($nodes, '@id'));
    }

    public function testHostBusinessWithTheSameNameWins(): void
    {
        $graph = [['@type' => 'WebPage', '@id' => self::PAGE], ['@type' => ['Organization', 'Bakery'], 'name' => 'Corner Bakery']];
        $ours = [
            ['@type' => 'Bakery', '@id' => 'b1', 'name' => ' corner bakery '],
            ['@type' => 'Bakery', '@id' => 'b2', 'name' => 'Corner Bakery Downtown'],
            ['@type' => 'Event', '@id' => 'e1', 'name' => 'Corner Bakery'],
        ];

        self::assertSame(['b2', 'e1'], array_column(array_slice(TypedNodes::merge($graph, $ours), 2), '@id'));
    }

    public function testHostPlaceWithASubtypeOutsideOurListWins(): void
    {
        $graph = [['@type' => ['Organization', 'Place', 'AutoDealer'], 'name' => 'Car Corner']];

        self::assertSame($graph, TypedNodes::merge($graph, [['@type' => 'AutoRepair', '@id' => 'b1', 'name' => 'Car Corner']]));
    }

    public function testHostOrganizationWithASubtypeOutsideOurListWins(): void
    {
        // Rank Math Local SEO on a singular page: [<local business type>, "Organization"].
        $graph = [['@type' => ['Florist', 'Organization'], 'name' => 'Rose Corner']];

        self::assertSame($graph, TypedNodes::merge($graph, [['@type' => 'Store', '@id' => 'b1', 'name' => 'Rose Corner']]));
    }

    public function testSameNameWithoutABusinessTypeKeepsOurs(): void
    {
        // A plain publisher, a "Person + Organization" publisher or a page titled like the
        // business does not describe it: our node (hours, geo, address) stays.
        foreach ([['Organization'], ['Person', 'Organization'], ['WebPage']] as $type) {
            $merged = TypedNodes::merge([['@type' => $type, 'name' => 'Rose Corner']], [['@type' => 'Store', '@id' => 'b1', 'name' => 'Rose Corner']]);

            self::assertSame(['b1'], array_column(array_slice($merged, 1), '@id'), implode('+', $type));
        }
    }

    public function testUnknownTypeIsIgnored(): void
    {
        self::assertSame([], TypedNodes::build([['schema_type' => 'Recipe'] + self::event('A')], self::PAGE, new DateTimeZone('UTC')));
    }

    public function testListGraphGetsNodesLinkedToThePage(): void
    {
        $graph = TypedNodes::merge(
            [['@type' => 'Organization', '@id' => 'org'], ['@type' => 'WebPage', '@id' => self::PAGE]],
            [['@type' => 'Event', '@id' => self::PAGE . '#event']],
        );

        self::assertCount(3, $graph);
        self::assertSame(['@type' => 'Event', '@id' => self::PAGE . '#event', 'mainEntityOfPage' => ['@id' => self::PAGE]], $graph[2]);
    }

    public function testKeyedGraphKeepsKeys(): void
    {
        $graph = TypedNodes::merge(
            ['WebPage' => ['@type' => 'WebPage', '@id' => self::PAGE . '#webpage']],
            [['@type' => 'Event', '@id' => 'e1'], ['@type' => 'Event', '@id' => 'e2']],
        );

        self::assertSame(['WebPage', 'seoBridgeEvent1', 'seoBridgeEvent2'], array_keys($graph));
        $event = $graph['seoBridgeEvent2'] ?? null;
        self::assertIsArray($event);
        self::assertSame(['@id' => self::PAGE . '#webpage'], $event['mainEntityOfPage'] ?? null);
    }

    public function testNoPageNodeMeansNoLink(): void
    {
        $graph = TypedNodes::merge([], [['@type' => 'Event', '@id' => 'e1']]);

        self::assertSame([['@type' => 'Event', '@id' => 'e1']], $graph);
    }
}
