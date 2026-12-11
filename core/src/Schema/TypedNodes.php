<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use DateTimeZone;
use Throwable;

/**
 * Turns the page's "Schema" element props into schema.org nodes and merges them into a host
 * graph, linked to the host's page node, never as a second competing graph.
 */
final class TypedNodes
{
    private const PAGE_TYPES = ['WebPage', 'ItemPage', 'CollectionPage', 'AboutPage', 'ContactPage', 'FAQPage', 'ProfilePage', 'SearchResultsPage'];

    /**
     * One element that throws is skipped, the others still build; its error is appended to
     * $errors ("<type>#<position>: <message>") for the adapter to log.
     *
     * @param list<array<string, mixed>>      $elements props of each "Schema" element
     * @param (callable(string): string)|null $absolute
     * @param list<string>                    $errors
     *
     * @param-out list<string> $errors
     *
     * @return list<array<string, mixed>>
     */
    public static function build(array $elements, string $pageUrl, DateTimeZone $timezone, ?callable $absolute = null, array &$errors = []): array
    {
        $pageUrl = Fields::encodeUnsafe(Fields::withoutTracking($pageUrl));
        $nodes = [];
        $count = [];

        foreach ($elements as $position => $props) {
            $type = is_string($props['schema_type'] ?? null) ? $props['schema_type'] : 'Event';
            $index = ($count[$type] ?? 0) + 1;

            try {
                $node = self::node($type, $props, $pageUrl, $timezone, $index, $absolute);
            } catch (Throwable $e) {
                $errors[] = "{$type}#" . ($position + 1) . ': ' . $e->getMessage();
                continue;
            }

            if ($node !== null) {
                $nodes[] = $node;
                $count[$type] = $index;
            }
        }

        return $nodes;
    }

    /**
     * @param array<string, mixed>            $props
     * @param (callable(string): string)|null $absolute
     *
     * @return ?array<string, mixed>
     */
    private static function node(string $type, array $props, string $pageUrl, DateTimeZone $timezone, int $index, ?callable $absolute): ?array
    {
        return match ($type) {
            'Event' => EventSchema::fromProps($props, $pageUrl, $timezone, $index, $absolute),
            'Product' => ProductSchema::fromProps($props, $pageUrl, $timezone, $index, $absolute),
            'LocalBusiness' => LocalBusinessSchema::fromProps($props, $pageUrl, $index, $absolute),
            'VideoObject' => VideoSchema::fromProps($props, $pageUrl, $timezone, $index, $absolute),
            default => null,
        };
    }

    /**
     * Appends the nodes to a host graph. Each gets `mainEntityOfPage` → the host's page node @id.
     * A list graph (Yoast, Joomla) gets them appended; an entity-keyed graph (Rank Math) gets them
     * under "seoBridge…" keys.
     *
     * A business the host already describes under the same name is skipped: what was configured
     * in the SEO plugin wins, and the same business twice is a duplicate. Another name is another
     * location and is kept.
     *
     * @param array<mixed>               $graph
     * @param list<array<string, mixed>> $nodes
     *
     * @return array<mixed>
     */
    public static function merge(array $graph, array $nodes): array
    {
        $pageId = null;

        foreach ($graph as $node) {
            if (is_array($node) && is_string($node['@id'] ?? null) && self::isPage($node)) {
                $pageId = $node['@id'];
                break;
            }
        }

        $isList = array_is_list($graph);
        $hostBusinesses = [];

        foreach ($graph as $node) {
            if (is_array($node) && is_string($node['name'] ?? null) && self::isBusiness($node)) {
                $hostBusinesses[] = mb_strtolower(trim($node['name']));
            }
        }

        foreach ($nodes as $i => $node) {
            if (self::isBusiness($node) && is_string($node['name'] ?? null) && in_array(mb_strtolower(trim($node['name'])), $hostBusinesses, true)) {
                continue;
            }

            if ($pageId !== null) {
                $node['mainEntityOfPage'] = ['@id' => $pageId];
            }

            if ($isList) {
                $graph[] = $node;
            } else {
                $graph['seoBridge' . (is_string($node['@type'] ?? null) ? $node['@type'] : 'Node') . ($i + 1)] = $node;
            }
        }

        return $graph;
    }

    /** @param array<mixed> $node */
    private static function isBusiness(array $node): bool
    {
        $types = is_array($node['@type'] ?? null) ? $node['@type'] : [$node['@type'] ?? null];

        $types = array_values(array_filter($types, 'is_string'));

        // Hosts type a business with subtypes outside our list too: a top-level Place counts
        // (Yoast Local: ["Organization", "Place", "AutoDealer"]), and so does an Organization
        // with any other type next to it except Person (Rank Math Local SEO: ["Florist",
        // "Organization"]). A plain Organization is only the publisher: ours stays.
        if (array_intersect([...LocalBusinessSchema::TYPES, 'Place'], $types) !== []) {
            return true;
        }

        return in_array('Organization', $types, true) && !in_array('Person', $types, true) && count($types) > 1;
    }

    /** @param array<mixed> $node */
    private static function isPage(array $node): bool
    {
        $types = is_array($node['@type'] ?? null) ? $node['@type'] : [$node['@type'] ?? null];

        return array_intersect(self::PAGE_TYPES, array_filter($types, 'is_string')) !== [];
    }
}
