<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

/**
 * Makes the bridge image the page's primary image in a host's linked JSON-LD graph (Yoast,
 * Rank Math), so the schema image matches og:image.
 *
 * The caller decides WHETHER to apply it (same rule as og:image: not when the user set a social
 * image by hand in the SEO plugin). This class only rewrites the graph consistently:
 * - an existing primary ImageObject node gets the new URL and dimensions; its caption is dropped
 *   (it described the old picture). When its @id was its URL (Rank Math), the @id and every
 *   reference to it follow;
 * - with no primary image, an ImageObject node is created and linked from the page and from
 *   Article-like nodes without an image;
 * - `thumbnailUrl` strings that pointed at the old image are updated;
 * - inline ImageObjects (`image` of the page and of Article-like nodes, AIOSEO's shape) that showed
 *   the page's old image get the new one in place; an image of their own stays.
 *
 * Array keys are preserved (Rank Math keys its entities by name); a created node is appended.
 */
final class PrimaryImage
{
    private const PAGE_TYPES = ['WebPage', 'ItemPage', 'CollectionPage', 'AboutPage', 'ContactPage', 'FAQPage', 'ProfilePage', 'SearchResultsPage'];
    private const ARTICLE_TYPES = ['Article', 'BlogPosting', 'NewsArticle', 'TechArticle', 'Report', 'ScholarlyArticle'];

    /**
     * @param array<mixed>                     $graph
     * @param array{width: int, height: int}   $meta   0 = unknown
     *
     * @return array<mixed>
     */
    public static function apply(array $graph, string $url, array $meta): array
    {
        $pageKey = self::findKey($graph, self::PAGE_TYPES);

        if ($url === '' || $pageKey === null) {
            return $graph;
        }

        $oldUrls = self::pageImageUrls($graph, $pageKey);

        return self::updateInline(self::applyPrimary($graph, $pageKey, $url, $meta), $oldUrls, $url, $meta);
    }

    /**
     * @param array<mixed>                   $graph
     * @param array{width: int, height: int} $meta
     *
     * @return array<mixed>
     */
    private static function applyPrimary(array $graph, int|string $pageKey, string $url, array $meta): array
    {
        /** @var array<mixed> $page */
        $page = $graph[$pageKey];
        $ref = $page['primaryImageOfPage'] ?? null;

        // Inline ImageObject: update in place.
        if (is_array($ref) && !isset($ref['@id']) && isset($ref['url'])) {
            $page['primaryImageOfPage'] = self::withImage($ref, $url, $meta);
            $graph[$pageKey] = $page;

            return $graph;
        }

        $refId = is_array($ref) && is_string($ref['@id'] ?? null) ? $ref['@id'] : null;
        $imageKey = $refId === null ? null : self::findById($graph, $refId);

        if ($imageKey !== null && is_array($graph[$imageKey])) {
            $image = $graph[$imageKey];
            $oldUrl = is_string($image['url'] ?? null) ? $image['url'] : '';
            $newId = $refId === $oldUrl ? $url : $refId; // Rank Math: the @id is the URL

            $graph[$imageKey] = ['@id' => $newId] + self::withImage($image, $url, $meta);
            $graph = self::rewrite($graph, (string) $refId, $newId, $oldUrl, $url);

            return self::linkArticles($graph, $newId);
        }

        // No primary image yet: create one next to the page.
        $base = is_string($page['url'] ?? null) ? $page['url'] : (is_string($page['@id'] ?? null) ? $page['@id'] : '');
        $newId = strtok($base, '#') . '#primaryimage';
        $page['primaryImageOfPage'] = ['@id' => $newId];
        $graph[$pageKey] = $page;
        $graph[] = ['@type' => 'ImageObject', '@id' => $newId] + self::withImage([], $url, $meta);

        return self::linkArticles($graph, $newId);
    }

