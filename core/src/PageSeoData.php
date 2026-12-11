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
        public readonly bool $noSchema = false,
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
            is_scalar($props['seo_image'] ?? null) ? trim((string) $props['seo_image']) : '',
            // Builder checkboxes store true; accept the usual scalar spellings, nothing else.
            is_scalar($props['seo_no_schema'] ?? null) && filter_var($props['seo_no_schema'], FILTER_VALIDATE_BOOL),
        );
    }

    public function isEmpty(): bool
    {
        return $this->title === '' && $this->description === '' && $this->image === '' && !$this->noSchema;
    }

    /** Block-level tags and <br> separate words: they become a space before tags are stripped. */
    private const BLOCK_TAG = '#<(?:br|/?(?:p|div|li|ul|ol|h[1-6]|tr|td|th|blockquote|section|article|figcaption))\b[^>]*>#i';

    private static function text(mixed $value, int $max = 0): string
    {
        // A dynamic source can resolve to an array or object; that is no text, not "Array".
        if (!is_scalar($value)) {
            return '';
        }

        $html = (string) preg_replace(self::BLOCK_TAG, ' ', (string) $value);

        // Strip, decode, strip again: escaped markup (&lt;b&gt;) must not come back as a tag.
        $text = strip_tags(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        $text = trim((string) preg_replace('/\s+/u', ' ', $text));

        if ($max > 0 && mb_strlen($text) > $max) {
            $text = rtrim(mb_substr($text, 0, $max - 1)) . '…';
        }

        return $text;
    }
}
