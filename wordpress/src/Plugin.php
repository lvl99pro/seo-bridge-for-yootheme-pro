<?php

declare(strict_types=1);

namespace SeoBridge\WordPress;

use SeoBridge\Core\Collector;
use SeoBridge\Core\PageSeoData;
use Throwable;
use WP_Post;
use YOOtheme\Builder;
use YOOtheme\Builder\Wordpress\PostHelper;
use YOOtheme\Config;
use YOOtheme\Url;

use function YOOtheme\app;

/**
 * WordPress adapter.
 *
 * Timing (YOOtheme 5.0.x): the theme matches the template in `template_include` (priority 20)
 * and stores it in config `app.template`; the layout itself renders later, inside <body>.
 * We resolve only the SEO element at `template_include` priority 999, i.e. before `wp_head`.
 */
final class Plugin
{
    public static function boot(string $dir): void
    {
        add_action('after_setup_theme', static function () use ($dir): void {
            if (!function_exists('YOOtheme\app')) {
                return; // YOOtheme Pro is not the active theme.
            }

            app()->load($dir . '/yootheme/bootstrap.php');
            add_filter('template_include', [self::class, 'resolve'], 999);
        }, 20);
    }

    public static function resolve(string $template): string
    {
        try {
            [$layout, $params] = self::currentLayout();
            $node = $layout === null ? null : self::findNode($layout, 'seo_bridge');

            if ($node !== null) {
                // Rendering runs the prerender transforms, which resolve dynamic sources.
                app(Builder::class)->render(json_encode($node, JSON_THROW_ON_ERROR), $params);
            }

            self::debug('resolve', [
                'layout' => $layout === null ? 'none' : 'found',
                'node' => $node === null ? 'none' : 'found',
                'collected' => Collector::get() === null ? 'no' : 'yes',
                'params' => implode(',', array_keys($params)),
            ]);
        } catch (Throwable $e) {
            error_log(sprintf(
                'event=seo_bridge.resolve_failed url=%s error=%s',
                $_SERVER['REQUEST_URI'] ?? '',
                $e->getMessage(),
            ));
        }

        $data = Collector::get();

        if ($data !== null) {
            defined('WPSEO_VERSION') ? self::feedYoast($data) : self::standalone($data);
        }

        return $template;
    }

    /**
     * Structured debug line, only when SEO_BRIDGE_DEBUG is true (off in production).
     *
     * @param array<string, string> $fields
     */
    private static function debug(string $event, array $fields): void
    {
        if (!defined('SEO_BRIDGE_DEBUG') || !SEO_BRIDGE_DEBUG) {
            return;
        }

        $pairs = array_map(static fn($k, $v) => "{$k}={$v}", array_keys($fields), $fields);
        error_log("event=seo_bridge.{$event} " . implode(' ', $pairs));
    }

    /** @return array{0: ?array<string, mixed>, 1: array<string, mixed>} */
    private static function currentLayout(): array
    {
        $template = app(Config::class)->get('app.template');

        if (is_array($template) && !empty($template['layout'])) {
            return [$template['layout'], ($template['params'] ?? []) + [
                'prefix' => 'seo-bridge',
                'template' => $template['type'] ?? null,
            ]];
        }

        $post = get_queried_object();

        if ($post instanceof WP_Post && ($json = PostHelper::matchContent($post->post_content)) !== null) {
            return [json_decode($json, true, 512, JSON_THROW_ON_ERROR), ['prefix' => 'seo-bridge', 'post' => $post]];
        }

        return [null, []];
    }

    /**
     * @param array<string, mixed> $node
     *
     * @return ?array<string, mixed>
     */
    private static function findNode(array $node, string $type): ?array
    {
        if (($node['type'] ?? null) === $type) {
            return $node;
        }

        foreach ($node['children'] ?? [] as $child) {
            if (is_array($child) && ($found = self::findNode($child, $type)) !== null) {
                return $found;
            }
        }

        return null;
    }

    private static function imageUrl(PageSeoData $data): string
    {
        // Passing $secure makes YOOtheme return an absolute URL; social crawlers ignore relative ones.
        return $data->image === '' ? '' : (string) Url::to($data->image, [], is_ssl());
    }

    /**
     * Hands the values to Yoast through its public filters; Yoast keeps rendering the head.
     *
     * Rule: what the user set explicitly in Yoast wins; the bridge only fills gaps.
     * - Title: only the `%%title%%` variable is replaced, so Yoast's title template
     *   (separator, site name, a custom per-post SEO title) stays in charge.
     * - Description and images: used only when Yoast has no value of its own.
     * Twitter title/description are left alone: X falls back to the og:* values.
     */
    private static function feedYoast(PageSeoData $data): void
    {
        $fillEmpty = static fn(string $value) => static fn($current) => (string) $current === '' ? $value : $current;

        if ($data->title !== '') {
            add_filter('wpseo_replacements', static function ($replacements, $args) use ($data) {
                // Only for the page being rendered: replacement vars also run for other objects.
                $isCurrent = (int) ($args->ID ?? 0) === (int) get_queried_object_id();

                if ($isCurrent && is_array($replacements) && array_key_exists('%%title%%', $replacements)) {
                    $replacements['%%title%%'] = $data->title;
                }

                return $replacements;
            }, 20, 2);
        }

        if ($data->description !== '') {
            add_filter('wpseo_metadesc', $fillEmpty($data->description), 20);
            add_filter('wpseo_opengraph_desc', $fillEmpty($data->description), 20);
        }

        $image = self::imageUrl($data);

        if ($image !== '') {
            add_filter('wpseo_opengraph_image', $fillEmpty($image), 20);
            add_filter('wpseo_twitter_image', $fillEmpty($image), 20);
        }
    }

    /** No SEO plugin: print the minimal head tags ourselves. */
    private static function standalone(PageSeoData $data): void
    {
        if ($data->title !== '') {
            // Replace only the title part: WordPress keeps its separator and site name.
            add_filter('document_title_parts', static function (array $parts) use ($data): array {
                $parts['title'] = $data->title;

                return $parts;
            }, 20);
        }

        add_action('wp_head', static function () use ($data): void {
            $tags = [
                ['name', 'description', $data->description],
                ['property', 'og:title', $data->title],
                ['property', 'og:description', $data->description],
                ['property', 'og:image', self::imageUrl($data)],
                ['name', 'twitter:card', $data->image !== '' ? 'summary_large_image' : 'summary'],
            ];

            foreach ($tags as [$attr, $key, $value]) {
                if ($value !== '') {
                    printf("<meta %s=\"%s\" content=\"%s\">\n", $attr, esc_attr($key), esc_attr($value));
                }
            }
        }, 1);
    }
}
