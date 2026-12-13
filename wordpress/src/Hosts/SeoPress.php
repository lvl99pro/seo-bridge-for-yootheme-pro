<?php

declare(strict_types=1);

namespace SeoBridge\WordPress\Hosts;

use SeoBridge\Core\PageSeoData;
use SeoBridge\WordPress\Plugin;

/**
 * SEOPress (free and PRO): hands the values over through its public filters; SEOPress keeps
 * rendering the head. Its front-end code loads at `wp_head` priority 0, so filters added at
 * `template_include` are in time (they cannot be unhooked there, only filtered).
 *
 * Same rule as the other hosts: what the user set by hand on the post in SEOPress wins.
 * - Title: only the `%%post_title%%` / `%%title%%` variables are replaced
 *   (`seopress_titles_template_replace_array`, a positional array matched against
 *   `seopress_titles_template_variables_array`), so the user's template stays. Skipped when the
 *   post has its own SEOPress title (it could contain those variables too).
 * - Description: `seopress_titles_desc`; og/twitter:description fall back to it unless set by
 *   hand in the post's social tab.
 * - Image: `seopress_social_og_thumb` / `seopress_social_twitter_card_thumb` receive the printed
 *   `<meta>` block; the bridge returns the same block for its image.
 * - JSON-LD: the free plugin prints no page graph (no WebPage node to link to): typed nodes go
 *   into the bridge's own block, as with no SEO plugin.
 */
final class SeoPress
{
    /** @var list<mixed> */
    private static array $variables = [];

    public static function active(): bool
    {
        return defined('SEOPRESS_VERSION');
    }

    public static function feed(PageSeoData $data): void
    {
        $own = static fn(string ...$keys): bool => Plugin::hasOwnMeta(...$keys);

        // Title: posts only (archive templates use %%term_title%%).
        if ($data->title !== '' && Plugin::postId() > 0 && !$own('_seopress_titles_title')) {
            add_filter('seopress_titles_template_variables_array', static function ($variables) {
                self::$variables = is_array($variables) ? array_values($variables) : [];

                return $variables;
            }, PHP_INT_MAX);
            add_filter('seopress_titles_template_replace_array', static function ($replace) use ($data) {
                if (!is_array($replace)) {
                    return $replace;
                }

                foreach (self::$variables as $i => $variable) {
                    if (in_array($variable, ['%%post_title%%', '%%title%%'], true) && array_key_exists($i, $replace)) {
                        // SEOPress escapes its own values and prints the title as is.
                        $replace[$i] = esc_attr($data->title);
                    }
                }

                return $replace;
            }, 20);
        }

        if ($data->description !== '' && !$own('_seopress_titles_desc')) {
            add_filter('seopress_titles_desc', static fn() => $data->description, 20);
        }

        $image = Plugin::imageUrl($data);

        if ($image === '') {
            return;
        }

        if (!$own('_seopress_social_fb_img')) {
            add_filter('seopress_social_og_thumb', static fn() => self::ogImage($image), 20);
        }

        // Twitter reuses the Facebook image when its own is empty: a hand-set Facebook image wins there too.
        if (!$own('_seopress_social_twitter_img', '_seopress_social_fb_img')) {
            add_filter('seopress_social_twitter_card_thumb', static fn() => '<meta name="twitter:image" content="' . esc_url($image) . '">', 20);
        }
    }

    public static function removeSchema(): void
    {
        add_filter('seopress_schemas_website_html', static fn() => '', PHP_INT_MAX);
        add_filter('seopress_schemas_organization_html', static fn() => '', PHP_INT_MAX);
        add_filter('seopress_schemas_graph', static fn() => [], PHP_INT_MAX);
    }

    /** The og:image block in SEOPress's own format. */
    private static function ogImage(string $image): string
    {
        $meta = Plugin::imageMeta($image);
        $html = '<meta property="og:image" content="' . esc_url($image) . "\">\n";

        if (is_ssl() && str_starts_with($image, 'https://')) {
            $html .= '<meta property="og:image:secure_url" content="' . esc_url($image) . "\">\n";
        }

        if ($meta['width'] > 0 && $meta['height'] > 0) {
            $html .= '<meta property="og:image:width" content="' . $meta['width'] . "\">\n";
            $html .= '<meta property="og:image:height" content="' . $meta['height'] . "\">\n";
        }

        $id = attachment_url_to_postid($image);
        $alt = $id > 0 ? get_post_meta($id, '_wp_attachment_image_alt', true) : '';

        if (is_string($alt) && $alt !== '') {
            $html .= '<meta property="og:image:alt" content="' . esc_attr($alt) . "\">\n";
        }

        return rtrim($html, "\n");
    }
}
