<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Schema\VideoSchema;

final class VideoSchemaTest extends TestCase
{
    private const PAGE = 'https://example.test/videos/tour/';

    /**
     * @param array<string, mixed> $props
     *
     * @return ?array<string, mixed>
     */
    private static function node(array $props): ?array
    {
        return VideoSchema::fromProps($props, self::PAGE, new DateTimeZone('America/Sao_Paulo'), 1, static fn(string $p): string => 'https://example.test/' . ltrim($p, '/'));
    }

    public function testYoutubeVideoNeedsOnlyNameAndDate(): void
    {
        self::assertSame([
            '@type' => 'VideoObject',
            '@id' => self::PAGE . '#video',
            'name' => 'Studio tour',
            'thumbnailUrl' => ['https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg'],
            'uploadDate' => '2026-11-02',
            'embedUrl' => 'https://www.youtube.com/embed/dQw4w9WgXcQ',
        ], self::node(['video_name' => 'Studio tour', 'video_upload_date' => '2026-11-02', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ?t=5']));
    }

    public function testFileWithOwnThumbnailAndOptionalFields(): void
    {
        $node = self::node([
            'video_name' => 'Studio tour',
            'video_upload_date' => '2026-11-02 10:00',
            'video_url' => 'videos/tour.mp4',
            'video_thumbnail' => 'images/tour.jpg',
            'video_description' => '<p>A <b>walk</b> through.</p>',
            'video_duration' => '4:35',
            'video_expires' => '2027-11-02',
        ]);

        self::assertSame(['https://example.test/images/tour.jpg'], $node['thumbnailUrl'] ?? null);
        self::assertSame('https://example.test/videos/tour.mp4', $node['contentUrl'] ?? null);
        self::assertArrayNotHasKey('embedUrl', $node);
        self::assertSame('A walk through.', $node['description'] ?? null);
        self::assertSame('PT4M35S', $node['duration'] ?? null);
        self::assertSame('2027-11-02', $node['expires'] ?? null);
    }

    /** @return iterable<string, array{array<string, mixed>}> */
    public static function incomplete(): iterable
    {
        yield 'no name' => [['video_name' => '']];
        yield 'no date' => [['video_upload_date' => '']];
        yield 'free-text date' => [['video_upload_date' => 'last week']];
        yield 'no thumbnail (file)' => [['video_url' => 'https://example.test/v.mp4']];
        yield 'no thumbnail (vimeo)' => [['video_url' => 'https://vimeo.com/76979871']];
    }

    /** @param array<string, mixed> $override */
    #[DataProvider('incomplete')]
    public function testRequiredFieldMissingGivesNoNode(array $override): void
    {
        self::assertNull(self::node($override + ['video_name' => 'A', 'video_upload_date' => '2026-01-01', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ']));
    }

    /** @return iterable<string, array{string, array{string, string, string}}> */
    public static function sources(): iterable
    {
        $yt = ['', 'https://www.youtube.com/embed/dQw4w9WgXcQ', 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg'];
        yield 'watch' => ['https://www.youtube.com/watch?v=dQw4w9WgXcQ&t=1', $yt];
        yield 'watch, v later' => ['https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ', $yt];
        yield 'embed nocookie' => ['https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', $yt];
        yield 'shorts' => ['https://youtube.com/shorts/dQw4w9WgXcQ', $yt];
        yield 'vimeo' => ['https://vimeo.com/76979871', ['', 'https://player.vimeo.com/video/76979871', '']];
        yield 'vimeo player' => ['https://player.vimeo.com/video/76979871?h=x', ['', 'https://player.vimeo.com/video/76979871', '']];
        yield 'hls file' => ['https://cdn.example.test/v/master.m3u8?sig=1', ['https://cdn.example.test/v/master.m3u8?sig=1', '', '']];
        yield 'a web page' => ['https://example.test/videos/tour/', ['', '', '']];
        yield 'short id' => ['https://youtu.be/abc', ['', '', '']];
    }

    /** @param array{string, string, string} $expected */
    #[DataProvider('sources')]
    public function testSource(string $url, array $expected): void
    {
        self::assertSame($expected, VideoSchema::source($url, null));
    }

    /** @return iterable<string, array{mixed, ?string}> */
    public static function durations(): iterable
    {
        yield 'mm:ss' => ['4:35', 'PT4M35S'];
        yield 'h:mm:ss' => ['1:02:10', 'PT1H2M10S'];
        yield 'seconds' => ['95', 'PT1M35S'];
        yield 'iso kept' => ['pt30m5s', 'PT30M5S'];
        yield 'zero' => ['0:00', null];
        yield 'seconds over 59' => ['0:75', null];
        yield 'overflow' => ['99999999999999999999:00', null];
        yield 'text' => ['about 5 min', null];
        yield 'bad iso' => ['PT', null];
        yield 'empty' => ['', null];
    }

    #[DataProvider('durations')]
    public function testDuration(mixed $value, ?string $expected): void
    {
        self::assertSame($expected, VideoSchema::duration($value));
    }
}
