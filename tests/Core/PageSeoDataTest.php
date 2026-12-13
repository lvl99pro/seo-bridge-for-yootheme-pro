<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoBridge\Core\PageSeoData;

final class PageSeoDataTest extends TestCase
{
    public function testReadsTheThreeProps(): void
    {
        $data = PageSeoData::fromProps([
            'seo_title' => 'Title',
            'seo_description' => 'Description',
            'seo_image' => 'images/a.jpg',
        ]);

        self::assertSame('Title', $data->title);
        self::assertSame('Description', $data->description);
        self::assertSame('images/a.jpg', $data->image);
        self::assertFalse($data->isEmpty());
    }

    public function testMissingPropsGiveAnEmptyObject(): void
    {
        $data = PageSeoData::fromProps(['name' => 'irrelevant']);

        self::assertSame('', $data->title);
        self::assertTrue($data->isEmpty());
    }

    /** @return iterable<string, array{mixed, string}> */
    public static function textCases(): iterable
    {
        yield 'html tags are removed' => ['Spike <b>teaser</b> text', 'Spike teaser text'];
        yield 'entities are decoded' => ['Fish &amp; Chips &quot;today&quot;', 'Fish & Chips "today"'];
        yield 'whitespace is collapsed' => ["  one\n\ttwo   three  ", 'one two three'];
        yield 'block html keeps word boundaries' => ['<p>First</p><p>Second</p>', 'First Second'];
        yield 'non-breaking spaces are collapsed' => ['one&nbsp;&nbsp;two&nbsp;', 'one two'];
        yield 'escaped markup does not come back as tags' => ['&lt;script&gt;alert(1)&lt;/script&gt;Hi', 'alert(1)Hi'];
        yield 'a lone less-than sign survives' => ['a &lt; b', 'a < b'];
        yield 'invalid utf-8 keeps the rest of the text' => ["Caf\xE9 menu <b>today</b>", 'Caf? menu today'];
        yield 'integers become text' => [2026, '2026'];
        yield 'null is empty' => [null, ''];
        yield 'arrays are ignored, not "Array"' => [['nested' => 'value'], ''];
    }

    #[DataProvider('textCases')]
    public function testTitleIsNormalisedToPlainText(mixed $raw, string $expected): void
    {
        self::assertSame($expected, PageSeoData::fromProps(['seo_title' => $raw])->title);
    }

    public function testLongDescriptionIsCutTo300CharactersWithAnEllipsis(): void
    {
        $description = PageSeoData::fromProps(['seo_description' => str_repeat('é', 400)])->description;

        self::assertSame(300, mb_strlen($description));
        self::assertStringEndsWith('…', $description);
    }

    public function testDescriptionAtTheLimitIsKept(): void
    {
        $text = str_repeat('a', 300);

        self::assertSame($text, PageSeoData::fromProps(['seo_description' => $text])->description);
    }

    public function testTitleIsNotCut(): void
    {
        $title = str_repeat('t', 400);

        self::assertSame($title, PageSeoData::fromProps(['seo_title' => $title])->title);
    }

    public function testImageIsTrimmedButOtherwiseUntouched(): void
    {
        $data = PageSeoData::fromProps(['seo_image' => "  images/a b&c.jpg \n"]);

        self::assertSame('images/a b&c.jpg', $data->image);
    }

    public function testNonStringImageIsIgnored(): void
    {
        self::assertSame('', PageSeoData::fromProps(['seo_image' => ['url' => 'x.jpg']])->image);
    }

    /** @return iterable<string, array{mixed, bool}> */
    public static function switchValues(): iterable
    {
        yield 'builder checkbox on' => [true, true];
        yield 'string one' => ['1', true];
        yield 'string true' => ['true', true];
        yield 'off' => [false, false];
        yield 'empty string' => ['', false];
        yield 'array' => [['on'], false];
    }

    #[DataProvider('switchValues')]
    public function testNoSchemaSwitchIsReadAsABoolean(mixed $raw, bool $expected): void
    {
        self::assertSame($expected, PageSeoData::fromProps(['seo_no_schema' => $raw])->noSchema);
    }

    public function testTheSwitchAloneIsNotEmpty(): void
    {
        // A page may only want its structured data removed, with no head values.
        self::assertFalse(PageSeoData::fromProps(['seo_no_schema' => true])->isEmpty());
        self::assertTrue(PageSeoData::fromProps(['seo_no_schema' => false])->isEmpty());
    }
}
