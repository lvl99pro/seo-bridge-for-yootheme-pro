<?php

declare(strict_types=1);

namespace SeoBridge\WordPress;

use SeoBridge\Core\LayoutUsage;
use Throwable;
use WP_Post;
use WP_Query;
use YOOtheme\Builder\Templates\TemplateHelper;
use YOOtheme\Builder\Wordpress\PostHelper;
use YOOtheme\Event;
use YOOtheme\Url;

use function YOOtheme\app;

/**
 * Admin screens that answer "where is this configured?": a help page under Tools listing the
 * templates and pages that hold the bridge's elements, and a box on the post edit screen naming
 * the source of that post's SEO values. Both only read; settings stay in the YOOtheme builder,
 * the only place where dynamic content can be bound.
 *
 * @phpstan-import-type Usage from LayoutUsage
 */
final class Admin
{
    public const SLUG = 'seo-bridge';

    /** Same capability as the YOOtheme customizer: the page links into it. */
    private const CAPABILITY = 'edit_theme_options';

    public static function boot(string $pluginFile): void
    {
        add_action('admin_menu', [self::class, 'menu']);
        add_action('add_meta_boxes', [self::class, 'addMetaBox'], 10, 2);
        add_filter('plugin_action_links_' . plugin_basename($pluginFile), [self::class, 'actionLinks']);
    }

    public static function menu(): void
    {
        add_management_page(
            __('SEO Bridge', 'seo-bridge-for-yootheme-pro'),
            __('SEO Bridge', 'seo-bridge-for-yootheme-pro'),
            self::CAPABILITY,
            self::SLUG,
            [self::class, 'renderPage'],
        );
    }

    /**
     * @param array<int|string, string> $links
     *
     * @return array<int|string, string>
     */
    public static function actionLinks(array $links): array
    {
        if (current_user_can(self::CAPABILITY)) {
            array_unshift($links, sprintf('<a href="%s">%s</a>', esc_url(self::pageUrl()), esc_html__('How it works', 'seo-bridge-for-yootheme-pro')));
        }

        return $links;
    }

    public static function addMetaBox(string $postType, mixed $post): void
    {
        if (!$post instanceof WP_Post || !is_post_type_viewable($postType)) {
            return;
        }

        add_meta_box(self::SLUG, __('SEO Bridge', 'seo-bridge-for-yootheme-pro'), [self::class, 'renderMetaBox'], $postType, 'side', 'low');
    }

    public static function renderMetaBox(WP_Post $post): void
    {
        $host = Plugin::host();
        $template = self::templateFor($post);
        $usage = $template === null ? null : LayoutUsage::summarize(is_array($template['layout'] ?? null) ? $template['layout'] : []);
        $source = '';

        if ($template !== null) {
            $name = is_string($template['name'] ?? null) ? $template['name'] : '';

            $source = sprintf(
                /* translators: %s: YOOtheme template name */
                LayoutUsage::isEmpty($usage) ? __('This post uses the YOOtheme template “%s”, which has no SEO element.', 'seo-bridge-for-yootheme-pro') : __('Search and social values for this post come from the YOOtheme template “%s”.', 'seo-bridge-for-yootheme-pro'),
                $name,
            );
        } elseif (($own = self::ownLayout($post)) !== null && !LayoutUsage::isEmpty($usage = LayoutUsage::summarize($own))) {
            $source = __('Search and social values for this page come from the SEO element in its builder layout.', 'seo-bridge-for-yootheme-pro');
        } else {
            $usage = null;
            $source = __('No SEO element applies to this post.', 'seo-bridge-for-yootheme-pro');
        }

        echo '<p>' . esc_html($source) . '</p>';

        if ($usage !== null && !LayoutUsage::isEmpty($usage)) {
            echo '<p>' . esc_html(self::describe($usage)) . '</p>';

            if ($usage['fields'] !== [] || $usage['schema_types'] !== []) {
                echo '<p>' . esc_html(self::precedence($host)) . '</p>';
            }
        } elseif (in_array($host, ['yoast', 'rankmath', 'aioseo', 'seopress', 'tsf'], true)) {
            /* translators: %s: SEO plugin name */
            echo '<p>' . esc_html(sprintf(__('%s uses its own values.', 'seo-bridge-for-yootheme-pro'), self::hostName($host))) . '</p>';
        }

        if (current_user_can(self::CAPABILITY)) {
            printf('<p><a href="%s">%s</a></p>', esc_url(self::pageUrl()), esc_html__('How SEO Bridge works', 'seo-bridge-for-yootheme-pro'));
        }
    }

