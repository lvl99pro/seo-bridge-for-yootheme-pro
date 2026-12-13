<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Collector;
use SeoBridge\Core\Schema\HostSchema;
use SeoBridge\Core\Schema\ThemeSchema;

final class ThemeSchemaTest extends TestCase
{
    protected function setUp(): void
    {
        Collector::reset();
        HostSchema::reset();
    }

    public function testHostTypesAreRecordedIncludingTypeLists(): void
    {
        HostSchema::record([
            ['@type' => 'WebPage'],
            'breadcrumb' => ['@type' => ['BreadcrumbList', 'Thing']],
            'not a node',
        ]);

        self::assertTrue(HostSchema::has('WebPage'));
        self::assertTrue(HostSchema::has('BreadcrumbList'));
        self::assertFalse(HostSchema::has('Article'));
    }

    public function testBreadcrumbNestedInWebPageCounts(): void
    {
        // The SEO Framework's shape: the BreadcrumbList lives inside WebPage, not in the graph.
        HostSchema::record([
            ['@type' => 'WebSite', '@id' => 'https://example.test/#/schema/WebSite'],
            ['@type' => 'WebPage', 'breadcrumb' => ['@type' => 'BreadcrumbList', 'itemListElement' => [
                ['@type' => 'ListItem', 'position' => 1, 'name' => 'Home'],
            ]]],
        ]);

        self::assertTrue(HostSchema::has('BreadcrumbList'));
        self::assertTrue(ThemeSchema::suppressBreadcrumbs());
    }

    public function testBreadcrumbsAreKeptWhenNobodyElseDescribesThem(): void
    {
        HostSchema::record([['@type' => 'WebPage']]);

        self::assertFalse(ThemeSchema::suppressBreadcrumbs());
    }

    public function testBreadcrumbsAreSuppressedWhenTheHostHasThem(): void
    {
        HostSchema::record([['@type' => 'BreadcrumbList']]);

        self::assertTrue(ThemeSchema::suppressBreadcrumbs());
    }

    public function testBreadcrumbsAreSuppressedByTheNoSchemaSwitch(): void
    {
        Collector::collect(['seo_no_schema' => true]);

        self::assertTrue(ThemeSchema::suppressBreadcrumbs());
    }

    public function testRdfaIsStrippedAndMarkupKept(): void
    {
        $html = <<<'HTML'
            <nav aria-label="Breadcrumb"><ul class="uk-breadcrumb" vocab="https://schema.org/" typeof="BreadcrumbList">
            <li property="itemListElement" typeof="ListItem">
                <a href="/" property="item" typeof="WebPage"><span property="name">Home</span></a>
                <meta property="position" content="1">
            </li>
            <li><span aria-current="page">Post</span></li>
            </ul></nav>
            HTML;

        $out = ThemeSchema::stripRdfa($html);

        self::assertStringNotContainsString('vocab=', $out);
        self::assertStringNotContainsString('typeof=', $out);
        self::assertStringNotContainsString('property=', $out);
        self::assertStringNotContainsString('<meta', $out);
        self::assertStringContainsString('<a href="/"><span>Home</span></a>', $out);
        self::assertStringContainsString('aria-current="page"', $out);
        self::assertStringContainsString('<ul class="uk-breadcrumb">', $out);
    }

    public function testTextThatMentionsTheAttributesIsLeftAlone(): void
    {
        $html = '<span property="name">typeof="x" is just text</span>';

        self::assertSame('<span>typeof="x" is just text</span>', ThemeSchema::stripRdfa($html));
    }
}
