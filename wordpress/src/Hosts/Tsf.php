<?php

declare(strict_types=1);

namespace SeoBridge\WordPress\Hosts;

use SeoBridge\Core\PageSeoData;
use SeoBridge\Core\Schema\TypedNodes;
use SeoBridge\WordPress\Plugin;

/**
 * The SEO Framework (5.0+): hands the values over through its public filters; TSF keeps rendering
 * the head.
 *
 * TSF itself reads a value set by hand first (post, term, home page settings, post type archive;
 * og:/twitter: values fall back to the hand-set SEO title and description) and only then its
 * "generated" values. The bridge feeds those generated values, so what the user typed in TSF wins
 * with no check of ours, the same rule as with the other SEO plugins.
 * - Title: `the_seo_framework_title_from_generation` (title without branding; TSF adds the site name),
 *   posts only.
 * - Description: `the_seo_framework_generated_description` (search, Open Graph, X), with automatic
 *   descriptions switched on for this page: binding the element is itself an explicit choice.
 * - Image: `the_seo_framework_generated_image_details` (social context): the bridge image outranks
 *   the featured or content image, a social image set by hand outranks it.
 * - JSON-LD: typed nodes join TSF's graph (`the_seo_framework_schema_graph_data`), linked to its
 *   WebPage node; "no structured data" empties the graph, and TSF then prints no block.
 * Every filter only answers for the current page (`$args === null`): TSF calls the same filters with
 * `$args` for other entities (breadcrumb items, sitemap), which keep their own values.
 */
final class Tsf
{
    /** 5.0 introduced the filters used here (image details, description type, graph data). */
    public static function active(): bool
    {
        return defined('THE_SEO_FRAMEWORK_VERSION') && is_string(THE_SEO_FRAMEWORK_VERSION)
            && version_compare(THE_SEO_FRAMEWORK_VERSION, '5.0.0', '>=');
    }

    public static function feed(PageSeoData $data): void
    {
        // Title: posts only, like the other hosts (archive titles come from the term).
        if ($data->title !== '' && Plugin::postId() > 0) {
            add_filter('the_seo_framework_title_from_generation', static fn($title, $args = null) => $args === null ? $data->title : $title, 20, 2);
        }

        if ($data->description !== '') {
            add_filter('the_seo_framework_enable_auto_description', static fn($enabled, $args = null) => $args === null ? true : $enabled, 20, 2);
            add_filter('the_seo_framework_generated_description', static fn($desc, $args = null) => $args === null ? $data->description : $desc, 20, 2);
        }

        $image = Plugin::imageUrl($data);

        if ($image === '') {
            return;
        }

        add_filter('the_seo_framework_generated_image_details', static function ($details, $args = null, $single = false, $context = 'social') use ($image) {
            return $args === null && $context === 'social' ? [self::imageDetails($image)] : $details;
        }, 20, 4);
    }

    /** @param list<array<string, mixed>> $nodes */
    public static function addTypedNodes(array $nodes): void
    {
        add_filter('the_seo_framework_schema_graph_data', static function ($graph, $args = null) use ($nodes) {
            return $args === null && is_array($graph) ? TypedNodes::merge($graph, $nodes) : $graph;
        }, 20, 2);
    }

    public static function removeSchema(): void
    {
        add_filter('the_seo_framework_schema_graph_data', static fn($graph, $args = null) => $args === null ? [] : $graph, PHP_INT_MAX - 1, 2);
    }

    /** @return array{url: string, id: int, width: int, height: int, alt: string, caption: string, filesize: int} */
    private static function imageDetails(string $image): array
    {
        $meta = Plugin::imageMeta($image);
        $id = attachment_url_to_postid($image);
        $alt = $id > 0 ? get_post_meta($id, '_wp_attachment_image_alt', true) : '';

        return [
            'url' => $image,
            'id' => $id,
            'width' => $meta['width'],
            'height' => $meta['height'],
            'alt' => is_string($alt) ? $alt : '',
            'caption' => '',
            'filesize' => 0,
        ];
    }
}