    public static function renderPage(): void
    {
        if (!current_user_can(self::CAPABILITY)) {
            return;
        }

        $host = Plugin::host();
        $templates = LayoutUsage::templates(app(TemplateHelper::class)->templates);
        $pages = self::builderPages();

        echo '<div class="wrap">';
        echo '<h1>' . esc_html__('SEO Bridge for YOOtheme Pro', 'seo-bridge-for-yootheme-pro') . '</h1>';

        echo '<h2>' . esc_html__('How it works', 'seo-bridge-for-yootheme-pro') . '</h2><ol>';
        foreach ([
            __('Open YOOtheme Pro, go to Templates (or a page built with the builder) and add the SEO element from the Yoolab group.', 'seo-bridge-for-yootheme-pro'),
            __('Bind its fields to dynamic content: the post title, the excerpt, the featured image, a custom field.', 'seo-bridge-for-yootheme-pro'),
            __('Every page that template renders gets those values in its head and social previews.', 'seo-bridge-for-yootheme-pro'),
        ] as $step) {
            echo '<li>' . esc_html($step) . '</li>';
        }
        echo '</ol><p>' . esc_html__('There is nothing to set on this page: dynamic content can only be bound in the builder, and one template covers every post it renders. The Schema element (also in Yoolab) adds structured data: events, products, local businesses, videos.', 'seo-bridge-for-yootheme-pro') . '</p>';

        echo '<h2>' . esc_html__('Your SEO plugin', 'seo-bridge-for-yootheme-pro') . '</h2>';
        echo '<p>' . esc_html(self::precedence($host)) . '</p>';

        echo '<h2>' . esc_html__('Templates with SEO elements', 'seo-bridge-for-yootheme-pro') . '</h2>';

        if ($templates === []) {
            echo '<p>' . esc_html__('No template has an SEO or Schema element yet.', 'seo-bridge-for-yootheme-pro') . '</p>';
        } else {
            self::table(
                [__('Template', 'seo-bridge-for-yootheme-pro'), __('Applies to', 'seo-bridge-for-yootheme-pro'), __('Sets', 'seo-bridge-for-yootheme-pro'), ''],
                array_map(static fn(array $t): array => [
                    esc_html($t['name']) . ($t['disabled'] ? ' <em>(' . esc_html__('disabled', 'seo-bridge-for-yootheme-pro') . ')</em>' : ''),
                    esc_html(self::typeLabel($t['type'])) . ($t['conditions'] ? '<br><small>' . esc_html__('Only content matching its conditions', 'seo-bridge-for-yootheme-pro') . '</small>' : ''),
                    esc_html(self::describe($t['usage'])),
                    sprintf('<a href="%s">%s</a>', esc_url(self::customizerUrl(self::previewUrl($t['type']))), esc_html__('Open in YOOtheme', 'seo-bridge-for-yootheme-pro')),
                ], $templates),
            );
        }

        echo '<h2>' . esc_html__('Pages built with the builder', 'seo-bridge-for-yootheme-pro') . '</h2>';

        if ($pages === []) {
            echo '<p>' . esc_html__('No builder page has an SEO or Schema element. A page shown through a template uses the template’s element.', 'seo-bridge-for-yootheme-pro') . '</p>';
        } else {
            self::table(
                [__('Page', 'seo-bridge-for-yootheme-pro'), __('Sets', 'seo-bridge-for-yootheme-pro'), ''],
                array_map(static fn(array $p): array => [
                    esc_html($p['title']),
                    esc_html(self::describe($p['usage'])),
                    sprintf('<a href="%s">%s</a>', esc_url(self::customizerUrl($p['url'])), esc_html__('Open in YOOtheme', 'seo-bridge-for-yootheme-pro')),
                ], $pages),
            );
        }

        printf('<p><a class="button button-primary" href="%s">%s</a></p>', esc_url(self::customizerUrl(home_url('/'))), esc_html__('Open YOOtheme Pro', 'seo-bridge-for-yootheme-pro'));
        echo '</div>';
    }

