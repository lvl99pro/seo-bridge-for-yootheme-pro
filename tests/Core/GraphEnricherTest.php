<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Schema\GraphEnricher;

final class GraphEnricherTest extends TestCase
{
    private const ROOT = 'https://example.test/';
    private const IMAGE = 'https://example.test/images/bridge.jpg';

    /**
     * @param array<mixed> $graph
     *
     * @return array<mixed>
     */
    private static function node(array $graph, int $index): array
    {
        $node = $graph[$index] ?? null;
        self::assertIsArray($node);

        return $node;
    }

    public function testWebPageGetsThePrimaryImage(): void
    {
        $graph = GraphEnricher::enrich([['@type' => 'WebPage', '@id' => 'x']], self::IMAGE, self::ROOT);

        self::assertSame(['@type' => 'ImageObject', 'url' => self::IMAGE], self::node($graph, 0)['primaryImageOfPage']);
    }

    public function testWebPageImageAlreadySetIsKept(): void
    {
        $own = ['@type' => 'ImageObject', 'url' => 'https://example.test/own.jpg'];
        $graph = GraphEnricher::enrich([['@type' => 'WebPage', 'primaryImageOfPage' => $own]], self::IMAGE, self::ROOT);

        self::assertSame($own, self::node($graph, 0)['primaryImageOfPage']);
    }

    public function testArticleWithoutImageGetsTheBridgeImage(): void
    {
        $graph = GraphEnricher::enrich([['@type' => 'Article', 'headline' => 'H']], self::IMAGE, self::ROOT);

        self::assertSame(self::IMAGE, self::node($graph, 0)['image']);
    }

    public function testArticleOwnImageWinsButBecomesAbsolute(): void
    {
        $graph = GraphEnricher::enrich([['@type' => 'BlogPosting', 'image' => 'images/own.jpg']], self::IMAGE, self::ROOT);

        self::assertSame('https://example.test/images/own.jpg', self::node($graph, 0)['image']);
    }

    public function testRelativeThumbnailBecomesAbsolute(): void
    {
        // Joomla's cleanImageUrl already drops the "#joomlaImage://" suffix; a leading slash is fine too.
        $graph = GraphEnricher::enrich([['@type' => 'Article', 'thumbnailUrl' => '/images/t.png']], '', self::ROOT);

        self::assertSame('https://example.test/images/t.png', self::node($graph, 0)['thumbnailUrl']);
    }

    public function testAbsoluteAndProtocolRelativeUrlsAreLeftAlone(): void
    {
        $node = ['@type' => 'Article', 'image' => '//cdn.test/a.jpg', 'thumbnailUrl' => 'http://other.test/b.jpg'];
        $graph = GraphEnricher::enrich([$node], self::IMAGE, self::ROOT);

        self::assertSame('//cdn.test/a.jpg', self::node($graph, 0)['image']);
        self::assertSame('http://other.test/b.jpg', self::node($graph, 0)['thumbnailUrl']);
    }

    public function testTypeGivenAsAListIsRecognised(): void
    {
        $graph = GraphEnricher::enrich([['@type' => ['Article', 'Thing']]], self::IMAGE, self::ROOT);

        self::assertSame(self::IMAGE, self::node($graph, 0)['image']);
    }

    public function testOtherNodesAreUntouched(): void
    {
        $nodes = [['@type' => 'Organization', 'name' => 'O'], ['@type' => 'WebSite', 'url' => self::ROOT], 'not-a-node'];

        self::assertSame($nodes, GraphEnricher::enrich($nodes, self::IMAGE, self::ROOT));
    }

    public function testWithoutABridgeImageNothingIsAdded(): void
    {
        $graph = GraphEnricher::enrich([['@type' => 'WebPage'], ['@type' => 'Article']], '', self::ROOT);

        self::assertArrayNotHasKey('primaryImageOfPage', self::node($graph, 0));
        self::assertArrayNotHasKey('image', self::node($graph, 1));
    }
}
