<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use DateTimeZone;
use SeoBridge\Core\Text;

/**
 * schema.org VideoObject node from the "Schema" element's props (type Video).
 *
 * Opt-in and backed by real fields only. Google requires a name, a thumbnail and an upload date;
 * without them no node is produced. A YouTube URL fills the thumbnail by itself. Google shows
 * video features only on a watch page (the video is the page's main content); the UI says so.
 */
final class VideoSchema
{
    private const FILE = '/\.(mp4|m4v|webm|ogv|ogg|mov|m3u8|mpd)(\?.*)?$/i';

    /**
     * @param array<string, mixed>            $props
     * @param string                          $pageUrl  absolute URL of the page; the node's @id hangs off it
     * @param DateTimeZone                    $timezone for dates given without an offset (the site's zone)
     * @param int                             $index    1 for the first video on the page, 2 for the next…
     * @param (callable(string): string)|null $absolute turns a relative path/URL into an absolute URL
     *
     * @return ?array<string, mixed>
     */
    public static function fromProps(array $props, string $pageUrl, DateTimeZone $timezone, int $index = 1, ?callable $absolute = null): ?array
    {
        $name = Text::plain($props['video_name'] ?? '');
        $uploaded = Fields::date($props['video_upload_date'] ?? null, $timezone);
        [$contentUrl, $embedUrl, $youtubeThumb] = self::source($props['video_url'] ?? null, $absolute);
        $thumbnail = Fields::url($props['video_thumbnail'] ?? null, $absolute);
        $thumbnail = $thumbnail !== '' ? $thumbnail : $youtubeThumb;

        if ($name === '' || $uploaded === null || $thumbnail === '') {
            return null;
        }

        $node = [
            '@type' => 'VideoObject',
            '@id' => strtok($pageUrl, '#') . ($index > 1 ? "#video-{$index}" : '#video'),
            'name' => $name,
            'thumbnailUrl' => [$thumbnail],
            'uploadDate' => (string) Fields::iso($props['video_upload_date'] ?? null, $timezone),
        ];

        $description = Text::plain($props['video_description'] ?? '', 5000);

        if ($description !== '') {
            $node['description'] = $description;
        }

        if ($contentUrl !== '') {
            $node['contentUrl'] = $contentUrl;
        }

        if ($embedUrl !== '') {
            $node['embedUrl'] = $embedUrl;
        }

        if (($duration = self::duration($props['video_duration'] ?? null)) !== null) {
            $node['duration'] = $duration;
        }

        // Only for videos that expire: a past date removes the video from results.
        if (($expires = Fields::date($props['video_expires'] ?? null, $timezone)) !== null && $expires > $uploaded) {
            $node['expires'] = (string) Fields::iso($props['video_expires'] ?? null, $timezone);
        }

        return $node;
    }

    /**
     * File → contentUrl; YouTube / Vimeo → the player's embedUrl (plus YouTube's thumbnail).
     * Anything else is dropped: Google forbids pointing at the page the video lives on.
     *
     * @param (callable(string): string)|null $absolute
     *
     * @return array{string, string, string} contentUrl, embedUrl, derived thumbnail
     */
    public static function source(mixed $value, ?callable $absolute): array
    {
        $url = Fields::url($value, $absolute);

        if ($url === '') {
            return ['', '', ''];
        }

        if (preg_match('#^https?://(?:www\.|m\.)?(?:youtube(?:-nocookie)?\.com/(?:watch\?(?:.*&)?v=|embed/|shorts/|live/)|youtu\.be/)([\w-]{11})(?![\w-])#i', $url, $m)) {
            return ['', "https://www.youtube.com/embed/{$m[1]}", "https://i.ytimg.com/vi/{$m[1]}/hqdefault.jpg"];
        }

        if (preg_match('#^https?://(?:www\.|player\.)?vimeo\.com/(?:video/)?(\d+)(?!\d)#i', $url, $m)) {
            return ['', "https://player.vimeo.com/video/{$m[1]}", ''];
        }

        return preg_match(self::FILE, $url) ? [$url, '', ''] : ['', '', ''];
    }

    /** "4:35", "1:02:10", "95" (seconds) or ISO "PT4M35S" → ISO 8601 duration; else null. */
    public static function duration(mixed $value): ?string
    {
        $value = is_scalar($value) ? strtoupper(trim((string) $value)) : '';

        if (preg_match('/^PT(?=\d)(\d+H)?(\d+M)?(\d+S)?$/', $value)) {
            return $value;
        }

        // [[h:]m:]s — the first part up to 6 digits ("95" seconds; no int overflow), the others
        // two digits below 60 ("0:75" is a typo, not 1:15).
        if (!preg_match('/^\d{1,6}(:[0-5]\d){0,2}$/', $value)) {
            return null;
        }

        $seconds = 0;

        foreach (explode(':', $value) as $part) {
            $seconds = $seconds * 60 + (int) $part;
        }

        if ($seconds === 0) {
            return null;
        }

        $h = intdiv($seconds, 3600);
        $min = intdiv($seconds % 3600, 60);
        $s = $seconds % 60;

        return 'PT' . ($h ? "{$h}H" : '') . ($min ? "{$min}M" : '') . ($s ? "{$s}S" : '');
    }
}
