<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Schema\Fields;
use SeoBridge\Core\Schema\TypedNodes;
use SeoBridge\Core\Text;

final class FieldsTest extends TestCase
{
    /** @return iterable<string, array{string, ?string}> */
    public static function dates(): iterable
    {
        yield 'date only stays a date' => ['2026-12-11', '2026-12-11'];
        yield 'date and time' => ['2026-12-11 19:30', '2026-12-11T19:30:00-03:00'];
        yield 'ISO with offset kept' => ['2026-12-11T19:30:00+01:00', '2026-12-11T19:30:00+01:00'];
        // YOOtheme's calendar field: UTC with milliseconds, shown back in the site's zone.
        yield 'calendar field (UTC, milliseconds)' => ['2026-12-11T22:30:00.000Z', '2026-12-11T19:30:00-03:00'];
        yield 'impossible day' => ['2026-02-31', null];
        yield 'relative suffix' => ['2026-12-11 +1 week', null];
        yield 'free text suffix' => ['2026-12-11 next monday', null];
        yield 'hour 24' => ['2026-12-11 24:00', null];
    }

    #[DataProvider('dates')]
    public function testIso(string $value, ?string $expected): void
    {
        self::assertSame($expected, Fields::iso($value, new DateTimeZone('America/Sao_Paulo')));
    }

    /** @return iterable<string, array{string, string}> */
    public static function urls(): iterable
    {
        yield 'plain' => ['https://example.test/a?b=1', 'https://example.test/a?b=1'];
        yield 'space and accent encoded' => ['https://example.test/fotos/maçã 1.jpg', 'https://example.test/fotos/ma%C3%A7%C3%A3%201.jpg'];
        yield 'script breakout' => ['https://x.test/"onload=</script><script>alert(1)</script>', ''];
        yield 'quote' => ["https://x.test/a'b", ''];
        yield 'backslash' => ['https://x.test/a\\b', ''];
        yield 'javascript scheme' => ['javascript:alert(1)', ''];
        yield 'no host' => ['https:///path', ''];
    }

    #[DataProvider('urls')]
    public function testUrl(string $value, string $expected): void
    {
        self::assertSame($expected, Fields::url($value, null));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function prices(): iterable
    {
        yield 'comma decimal' => ['45,50', '45.50'];
        yield 'zero' => ['0', '0'];
        yield 'exponent' => ['1e3', null];
        yield 'negative' => ['-1', null];
        yield 'thousands separator' => ['1.234,50', null];
    }

    #[DataProvider('prices')]
    public function testPrice(string $value, ?string $expected): void
    {
        self::assertSame($expected, Fields::price($value));
    }

    public function testTrackingParametersAreRemoved(): void
    {
        self::assertSame(
            'https://x.test/index.php?option=com_content&id=2#top',
            Fields::withoutTracking('https://x.test/index.php?utm_source=a&option=com_content&fbclid=z&id=2&gclid=q#top'),
        );
        self::assertSame('https://x.test/p', Fields::withoutTracking('https://x.test/p?utm_medium=b'));
    }

    public function testUnsafePageUrlCharactersAreEncoded(): void
    {
        self::assertSame(
            'https://x.test/a%22%3C/script%3E%3Cb%3E%20%27q?x=1&y=%25#f',
            Fields::encodeUnsafe('https://x.test/a"</script><b> \'q?x=1&y=%25#f'),
        );

        $nodes = TypedNodes::build(
            [['schema_type' => 'Product', 'product_name' => 'A', 'product_offer_price' => '1', 'product_offer_currency' => 'EUR']],
            'https://x.test/tag/"</script>/',
            new DateTimeZone('UTC'),
        );
        $json = (string) json_encode($nodes, JSON_UNESCAPED_SLASHES);

        self::assertStringNotContainsString('</script', $json);
        self::assertStringNotContainsString('<', $json);
    }

    public function testBareLessThanIsKept(): void
    {
        self::assertSame('Promo <10% off', Text::plain('Promo <10% off'));
        self::assertSame('bold', Text::plain('<b>bold</b>'));
    }

    public function testAThrowingElementIsSkippedAndReported(): void
    {
        $errors = [];
        $absolute = static function (string $path): string {
            throw new \RuntimeException("cannot resolve {$path}");
        };
        $nodes = TypedNodes::build([
            ['schema_type' => 'Product', 'product_name' => 'A', 'product_offer_price' => '1', 'product_offer_currency' => 'EUR', 'product_image' => 'rel.jpg'],
            ['schema_type' => 'Product', 'product_name' => 'B', 'product_offer_price' => '1', 'product_offer_currency' => 'EUR'],
        ], 'https://x.test/p/?utm_source=a', new DateTimeZone('UTC'), $absolute, $errors);

        self::assertSame(['B'], array_column($nodes, 'name'));
        self::assertSame('https://x.test/p/#product', $nodes[0]['@id'] ?? null);
        self::assertSame(['Product#1: cannot resolve rel.jpg'], $errors);
    }
}
