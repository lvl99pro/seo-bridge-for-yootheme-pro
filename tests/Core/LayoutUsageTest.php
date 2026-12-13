<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoBridge\Core\LayoutUsage;

final class LayoutUsageTest extends TestCase
{
    /**
     * @param list<array<mixed>> $elements
     *
     * @return array<mixed>
     */
    private static function layout(array $elements): array
    {
        return ['type' => 'layout', 'children' => [
            ['type' => 'section', 'children' => [['type' => 'row', 'children' => [['type' => 'column', 'children' => $elements]]]]],
        ]];
    }

    /** @return array<string, mixed> */
    private static function bind(string $name): array
    {
        return ['name' => $name, 'filters' => ['search' => '']];
    }

    public function testFindsElementsDepthFirstInLayoutOrder(): void
    {
        $layout = self::layout([['type' => 'seo_schema'], ['type' => 'text'], ['type' => 'seo_bridge']]);

        self::assertSame(['seo_schema', 'seo_bridge'], array_column(LayoutUsage::findNodes($layout), 'type'));
    }

    public function testSummarizesBoundAndTypedFieldsInElementOrder(): void
    {
        $usage = LayoutUsage::summarize(self::layout([
            ['type' => 'seo_bridge', 'props' => ['seo_image' => 'images/a.jpg', 'seo_title' => '  '], 'source' => [
                'query' => ['name' => 'posts.singlePost'],
                'props' => ['seo_description' => self::bind('excerpt'), 'seo_title' => self::bind('title')],
            ]],
        ]));

        self::assertSame(1, $usage['seo_bridge']);
        self::assertSame(['seo_title' => 'dynamic', 'seo_description' => 'dynamic', 'seo_image' => 'static'], $usage['fields']);
    }

    public function testOnlyTheFirstElementWithValuesCounts(): void
    {
        $usage = LayoutUsage::summarize(self::layout([
            ['type' => 'seo_bridge', 'props' => []],
            ['type' => 'seo_bridge', 'props' => ['seo_title' => 'Fixed']],
            ['type' => 'seo_bridge', 'props' => ['seo_description' => 'Ignored: the head already has values']],
        ]));

        self::assertSame(3, $usage['seo_bridge']);
        self::assertSame(['seo_title' => 'static'], $usage['fields']);
    }

    public function testSchemaTypesDefaultToEventAndAreListedOnce(): void
    {
        $usage = LayoutUsage::summarize(self::layout([
            ['type' => 'seo_schema', 'props' => []],
            ['type' => 'seo_schema', 'props' => ['schema_type' => 'Product']],
            ['type' => 'seo_schema', 'props' => ['schema_type' => 'Event']],
        ]));

        self::assertSame(3, $usage['seo_schema']);
        self::assertSame(['Event', 'Product'], $usage['schema_types']);
        self::assertFalse(LayoutUsage::isEmpty($usage));
    }

    public function testListsOnlyTemplatesWithElements(): void
    {
        $templates = [
            'aaa' => ['type' => 'single-post', 'name' => 'Post', 'query' => ['terms' => [], 'locale' => ''], 'layout' => self::layout([['type' => 'seo_bridge', 'props' => ['seo_title' => 'T']]])],
            'bbb' => ['type' => 'archive-post', 'name' => 'Blog', 'layout' => self::layout([['type' => 'text']])],
            'ccc' => ['type' => 'taxonomy-category', 'name' => '', 'status' => 'disabled', 'query' => ['terms' => [3]], 'layout' => self::layout([['type' => 'seo_schema']])],
            'bad' => 'not a template',
        ];

        $found = LayoutUsage::templates($templates);

        self::assertSame(['aaa', 'ccc'], array_column($found, 'id'));
        self::assertSame(['Post', 'ccc'], array_column($found, 'name'), 'unnamed template falls back to its ID');
        self::assertSame([false, true], array_column($found, 'conditions'));
        self::assertSame([false, true], array_column($found, 'disabled'));
    }

    public function testToleratesMissingOrMalformedStorage(): void
    {
        self::assertSame([], LayoutUsage::templates(null));
        self::assertTrue(LayoutUsage::isEmpty(LayoutUsage::summarize(['type' => 'layout', 'children' => 'x'])));
    }
}
