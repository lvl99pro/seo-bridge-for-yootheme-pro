<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/**
 * SEO values for the current page, resolved from a YOOtheme layout.
 * CMS-agnostic: no WordPress or Joomla calls (the static exporter reuses it).
 */
final class PageSeoData
{
    public function __construct(
        public readonly string $title = '',
        public readonly string $description = '',
        public readonly string $image = '',
    ) {
    }

    /**
     * Builds the value object from raw element props, normalising whitespace and HTML.
     *
     * @param array<string, mixed> $props
     */
    public static function fromProps(array $props): self
    {
        return new self(
            self::text($props['seo_title'] ?? ''),
            self::text($props['seo_description'] ?? '', 300),
            trim((string) ($props['seo_image'] ?? '')),
        );
    }

    public function isEmpty(): bool
    {
        return $this->title === '' && $this->description === '' && $this->image === '';
    }

    private static function text(mixed $value, int $max = 0): string
    {
        $text = html_entity_decode(strip_tags((string) $value), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($max > 0 && mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)) . '…';
        }

        return $text;
    }
}
