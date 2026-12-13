<?php

declare(strict_types=1);

namespace SeoBridge\WordPress\Hosts;

use SeoBridge\Core\PageSeoData;
use SeoBridge\Core\Schema\PrimaryImage;
use SeoBridge\Core\Schema\TypedNodes;
use SeoBridge\WordPress\Plugin;

/**
 * All in One SEO (AIOSEO, Lite and Pro): hands the values over through its public filters; AIOSEO
 * keeps rendering the head. Every value is computed when `wp_head` prints, so filters added at
 * `template_include` are in time.
 *
 * Same rule as Yoast and Rank Math: what the user set by hand on the post in AIOSEO wins;
 * otherwise the bridge value replaces AIOSEO's automatic one (template, excerpt, featured image).
 * - Title: AIOSEO has no per-tag hook, so in the final title (`aioseo_title`, after the smart
 *   tags of the user's template were replaced) the post's own title is swapped for the bridge's.
 *   The template, separator and site name stay. The same string feeds og:title.
 * - Description: `aioseo_description`, which also feeds og/twitter:description. When the post has
 *   ANY description set by hand (meta, Facebook or Twitter), the bridge leaves all of them alone:
 *   that filter cannot tell which of the three it is running for.
 * - Image: the og:image / twitter:image keys of `aioseo_facebook_tags` / `aioseo_twitter_tags`.
 * - JSON-LD: one graph (`aioseo_schema_output`): primary image, typed nodes, recorded for the
 *   breadcrumbs. AIOSEO replaces smart tags (`#tag`) in every string afterwards, so our strings
 *   are escaped with its own `escapeTags` (it unescapes them right after).
 */
final class Aioseo
{
    public static function active(): bool
    {
        return defined('AIOSEO_VERSION') && function_exists('aioseo');
    }

    public static function feed(PageSeoData $data): void
    {
        $postId = Plugin::postId(); // 0 on archives: no title swap, no per-post values
        $own = self::ownValues($postId);

        if ($data->title !== '' && $own['title'] === '' && $postId > 0) {
            $search = esc_html(get_the_title($postId));
            $replace = esc_html($data->title);

            if ($search !== '') {
                add_filter('aioseo_title', static fn($title) => is_string($title) ? str_replace($search, $replace, $title) : $title, 20);
            }
        }

        if ($data->description !== '' && $own['description'] === '' && $own['og_description'] === '' && $own['twitter_description'] === '') {
            add_filter('aioseo_description', static fn() => $data->description, 20);
        }

        $image = Plugin::imageUrl($data);

        if ($image === '') {
            return;
        }

        $meta = Plugin::imageMeta($image);
        $ownOg = !in_array($own['og_image_type'], ['', 'default'], true);
        $ownTwitter = $own['twitter_use_og'] ? $ownOg : !in_array($own['twitter_image_type'], ['', 'default'], true);

        if (!$ownOg) {
            add_filter('aioseo_facebook_tags', static function ($tags) use ($image, $meta) {
                if (!is_array($tags)) {
                    return $tags;
                }

                $tags['og:image'] = esc_url($image);
                $tags['og:image:secure_url'] = str_starts_with($image, 'https://') ? esc_url($image) : '';
                // Zeros drop the tags (AIOSEO filters empty values) instead of keeping the old image's.
                $tags['og:image:width'] = $meta['width'] ?: '';
                $tags['og:image:height'] = $meta['height'] ?: '';

                return $tags;
            }, 20);
            add_filter('aioseo_schema_output', static fn($graph) => is_array($graph) ? PrimaryImage::apply($graph, $image, $meta) : $graph, 20);
        }

        if (!$ownTwitter) {
            add_filter('aioseo_twitter_tags', static function ($tags) use ($image) {
                if (is_array($tags)) {
                    $tags['twitter:image'] = esc_url($image);
                }

                return $tags;
            }, 20);
        }
    }

    /** @param list<array<string, mixed>> $nodes */
    public static function addTypedNodes(array $nodes): void
    {
        $nodes = self::escapeTags($nodes);

        add_filter('aioseo_schema_output', static fn($graph) => is_array($graph) ? TypedNodes::merge($graph, $nodes) : $graph, 30);
    }

    public static function removeSchema(): void
    {
        add_filter('aioseo_schema_disable', '__return_true', PHP_INT_MAX);
    }

    /**
     * Values the user typed for this post in AIOSEO (table `aioseo_posts`, through its model).
     * Empty strings when unknown: AIOSEO stores null when a field equals the template.
     *
     * @return array{title: string, description: string, og_description: string, twitter_description: string, og_image_type: string, twitter_image_type: string, twitter_use_og: bool}
     */
    private static function ownValues(int $postId): array
    {
        $values = [
            'title' => '',
            'description' => '',
            'og_description' => '',
            'twitter_description' => '',
            'og_image_type' => '',
            'twitter_image_type' => '',
            'twitter_use_og' => true,
        ];
        $post = $postId > 0 ? get_post($postId) : null;
        $model = null;

        try {
            $meta = aioseo()->meta ?? null;
            $metaData = is_object($meta) ? $meta->metaData ?? null : null;
            $model = $post !== null && is_object($metaData) && method_exists($metaData, 'getMetaData') ? $metaData->getMetaData($post) : null;
        } catch (\Throwable $e) {
            error_log('event=seo_bridge.aioseo_meta_failed level=WARN post=' . $postId . ' error=' . json_encode($e->getMessage()));
        }

        if (!is_object($model)) {
            return $values;
        }

        foreach (['title', 'description', 'og_description', 'twitter_description', 'og_image_type', 'twitter_image_type'] as $key) {
            $value = $model->{$key} ?? '';
            $values[$key] = is_scalar($value) ? trim((string) $value) : '';
        }

        $values['twitter_use_og'] = (bool) ($model->twitter_use_og ?? true);

        return $values;
    }

    /**
     * @param list<array<string, mixed>> $nodes
     *
     * @return list<array<string, mixed>>
     */
    private static function escapeTags(array $nodes): array
    {
        array_walk_recursive($nodes, static function (mixed &$value): void {
            if (is_string($value)) {
                $value = str_replace('#', '&#35;', $value);
            }
        });

        return $nodes;
    }
}
