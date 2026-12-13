<?php

declare(strict_types=1);

namespace SeoBridge\WordPress;

use SeoBridge\Core\Collector;
use SeoBridge\Core\PageSeoData;
use SeoBridge\Core\Schema\HostSchema;
use SeoBridge\Core\Schema\PrimaryImage;
use SeoBridge\Core\Schema\TypedNodes;
use SeoBridge\Core\ThemeVersion;
use SeoBridge\WordPress\Hosts\Aioseo;
use SeoBridge\WordPress\Hosts\SeoPress;
use Throwable;
use WP_Post;
use WP_Term;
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

            $version = app(Config::class)->get('theme.version');

            if (!ThemeVersion::supported($version)) {
                self::refuse($version);

                return;
            }

            app()->load($dir . '/yootheme/bootstrap.php');
            add_filter('template_include', [self::class, 'resolve'], 999);

            // Record what the SEO plugin's final graph covers (printed in wp_head, before the
            // body renders the theme's breadcrumbs), so the theme's duplicates can step aside.
            $record = static function ($graph) {
                if (is_array($graph)) {
                    HostSchema::record($graph);
                }

                return $graph;
            };
            add_filter('wpseo_schema_graph', $record, PHP_INT_MAX);
            add_filter('rank_math/json_ld', $record, 999);
            add_filter('aioseo_schema_output', $record, PHP_INT_MAX);
        }, 20);
    }

    public static function resolve(string $template): string
    {
        try {
            [$layout, $params] = self::currentLayout();
            $nodes = $layout === null ? [] : self::findNodes($layout, ['seo_bridge', 'seo_schema']);

            foreach ($nodes as $node) {
                // Rendering runs the prerender transforms, which resolve dynamic sources.
                app(Builder::class)->render(json_encode($node, JSON_THROW_ON_ERROR), $params);
            }

            self::debug('resolve', [
                'layout' => $layout === null ? 'none' : 'found',
                'nodes' => (string) count($nodes),
                'collected' => Collector::get() === null ? 'no' : 'yes',
                'schema_elements' => (string) count(Collector::schema()),
                'params' => implode(',', array_keys($params)),
            ]);
        } catch (Throwable $e) {
            // Path only: a query string can carry tokens or personal data.
            error_log(sprintf('event=seo_bridge.resolve_failed path=%s error=%s', self::requestPath(), $e->getMessage()));
        }

        $host = self::host();
        $data = Collector::get();

        if ($data !== null) {
            match ($host) {
                'yoast' => self::feedYoast($data),
                'rankmath' => self::feedRankMath($data),
                'aioseo' => Aioseo::feed($data),
                'seopress' => SeoPress::feed($data),
                // An SEO plugin without an adapter prints its own head: printing ours too would
                // duplicate every tag. The page keeps that plugin's values.
                'other' => self::debug('host_unsupported', ['host' => 'other']),
                default => self::standalone($data),
            };

            if ($data->noSchema) {
                self::removeSchema($host);
            }
        }

        $errors = [];
        $typed = $data?->noSchema === true || Collector::schema() === [] ? [] : TypedNodes::build(
            Collector::schema(),
            self::pageUrl(),
            wp_timezone(),
            static fn(string $path): string => (string) Url::to($path, [], is_ssl()),
            $errors,
        );

        // A Schema element that failed is skipped; someone must look at its values.
        foreach ($errors as $error) {
            error_log('event=seo_bridge.schema_error level=ERROR path=' . self::requestPath() . ' error=' . json_encode($error));
        }

        if ($typed !== []) {
            self::addTypedNodes($host, $typed);
        }

        if ($data !== null || $typed !== []) {
            self::debug('feed', [
                'host' => $host,
                'image' => $data === null || $data->image === '' ? 'none' : $data->image,
                'schema' => $data?->noSchema === true ? 'removed' : 'kept',
                'typed_nodes' => (string) count($typed),
            ]);
        }

        return $template;
    }

    /**
     * The SEO plugin that renders the head. "other": a known SEO plugin without an adapter.
     */
    private static function host(): string
    {
        return match (true) {
            defined('WPSEO_VERSION') => 'yoast',
            defined('RANK_MATH_VERSION') => 'rankmath',
            Aioseo::active() => 'aioseo',
            SeoPress::active() => 'seopress',
            defined('THE_SEO_FRAMEWORK_VERSION'), defined('SLIM_SEO_VER'), defined('SMARTCRAWL_VERSION'), defined('SQ_VERSION') => 'other',
            default => 'standalone',
        };
    }

    /**
     * Typed nodes (Schema element) join the SEO plugin's graph, linked to its page node; with no
     * SEO plugin the bridge prints them as its own JSON-LD graph.
     *
     * @param list<array<string, mixed>> $nodes
     */
    private static function addTypedNodes(string $host, array $nodes): void
    {
        $merge = static fn($graph) => is_array($graph) ? TypedNodes::merge($graph, $nodes) : $graph;

        match ($host) {
            'yoast' => add_filter('wpseo_schema_graph', $merge, 30),
            // After Rank Math's own entities (10, 99) and the image rewrite (120); before the recorder.
            'rankmath' => add_filter('rank_math/json_ld', $merge, 130),
            'aioseo' => Aioseo::addTypedNodes($nodes),
            // No page graph to join (SEOPress free, unsupported plugins): the bridge's own block.
            default => add_action('wp_head', static function () use ($nodes): void {
                $json = json_encode(
                    ['@context' => 'https://schema.org', '@graph' => $nodes],
                    JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE,
                );

                if ($json === false) {
                    error_log('event=seo_bridge.schema_error level=ERROR error=' . json_encode(json_last_error_msg()));
                } else {
                    echo '<script type="application/ld+json" class="seo-bridge-schema">' . $json . "</script>\n";
                }
            }, 5),
        };
    }

    /** Canonical-ish URL of the current page: the permalink when singular, else path without query. */
    private static function pageUrl(): string
    {
        $permalink = is_singular() ? get_permalink() : false;

        if (is_string($permalink) && $permalink !== '') {
            return $permalink;
        }

        // The request path already holds a subdirectory install's base ("/blog/events/"), so it
        // goes on the site's origin, not on home_url() ("…/blog" + "/blog/events/").
        $home = wp_parse_url(home_url());
        $origin = ($home['scheme'] ?? 'https') . '://' . ($home['host'] ?? '') . (isset($home['port']) ? ':' . $home['port'] : '');

        return $origin . self::requestPath();
    }

    private static function requestPath(): string
    {
        $uri = $_SERVER['REQUEST_URI'] ?? '';

        return is_string($uri) ? (string) strtok($uri, '?') : '';
    }

    /**
     * Stays off on a YOOtheme Pro version with the image handler RCE (see ThemeVersion): no element,
     * no head output. Admins see why; the WARN goes to the log on admin requests only, so the front
     * end of an outdated site does not flood it.
     */
    private static function refuse(mixed $version): void
    {
        if (!is_admin()) {
            return;
        }

        error_log(ThemeVersion::logLine($version));

        add_action('admin_notices', static function () use ($version): void {
            if (!current_user_can('update_themes')) {
                return;
            }

            printf(
                '<div class="notice notice-error"><p>%s</p></div>',
                esc_html(sprintf(
                    /* translators: 1: installed YOOtheme Pro version, 2: minimum version */
                    __('SEO Bridge for YOOtheme Pro is inactive: YOOtheme Pro %1$s has a critical security vulnerability (CVE-2026-102785). Update YOOtheme Pro to %2$s or later.', 'seo-bridge-for-yootheme-pro'),
                    is_string($version) && $version !== '' ? $version : '(unknown version)',
                    ThemeVersion::MINIMUM,
                )),
            );
        });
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

    /**
     * The layout that will render this page: the matched template's, else the post's own.
     * Both come from storage YOOtheme owns, so their shape is checked, not assumed.
     *
     * @return array{0: ?array<mixed>, 1: array<mixed>}
     */
    private static function currentLayout(): array
    {
        $template = app(Config::class)->get('app.template');

        if (is_array($template) && is_array($template['layout'] ?? null) && $template['layout'] !== []) {
            $params = is_array($template['params'] ?? null) ? $template['params'] : [];

            return [$template['layout'], $params + [
                'prefix' => 'seo-bridge',
                'template' => $template['type'] ?? null,
            ]];
        }

        $post = get_queried_object();

        if ($post instanceof WP_Post && ($json = PostHelper::matchContent($post->post_content)) !== null) {
            $layout = json_decode($json, true, 512, JSON_THROW_ON_ERROR);

            return [is_array($layout) ? $layout : null, ['prefix' => 'seo-bridge', 'post' => $post]];
        }

        return [null, []];
    }

    /**
     * Every node of the given element types, depth-first in layout order.
     *
     * @param array<mixed> $node
     * @param list<string> $types
     *
     * @return list<array<mixed>>
     */
    private static function findNodes(array $node, array $types): array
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

    /** @internal shared with the host adapters */
    public static function imageUrl(PageSeoData $data): string
    {
        // Passing $secure makes YOOtheme return an absolute URL; social crawlers ignore relative ones.
        return $data->image === '' ? '' : (string) Url::to($data->image, [], is_ssl());
    }

    /**
     * Hands the values to Yoast through its public filters; Yoast keeps rendering the head.
     *
     * Rule (shared with Rank Math): what the user set explicitly on the post in Yoast wins; the
     * bridge value outranks Yoast's automatic fallbacks (excerpt, featured image), because
     * binding the element in a YOOtheme template is itself an explicit choice.
     * - Title: only the `%%title%%` variable is replaced, so Yoast's title template
     *   (separator, site name, a custom per-post SEO title) stays in charge.
     * - Description: unless the post has a Yoast meta / social description.
     * - Image: unless the post has a Yoast social image. Yoast's own image keeps its
     *   width/height/type tags, so those are corrected (or dropped) along with the URL; when
     *   Yoast found no image at all, the bridge image is added.
     * Twitter title/description are left alone: X falls back to the og:* values.
     */
    private static function feedYoast(PageSeoData $data): void
    {
        $postId = self::postId();
        $explicit = static fn(string ...$keys): bool => self::yoastOwn(...$keys);

        // Title: posts only. Archive title templates use %%term_title%% / %%name%%, and an archive
        // has no post ID to match the replacement against.
        if ($data->title !== '' && $postId > 0) {
            add_filter('wpseo_replacements', static function ($replacements, $args) use ($data, $postId) {
                // Only for the page being rendered: replacement vars also run for other objects.
                $isCurrent = self::objectId($args) === $postId;

                if ($isCurrent && is_array($replacements) && array_key_exists('%%title%%', $replacements)) {
                    $replacements['%%title%%'] = $data->title;
                }

                return $replacements;
            }, 20, 2);
        }

        if ($data->description !== '') {
            $description = static fn() => $data->description;

            if (!$explicit('_yoast_wpseo_metadesc')) {
                add_filter('wpseo_metadesc', $description, 20);
            }

            // Yoast's og:description falls back to the meta description, then the excerpt.
            if (!$explicit('_yoast_wpseo_opengraph-description', '_yoast_wpseo_metadesc')) {
                add_filter('wpseo_opengraph_desc', $description, 20);
            }
        }

        $image = self::imageUrl($data);

        if ($image === '') {
            return;
        }

        if (!$explicit('_yoast_wpseo_opengraph-image', '_yoast_wpseo_opengraph-image-id')) {
            $meta = self::imageMeta($image);

            add_filter('wpseo_add_opengraph_additional_images', static function ($images) use ($image) {
                $canAdd = is_object($images) && method_exists($images, 'has_images') && method_exists($images, 'add_image_by_url');

                if ($canAdd && !$images->has_images()) {
                    $images->add_image_by_url($image);
                }

                return $images;
            });
            add_filter('wpseo_opengraph_image', static fn() => $image, 20);
            add_filter('wpseo_opengraph_image_width', static fn() => $meta['width'], 20);
            add_filter('wpseo_opengraph_image_height', static fn() => $meta['height'], 20);
            add_filter('wpseo_opengraph_image_type', static fn() => $meta['type'], 20);
            // JSON-LD: the same image becomes the page's primary image, so schema matches og:image.
            add_filter('wpseo_schema_graph', static fn($graph) => is_array($graph) ? PrimaryImage::apply($graph, $image, $meta) : $graph, 20);
        }

        if (!$explicit('_yoast_wpseo_twitter-image', '_yoast_wpseo_twitter-image-id')) {
            add_filter('wpseo_twitter_image', static fn() => $image, 20);
        }
    }

    /**
     * The queried post's ID; 0 on archives, search and 404 pages, whose queried object is a term,
     * a user or nothing (get_queried_object_id() would return a term or user ID there).
     *
     * @internal shared with the host adapters
     */
    public static function postId(): int
    {
        $object = get_queried_object();

        return $object instanceof WP_Post ? (int) $object->ID : 0;
    }

    /**
     * Whether any of these values was set by hand for the queried post or term: post meta on a
     * post, term meta (same keys: Rank Math, SEOPress) on a category/tag archive, nothing else.
     *
     * @internal shared with the host adapters
     */
    public static function hasOwnMeta(string ...$keys): bool
    {
        $object = get_queried_object();

        foreach ($keys as $key) {
            $value = match (true) {
                $object instanceof WP_Post => get_post_meta($object->ID, $key, true),
                $object instanceof WP_Term => get_term_meta($object->term_id, $key, true),
                default => '',
            };

            if (is_scalar($value) && (string) $value !== '') {
                return true;
            }
        }

        return false;
    }

    /**
     * Yoast keeps a post's values in post meta ("_yoast_wpseo_metadesc") but a term's in its own
     * option, read through WPSEO_Taxonomy_Meta ("desc", "opengraph-image"…).
     */
    private static function yoastOwn(string ...$keys): bool
    {
        $object = get_queried_object();

        if (!$object instanceof WP_Term) {
            return self::hasOwnMeta(...$keys);
        }

        if (!class_exists('WPSEO_Taxonomy_Meta')) {
            return false;
        }

        foreach ($keys as $key) {
            $name = str_replace(['_yoast_wpseo_', 'metadesc'], ['', 'desc'], $key);
            $value = \WPSEO_Taxonomy_Meta::get_term_meta($object, $object->taxonomy, $name);

            if (is_scalar($value) && (string) $value !== '') {
                return true;
            }
        }

        return false;
    }

    /** @internal ID of a hook's context object (a WP_Post, or the SEO plugin's args object); 0 when absent. */
    public static function objectId(mixed $object): int
    {
        $id = is_object($object) && isset($object->ID) ? $object->ID : 0;

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * Width/height/MIME type of an image URL when it is a media library attachment; zeros and an
     * empty type otherwise, which makes the SEO plugin omit those tags instead of printing wrong ones.
     *
     * @return array{width: int, height: int, type: string}
     *
     * @internal shared with the host adapters
     */
    public static function imageMeta(string $url): array
    {
        $id = attachment_url_to_postid($url);
        $meta = $id > 0 ? wp_get_attachment_metadata($id) : false;

        return [
            'width' => (int) ($meta['width'] ?? 0),
            'height' => (int) ($meta['height'] ?? 0),
            'type' => $id > 0 ? (string) get_post_mime_type($id) : '',
        ];
    }

    /**
     * Hands the values to Rank Math through its public hooks; Rank Math keeps rendering the head.
     *
     * Same rule as Yoast: what the user set explicitly on the post in Rank Math wins.
     * Unlike Yoast, Rank Math always derives a description (excerpt, then template) and an image
     * (featured, then content, then default); the bridge value outranks those automatic fallbacks,
     * because binding the element in a YOOtheme template is itself an explicit choice.
     * - Title: only the `%title%` variable is replaced (`rank_math/replacements`).
     * - Description: `rank_math/frontend/description`, unless the post has `rank_math_description`.
     *   og:description and twitter:description fall back to it.
     * - Image: added through `rank_math/opengraph/{network}/add_images`, before Rank Math picks
     *   its own, unless the post has a Facebook/Twitter image set in Rank Math.
     */
    private static function feedRankMath(PageSeoData $data): void
    {
        $postId = self::postId();
        $explicit = static fn(string ...$keys): bool => self::hasOwnMeta(...$keys);

        // Title: posts only (archive templates use %term%; no post ID to match against).
        if ($data->title !== '' && $postId > 0) {
            add_filter('rank_math/replacements', static function ($replacements, $args) use ($data, $postId) {
                // Only for the page being rendered: replacement vars also run for other objects.
                $isCurrent = self::objectId($args) === $postId;

                if ($isCurrent && is_array($replacements) && array_key_exists('%title%', $replacements)) {
                    $replacements['%title%'] = $data->title;
                }

                return $replacements;
            }, 20, 2);
        }

        if ($data->description !== '' && !$explicit('rank_math_description')) {
            add_filter('rank_math/frontend/description', static fn() => $data->description, 20);
        }

        $image = self::imageUrl($data);

        if ($image === '') {
            return;
        }

        foreach (['facebook', 'twitter'] as $network) {
            // The meta key prefix lives on the network object, which Image keeps private; read it
            // here, before the network's image() callback (priority 30) builds the images. Twitter
            // switches to the "facebook" prefix when "use Facebook data" is on.
            $prefix = $network;
            add_action("rank_math/opengraph/{$network}", static function ($opengraph) use (&$prefix): void {
                if (is_object($opengraph) && isset($opengraph->prefix) && is_string($opengraph->prefix)) {
                    $prefix = $opengraph->prefix;
                }
            }, 29);

            add_action("rank_math/opengraph/{$network}/add_images", static function ($images) use ($image, $explicit, &$prefix): void {
                $canAdd = is_object($images) && method_exists($images, 'add_image_by_url');

                if ($canAdd && !$explicit("rank_math_{$prefix}_image_id")) {
                    $images->add_image_by_url($image);
                }
            });

            unset($prefix); // break the reference before the next iteration
        }

        // JSON-LD: Rank Math derives its primary image from the featured image, not from og:image.
        // After its own entity hooks (10 and 99), make the bridge image the primary one.
        if (!$explicit('rank_math_facebook_image_id')) {
            $meta = self::imageMeta($image);
            add_filter('rank_math/json_ld', static fn($graph) => is_array($graph) ? PrimaryImage::apply($graph, $image, $meta) : $graph, 120);
        }
    }

    /**
     * Per-page switch: the page prints no JSON-LD at all. The bridge has no schema of its own on
     * WordPress, so this only silences the SEO plugin, through each one's documented off switch.
     * - Yoast: `wpseo_json_ld_output` returning false (Schema_Presenter prints nothing).
     * - Rank Math: an empty `rank_math/json_ld` array (JsonLD::json_ld() returns early). It runs
     *   last, after every other schema filter.
     * - AIOSEO: `aioseo_schema_disable`; SEOPress: its schema blocks filtered to nothing.
     * Unsupported SEO plugins keep their JSON-LD (there is no common switch).
     */
    private static function removeSchema(string $host): void
    {
        match ($host) {
            'yoast' => add_filter('wpseo_json_ld_output', '__return_false', PHP_INT_MAX),
            'rankmath' => add_filter('rank_math/json_ld', static fn() => [], PHP_INT_MAX),
            'aioseo' => Aioseo::removeSchema(),
            'seopress' => SeoPress::removeSchema(),
            default => null,
        };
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
