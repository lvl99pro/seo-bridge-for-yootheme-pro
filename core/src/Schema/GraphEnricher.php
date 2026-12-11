<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

/**
 * Adds the bridge image to a host's JSON-LD graph without overriding what the host already set.
 *
 * Rules (same as for meta tags: the host's explicit values win, the bridge fills gaps):
 * - WebPage nodes without `primaryImageOfPage` get the bridge image as an ImageObject.
 * - Article-like nodes without `image` get the bridge image; an image the article set itself is
 *   kept, only made absolute.
 * - Relative `image` / `thumbnailUrl` strings become absolute: crawlers ignore relative URLs, and
 *   Joomla core emits them relative.
 *
 * CMS-agnostic and pure: the CMS adapter reads and writes the graph.
 */
final class GraphEnricher
{
    private const ARTICLE_TYPES = ['Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'Report', 'ScholarlyArticle'];
    private const PAGE_TYPES = ['WebPage', 'ItemPage', 'CollectionPage', 'AboutPage', 'ContactPage', 'FAQPage', 'ProfilePage', 'SearchResultsPage'];
    private const URL_KEYS = ['image', 'thumbnailUrl'];

    /**
     * @param array<mixed> $graph     the `@graph` list
     * @param string       $imageUrl  absolute bridge image URL, or '' for none
     * @param string       $siteRoot  absolute site root with trailing slash, used for relative URLs
     *
     * @return array<mixed>
     */
    public static function enrich(array $graph, string $imageUrl, string $siteRoot): array
    {
        foreach ($graph as $key => $node) {
            if (is_array($node)) {
                $graph[$key] = self::enrichNode($node, $imageUrl, $siteRoot);
            }
        }

        return $graph;
    }

    /**
     * @param array<mixed> $node
     *
     * @return array<mixed>
     */
    private static function enrichNode(array $node, string $imageUrl, string $siteRoot): array
    {
        foreach (self::URL_KEYS as $key) {
            if (is_string($node[$key] ?? null) && $node[$key] !== '') {
                $node[$key] = self::absolute($node[$key], $siteRoot);
            }
        }

        if ($imageUrl === '') {
            return $node;
        }

        if (self::isA($node, self::PAGE_TYPES) && empty($node['primaryImageOfPage'])) {
            $node['primaryImageOfPage'] = ['@type' => 'ImageObject', 'url' => $imageUrl];
        }

        if (self::isA($node, self::ARTICLE_TYPES) && empty($node['image'])) {
            $node['image'] = $imageUrl;
        }

        return $node;
    }

    /**
     * @param array<mixed> $node
     * @param list<string> $types
     */
    private static function isA(array $node, array $types): bool
    {
        $nodeTypes = is_array($node['@type'] ?? null) ? $node['@type'] : [$node['@type'] ?? null];

        return array_intersect($types, array_filter($nodeTypes, 'is_string')) !== [];
    }

    private static function absolute(string $url, string $siteRoot): string
    {
        if (preg_match('#^(?:[a-z][a-z0-9+.-]*:)?//#i', $url) === 1 || str_starts_with($url, 'data:')) {
            return $url;
        }

        return rtrim($siteRoot, '/') . '/' . ltrim($url, '/');
    }
}
