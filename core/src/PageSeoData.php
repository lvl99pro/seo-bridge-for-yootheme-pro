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
            Text::plain($props['seo_title'] ?? ''),
            Text::plain($props['seo_description'] ?? '', 300),
            is_scalar($props['seo_image'] ?? null) ? trim((string) $props['seo_image']) : '',
            // Builder checkboxes store true; accept the usual scalar spellings, nothing else.
            is_scalar($props['seo_no_schema'] ?? null) && filter_var($props['seo_no_schema'], FILTER_VALIDATE_BOOL),
        );
    }

    public function isEmpty(): bool
    {
        return $this->title === '' && $this->description === '' && $this->image === '' && !$this->noSchema;
    }
}
