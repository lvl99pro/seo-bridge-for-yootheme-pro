<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Schema\PrimaryImage;

final class PrimaryImageTest extends TestCase
{
    private const PAGE = 'https://example.test/post/';
    private const OLD = 'https://example.test/old.jpg';
    private const NEW = 'https://example.test/new.jpg';
    private const META = ['width' => 1200, 'height' => 630];

    /** Yoast shape: the image node has its own fragment @id; nodes link to it. */
    public function testYoastStyleImageNodeGetsTheNewUrlAndKeepsItsId(): void
    {
        $graph = PrimaryImage::apply([
            ['@type' => 'Article', '@id' => self::PAGE . '#article', 'image' => ['@id' => self::PAGE . '#primaryimage'], 'thumbnailUrl' => self::OLD],
            ['@type' => 'WebPage', '@id' => self::PAGE, 'primaryImageOfPage' => ['@id' => self::PAGE . '#primaryimage'], 'thumbnailUrl' => self::OLD],
            ['@type' => 'ImageObject', '@id' => self::PAGE . '#primaryimage', 'url' => self::OLD, 'contentUrl' => self::OLD, 'width' => 1600, 'height' => 1000, 'caption' => 'Old caption'],
        ], self::NEW, self::META);

        $image = self::node($graph, 2);
        self::assertSame(self::PAGE . '#primaryimage', $image['@id']);
        self::assertSame(self::NEW, $image['url']);
        self::assertSame(self::NEW, $image['contentUrl']);
        self::assertSame(1200, $image['width']);
        self::assertSame(630, $image['height']);
        self::assertArrayNotHasKey('caption', $image, 'a caption of the old image would describe the wrong picture');
        self::assertSame(self::NEW, self::node($graph, 0)['thumbnailUrl']);
        self::assertSame(self::NEW, self::node($graph, 1)['thumbnailUrl']);
    }

    /** Rank Math shape: the image @id IS its URL, so the @id and every reference must follow. */
    public function testRankMathStyleUrlIdIsRewrittenEverywhere(): void
    {
        $graph = PrimaryImage::apply([
            'primaryImage' => ['@type' => 'ImageObject', '@id' => self::OLD, 'url' => self::OLD],
            'WebPage' => ['@type' => 'WebPage', '@id' => self::PAGE . '#webpage', 'primaryImageOfPage' => ['@id' => self::OLD]],
            'richSnippet' => ['@type' => 'BlogPosting', 'image' => ['@id' => self::OLD]],
        ], self::NEW, self::META);

        self::assertSame(self::NEW, self::node($graph, 'primaryImage')['@id']);
        self::assertSame(['@id' => self::NEW], self::node($graph, 'WebPage')['primaryImageOfPage']);
        self::assertSame(['@id' => self::NEW], self::node($graph, 'richSnippet')['image']);
    }

    public function testMissingPrimaryImageIsCreatedAndLinked(): void
    {
        $graph = PrimaryImage::apply([
            ['@type' => 'WebPage', '@id' => self::PAGE . '#webpage', 'url' => self::PAGE],
            ['@type' => 'Article', '@id' => self::PAGE . '#richSnippet'],
        ], self::NEW, self::META);

        $id = self::PAGE . '#primaryimage';
        self::assertSame(['@id' => $id], self::node($graph, 0)['primaryImageOfPage']);
        self::assertSame(['@id' => $id], self::node($graph, 1)['image']);
        self::assertSame(
            ['@type' => 'ImageObject', '@id' => $id, 'url' => self::NEW, 'contentUrl' => self::NEW, 'width' => 1200, 'height' => 630],
            self::node($graph, 2),
        );
    }

    public function testUnknownDimensionsAreLeftOut(): void
    {
        $graph = PrimaryImage::apply([
            ['@type' => 'WebPage', '@id' => self::PAGE],
            ['@type' => 'ImageObject', '@id' => 'x', 'url' => self::OLD, 'width' => 1600, 'height' => 1000],
        ], self::NEW, ['width' => 0, 'height' => 0]);

        $created = self::node($graph, 2);
        self::assertArrayNotHasKey('width', $created);
        self::assertArrayNotHasKey('height', $created);
    }

    public function testInlineImageObjectIsUpdatedInPlace(): void
    {
        $graph = PrimaryImage::apply([
            ['@type' => 'WebPage', 'primaryImageOfPage' => ['@type' => 'ImageObject', 'url' => self::OLD]],
        ], self::NEW, self::META);

        $inline = self::node($graph, 0)['primaryImageOfPage'];
        self::assertIsArray($inline);
        self::assertSame(self::NEW, $inline['url']);
    }

    public function testAioseoStyleInlineImagesFollowWithoutTouchingOthers(): void
    {
        // AIOSEO: the page and the post carry inline ImageObjects, no primaryImageOfPage.
        $graph = [
            ['@type' => 'WebPage', '@id' => self::PAGE . '#webpage', 'url' => self::PAGE,
                'image' => ['@type' => 'ImageObject', '@id' => self::PAGE . '#mainImage', 'url' => self::OLD, 'width' => 10, 'height' => 10]],
            ['@type' => 'BlogPosting', '@id' => self::PAGE . '#blogposting', 'image' => ['@type' => 'ImageObject', 'url' => self::OLD]],
            ['@type' => 'Event', '@id' => self::PAGE . '#event', 'image' => ['@type' => 'ImageObject', 'url' => 'https://example.test/other.jpg']],
        ];

        $out = PrimaryImage::apply($graph, self::NEW, self::META);
        $page = self::node($out, 0);
        $pageImage = is_array($page['image'] ?? null) ? $page['image'] : [];
        $post = self::node($out, 1);
        $postImage = is_array($post['image'] ?? null) ? $post['image'] : [];
        $event = self::node($out, 2);
        $eventImage = is_array($event['image'] ?? null) ? $event['image'] : [];

        self::assertSame([self::PAGE . '#mainImage', self::NEW, 1200], [$pageImage['@id'] ?? null, $pageImage['url'] ?? null, $pageImage['width'] ?? null]);
        self::assertSame(self::NEW, $postImage['url'] ?? null);
        self::assertSame('https://example.test/other.jpg', $eventImage['url'] ?? null);
        self::assertSame(['@id' => self::PAGE . '#primaryimage'], $page['primaryImageOfPage'] ?? null);
    }

    public function testGraphWithoutAPageIsUntouched(): void
    {
        $nodes = [['@type' => 'Organization', 'logo' => ['@id' => self::OLD]]];

        self::assertSame($nodes, PrimaryImage::apply($nodes, self::NEW, self::META));
    }

    public function testEmptyUrlChangesNothing(): void
    {
        $nodes = [['@type' => 'WebPage', '@id' => self::PAGE]];

        self::assertSame($nodes, PrimaryImage::apply($nodes, '', self::META));
    }

    /**
     * @param array<mixed> $graph
     *
     * @return array<mixed>
     */
    private static function node(array $graph, int|string $key): array
    {
        $node = $graph[$key] ?? null;
        self::assertIsArray($node);

        return $node;
    }
}