    /**
     * URLs the page showed as its image before the rewrite: its inline `image`, and its primary
     * image (inline or referenced).
     *
     * @param array<mixed> $graph
     *
     * @return list<string>
     */
    private static function pageImageUrls(array $graph, int|string $pageKey): array
    {
        $page = is_array($graph[$pageKey]) ? $graph[$pageKey] : [];
        $urls = [];

        foreach (['image', 'primaryImageOfPage'] as $prop) {
            $value = $page[$prop] ?? null;

            if (is_array($value) && is_string($value['url'] ?? null)) {
                $urls[] = $value['url'];
            } elseif (is_array($value) && is_string($value['@id'] ?? null)) {
                $key = self::findById($graph, $value['@id']);
                $node = $key === null ? null : $graph[$key];

                if (is_array($node) && is_string($node['url'] ?? null)) {
                    $urls[] = $node['url'];
                }
            }
        }

        return array_values(array_unique($urls));
    }

    /**
     * @param array<mixed>                   $graph
     * @param list<string>                   $oldUrls
     * @param array{width: int, height: int} $meta
     *
     * @return array<mixed>
     */
    private static function updateInline(array $graph, array $oldUrls, string $url, array $meta): array
    {
        foreach ($graph as $key => $node) {
            if (!is_array($node) || !self::isA($node, [...self::PAGE_TYPES, ...self::ARTICLE_TYPES])) {
                continue;
            }

            $image = $node['image'] ?? null;

            if (is_array($image) && in_array($image['url'] ?? null, $oldUrls, true)) {
                $node['image'] = self::withImage($image, $url, $meta);
                $graph[$key] = $node;
            }
        }

        return $graph;
    }

    /**
     * @param array<mixed>                   $image
     * @param array{width: int, height: int} $meta
     *
     * @return array<mixed>
     */
    private static function withImage(array $image, string $url, array $meta): array
    {
        unset($image['caption'], $image['width'], $image['height']);
        $image['url'] = $url;
        $image['contentUrl'] = $url;

        if ($meta['width'] > 0 && $meta['height'] > 0) {
            $image['width'] = $meta['width'];
            $image['height'] = $meta['height'];
        }

        return $image;
    }

    /**
     * Rewrites references `{"@id": old}` and `thumbnailUrl` strings across the graph.
     *
     * @param array<mixed> $graph
     *
     * @return array<mixed>
     */
    private static function rewrite(array $graph, string $oldId, string $newId, string $oldUrl, string $newUrl): array
    {
        foreach ($graph as $key => $node) {
            if (!is_array($node)) {
                continue;
            }

            foreach ($node as $prop => $value) {
                if ($prop !== '@id' && is_array($value) && ($value['@id'] ?? null) === $oldId && count($value) === 1) {
                    $node[$prop] = ['@id' => $newId];
                }

                if ($prop === 'thumbnailUrl' && $oldUrl !== '' && $value === $oldUrl) {
                    $node[$prop] = $newUrl;
                }
            }

            $graph[$key] = $node;
        }

        return $graph;
    }

    /**
     * @param array<mixed> $graph
     *
     * @return array<mixed>
     */
    private static function linkArticles(array $graph, string $imageId): array
    {
        foreach ($graph as $key => $node) {
            if (is_array($node) && self::isA($node, self::ARTICLE_TYPES) && empty($node['image'])) {
                $node['image'] = ['@id' => $imageId];
                $graph[$key] = $node;
            }
        }

        return $graph;
    }

    /**
     * @param array<mixed> $graph
     * @param list<string> $types
     */
    private static function findKey(array $graph, array $types): int|string|null
    {
        foreach ($graph as $key => $node) {
            if (is_array($node) && self::isA($node, $types)) {
                return $key;
            }
        }

        return null;
    }

    /** @param array<mixed> $graph */
    private static function findById(array $graph, string $id): int|string|null
    {
        foreach ($graph as $key => $node) {
            if (is_array($node) && ($node['@id'] ?? null) === $id && self::isA($node, ['ImageObject'])) {
                return $key;
            }
        }

        return null;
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
}
