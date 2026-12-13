<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

/**
 * The schema.org types the host SEO plugin printed for the current request, recorded from its
 * final JSON-LD graph. Lets the theme's own structured data step aside only where the host
 * already covers it (e.g. BreadcrumbList), instead of guessing from which plugin is active.
 */
final class HostSchema
{
    /** @var array<string, true> */
    private static array $types = [];

    /**
     * Every typed node counts, nested ones too: The SEO Framework nests its BreadcrumbList inside
     * WebPage ("breadcrumb") instead of listing it in the graph.
     *
     * @param array<mixed> $graph
     */
    public static function record(array $graph): void
    {
        foreach ($graph as $node) {
            if (!is_array($node)) {
                continue;
            }

            $types = $node['@type'] ?? null;

            foreach (is_array($types) ? $types : [$types] as $type) {
                if (is_string($type)) {
                    self::$types[$type] = true;
                }
            }

            self::record($node);
        }
    }

    public static function has(string $type): bool
    {
        return isset(self::$types[$type]);
    }

    /** Tests and long-running processes that render several pages (e.g. the static exporter). */
    public static function reset(): void
    {
        self::$types = [];
    }
}
