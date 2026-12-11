<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoBridge\Core\ThemeVersion;

final class ThemeVersionTest extends TestCase
{
    /** @return iterable<string, array{mixed, bool}> */
    public static function versions(): iterable
    {
        yield 'first fixed release' => ['5.0.53', true];
        yield 'current 5.0.x' => ['5.0.58', true];
        yield '5.1 beta' => ['5.1.0-beta.2', true];
        yield 'two-digit minor' => ['5.10.0', true];
        yield 'last vulnerable' => ['5.0.52', false];
        yield 'first 5.0' => ['5.0.0', false];
        yield '4.x' => ['4.5.33', false];
        yield 'pre-release of the minimum' => ['5.0.53-beta.1', false];
        yield 'empty' => ['', false];
        yield 'garbage' => ['latest', false];
        yield 'two parts' => ['5.1', false];
        yield 'null' => [null, false];
        yield 'number' => [5.1, false];
    }

    #[DataProvider('versions')]
    public function testSupported(mixed $version, bool $expected): void
    {
        self::assertSame($expected, ThemeVersion::supported($version));
    }

    public function testReadsTheManifestVersion(): void
    {
        $xml = "<?xml version=\"1.0\"?>\n<extension type=\"template\" client=\"site\">\n  <name>yootheme</name>\n  <version> 5.0.56 </version>\n</extension>";

        self::assertSame('5.0.56', ThemeVersion::fromManifest($xml));
        self::assertNull(ThemeVersion::fromManifest(false));
        self::assertNull(ThemeVersion::fromManifest('<extension><name>x</name></extension>'));
        self::assertNull(ThemeVersion::fromManifest('<version>5.0.56</version>'), 'only inside <extension>');
    }

    public function testLogLineIsStructuredAndBounded(): void
    {
        self::assertSame(
            'event=seo_bridge.unsupported_yootheme level=WARN version=5.0.52 minimum=5.0.53',
            ThemeVersion::logLine('5.0.52'),
        );
        self::assertStringContainsString('version=unknown ', ThemeVersion::logLine("5.0 x=1\nevent=forged"));
        self::assertStringContainsString('version=unknown ', ThemeVersion::logLine(null));
    }
}
