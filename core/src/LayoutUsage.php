<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/**
 * Where the bridge's elements sit in YOOtheme layouts and what they set. Used by the admin
 * screens to tell users which template feeds a page's SEO; reads layouts, never renders them.
 *
 * @phpstan-type Usage array{seo_bridge: int, seo_schema: int, fields: array<string, 'static'|'dynamic'>, schema_types: list<string>}
 */
final class LayoutUsage
{
    public const TYPES = ['seo_bridge', 'seo_schema'];

    /** SEO element fields, in the order the element shows them. */
    public const FIELDS = ['seo_title', 'seo_description', 'seo_image'];

    /**
     * Every node of the given element types, depth-first in layout order.
     *
     * @param array<mixed> $node
     * @param list<string> $types
     *
     * @return list<array<mixed>>
     */
    public static function findNodes(array $node, array $types = self::TYPES): array
    {
        $found = in_array($node['type'] ?? null, $types, true) ? [$node] : [];
        $children = $node['children'] ?? [];

        foreach (is_array($children) ? $children : [] as $child) {
            if (is_array($child)) {
                array_push($found, ...self::findNodes($child, $types));
            }
        }

        return $found;
    }

    /**
     * What the bridge's elements in a layout set. A field is "dynamic" when bound to a source,
     * "static" when typed in; unset fields are left out (the SEO plugin keeps its own value).
     *
     * @param array<mixed> $layout
     *
     * @return Usage
     */
    public static function summarize(array $layout): array
    {
        $usage = ['seo_bridge' => 0, 'seo_schema' => 0, 'fields' => [], 'schema_types' => []];

        foreach (self::findNodes($layout) as $node) {
            $props = is_array($node['props'] ?? null) ? $node['props'] : [];

            if ($node['type'] === 'seo_schema') {
                $usage['seo_schema']++;
                // The element's default type; a stored layout may leave defaults out.
                $type = is_string($props['schema_type'] ?? null) && $props['schema_type'] !== '' ? $props['schema_type'] : 'Event';

                if (!in_array($type, $usage['schema_types'], true)) {
                    $usage['schema_types'][] = $type;
                }

                continue;
            }

            $usage['seo_bridge']++;

            // Collector keeps the first element with any value; later ones never reach the head.
            if ($usage['fields'] === []) {
                $usage['fields'] = self::fields($node, $props);
            }
        }

        return $usage;
    }

    /**
     * @param array<mixed> $node
     * @param array<mixed> $props
     *
     * @return array<string, 'static'|'dynamic'>
     */
    private static function fields(array $node, array $props): array
    {
        $source = is_array($node['source'] ?? null) ? $node['source'] : [];
        $bound = is_array($source['props'] ?? null) ? $source['props'] : [];
        $fields = [];

        foreach (self::FIELDS as $field) {
            if (is_array($bound[$field] ?? null) && ($bound[$field]['name'] ?? '') !== '') {
                $fields[$field] = 'dynamic';
            } elseif (is_string($props[$field] ?? null) && trim($props[$field]) !== '') {
                $fields[$field] = 'static';
            }
        }

        return $fields;
    }

    /** @param array<mixed> $usage */
    public static function isEmpty(array $usage): bool
    {
        return ($usage['seo_bridge'] ?? 0) === 0 && ($usage['seo_schema'] ?? 0) === 0;
    }

    /**
     * The stored templates that hold at least one of the bridge's elements, in storage order
     * (the order YOOtheme matches them in).
     *
     * @return list<array{id: string, name: string, type: string, disabled: bool, conditions: bool, usage: Usage}>
     */
    public static function templates(mixed $templates): array
    {
        $found = [];

        foreach (is_array($templates) ? $templates : [] as $id => $template) {
            if (!is_array($template) || !is_array($template['layout'] ?? null)) {
                continue;
            }

            $usage = self::summarize($template['layout']);

            if (self::isEmpty($usage)) {
                continue;
            }

            $query = is_array($template['query'] ?? null) ? $template['query'] : [];

            $found[] = [
                'id' => (string) $id,
                'name' => is_string($template['name'] ?? null) && $template['name'] !== '' ? $template['name'] : (string) $id,
                'type' => is_string($template['type'] ?? null) ? $template['type'] : '',
                'disabled' => ($template['status'] ?? '') === 'disabled',
                // Any non-empty condition (terms, pages, language…) narrows what the template covers.
                'conditions' => array_filter($query, static fn($value) => $value !== [] && $value !== '' && $value !== null && $value !== false) !== [],
                'usage' => $usage,
            ];
        }

        return $found;
    }
}