    /**
     * The template YOOtheme renders this post with, matched the way the theme does on the front
     * end (type, terms, language). Internal YOOtheme API: any failure means "unknown", not an error page.
     *
     * @return ?array<mixed>
     */
    private static function templateFor(WP_Post $post): ?array
    {
        try {
            $query = new WP_Query([
                'p' => $post->ID,
                'post_type' => $post->post_type,
                'post_status' => 'any',
                'posts_per_page' => 1,
                'no_found_rows' => true,
                'ignore_sticky_posts' => true,
            ]);
            $view = Event::emit('builder.template', $query);
            $template = is_array($view) ? app(TemplateHelper::class)->match($view) : null;

            return is_array($template) && is_array($template['layout'] ?? null) && $template['layout'] !== [] ? $template : null;
        } catch (Throwable $e) {
            error_log(sprintf('event=seo_bridge.admin_match_failed level=WARN post=%d error=%s', $post->ID, json_encode($e->getMessage())));

            return null;
        }
    }

    /** @return ?array<mixed> the post's own builder layout */
    private static function ownLayout(WP_Post $post): ?array
    {
        $json = PostHelper::matchContent($post->post_content);
        $layout = $json === null ? null : json_decode($json, true);

        return is_array($layout) ? $layout : null;
    }

    /**
     * Builder pages whose layout holds one of the bridge's elements, newest first. The LIKE only
     * narrows the scan; each hit is confirmed by decoding its layout.
     *
     * @return list<array{title: string, url: string, usage: Usage}>
     */
    private static function builderPages(): array
    {
        $wpdb = $GLOBALS['wpdb'] ?? null;

        if (!$wpdb instanceof \wpdb) {
            return [];
        }

        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM %i WHERE post_type <> 'revision' AND post_status IN ('publish', 'future', 'draft', 'pending', 'private') AND post_content LIKE %s ORDER BY post_modified DESC LIMIT 50",
            $wpdb->posts,
            '%' . $wpdb->esc_like('"type":"seo_') . '%',
        ));
        $pages = [];

        foreach ($ids as $id) {
            $post = is_numeric($id) ? get_post((int) $id) : null;
            $layout = $post instanceof WP_Post ? self::ownLayout($post) : null;
            $usage = $layout === null ? null : LayoutUsage::summarize($layout);

            if ($post instanceof WP_Post && $usage !== null && !LayoutUsage::isEmpty($usage)) {
                $pages[] = ['title' => get_the_title($post) ?: '#' . $post->ID, 'url' => (string) get_permalink($post), 'usage' => $usage];
            }
        }

        return $pages;
    }

    /** @param Usage $usage */
    private static function describe(array $usage): string
    {
        $labels = [
            'seo_title' => __('title', 'seo-bridge-for-yootheme-pro'),
            'seo_description' => __('description', 'seo-bridge-for-yootheme-pro'),
            'seo_image' => __('social image', 'seo-bridge-for-yootheme-pro'),
        ];
        $parts = [];

        foreach ($usage['fields'] as $field => $kind) {
            $parts[] = $labels[$field] . ' (' . ($kind === 'dynamic' ? __('dynamic', 'seo-bridge-for-yootheme-pro') : __('fixed text', 'seo-bridge-for-yootheme-pro')) . ')';
        }

        if ($usage['schema_types'] !== []) {
            /* translators: %s: comma-separated schema.org types, e.g. "Event, Product" */
            $parts[] = sprintf(__('structured data: %s', 'seo-bridge-for-yootheme-pro'), implode(', ', $usage['schema_types']));
        }

        return $parts === [] ? __('Nothing yet: its fields are empty.', 'seo-bridge-for-yootheme-pro') : ucfirst(implode('; ', $parts)) . '.';
    }

    /** Which value wins, in the words of the SEO plugin that renders the head. */
    private static function precedence(string $host): string
    {
        return match ($host) {
            /* translators: %s: SEO plugin name */
            'yoast', 'rankmath', 'aioseo', 'seopress', 'tsf' => sprintf(__('%s renders the head. A value you set for a single post in %s (SEO title, meta description, social image) takes priority; the SEO element fills in everything left empty.', 'seo-bridge-for-yootheme-pro'), self::hostName($host), self::hostName($host)),
            'other' => __('The active SEO plugin is not supported yet: it keeps its own values. Schema elements still add their structured data.', 'seo-bridge-for-yootheme-pro'),
            default => __('No SEO plugin is active: SEO Bridge prints the description and social tags itself and replaces the post title in the page title.', 'seo-bridge-for-yootheme-pro'),
        };
    }

    private static function hostName(string $host): string
    {
        return ['yoast' => 'Yoast SEO', 'rankmath' => 'Rank Math', 'aioseo' => 'All in One SEO', 'seopress' => 'SEOPress', 'tsf' => 'The SEO Framework'][$host] ?? $host;
    }

    /** A template type ("single-post", "taxonomy-category", "error-404") in the site's own words. */
    private static function typeLabel(string $type): string
    {
        $label = static function (string $kind, string $name): string {
            $object = $kind === 'taxonomy' ? get_taxonomy($name) : get_post_type_object($name);

            $singular = $object ? ($object->labels->singular_name ?? null) : null;

            return is_string($singular) && $singular !== '' ? $singular : $name;
        };

        return match (true) {
            str_starts_with($type, 'single-') => sprintf(__('Single %s', 'seo-bridge-for-yootheme-pro'), $label('post_type', substr($type, 7))),
            str_starts_with($type, 'archive-') => sprintf(__('%s archive', 'seo-bridge-for-yootheme-pro'), $label('post_type', substr($type, 8))),
            str_starts_with($type, 'taxonomy-') => sprintf(__('%s archive', 'seo-bridge-for-yootheme-pro'), $label('taxonomy', substr($type, 9))),
            $type === 'author-archive' => __('Author archive', 'seo-bridge-for-yootheme-pro'),
            $type === 'date-archive' => __('Date archive', 'seo-bridge-for-yootheme-pro'),
            $type === 'search' => __('Search results', 'seo-bridge-for-yootheme-pro'),
            $type === 'error-404' => __('404 page', 'seo-bridge-for-yootheme-pro'),
            default => $type,
        };
    }

    /** A page the template renders, so the customizer opens on it; the home page otherwise. */
    private static function previewUrl(string $type): string
    {
        $url = match (true) {
            str_starts_with($type, 'single-') => ($ids = get_posts(['post_type' => substr($type, 7), 'numberposts' => 1, 'fields' => 'ids'])) ? get_permalink($ids[0]) : false,
            str_starts_with($type, 'archive-') => get_post_type_archive_link(substr($type, 8)),
            default => false,
        };

        return is_string($url) && $url !== '' ? $url : home_url('/');
    }

    private static function customizerUrl(string $site): string
    {
        return (string) Url::route('customizer', ['site' => $site, 'return' => self::pageUrl()]);
    }

    private static function pageUrl(): string
    {
        return admin_url('tools.php?page=' . self::SLUG);
    }

    /**
     * @param list<string> $head plain text
     * @param list<list<string>> $rows already-escaped HTML cells
     */
    private static function table(array $head, array $rows): void
    {
        echo '<table class="widefat striped"><thead><tr>';
        foreach ($head as $cell) {
            echo '<th>' . esc_html($cell) . '</th>';
        }
        echo '</tr></thead><tbody>';
        foreach ($rows as $row) {
            echo '<tr><td>' . implode('</td><td>', $row) . '</td></tr>';
        }
        echo '</tbody></table>';
    }
}
