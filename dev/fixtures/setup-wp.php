<?php
// Sandbox fixture for the SEO Bridge spike: post 540 + a single-post template with the SEO element.
// Argument "no-schema" turns on the element's "remove structured data" switch; run without it to restore.
$noSchema = in_array('no-schema', $args ?? [], true);
$img = get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1]);
echo 'attachment=' . ($img ? $img[0]->ID . ' ' . wp_get_attachment_url($img[0]->ID) : 'none') . "\n";
if ($img) {
    set_post_thumbnail(540, $img[0]->ID);
}
wp_update_post(['ID' => 540, 'post_excerpt' => 'Spike excerpt: this <b>teaser</b> should become the meta description.']);

$src = fn(array $props) => ['query' => ['name' => 'posts.singlePost'], 'props' => $props];
$bind = fn(string $name) => ['name' => $name, 'filters' => ['search' => '']];

$elements = [
    ['type' => 'seo_bridge', 'props' => $noSchema ? ['seo_no_schema' => true] : new stdClass(), 'source' => $src([
        // "before" proves the head title and description come from the bridge, not the host's own default.
        'seo_title' => ['name' => 'title', 'filters' => ['search' => '', 'before' => 'Bridge: ']],
        'seo_description' => ['name' => 'excerpt', 'filters' => ['search' => '', 'before' => 'Bridge: ']],
        'seo_image' => $bind('featuredImage.url'),
    ])],
    ['type' => 'headline', 'props' => ['title_element' => 'h1'], 'source' => $src(['content' => $bind('title')])],
    ['type' => 'text', 'props' => new stdClass(), 'source' => $src(['content' => $bind('content')])],
    // Builder Breadcrumbs element: RDFa BreadcrumbList, a duplicate when the SEO plugin has one.
    ['type' => 'breadcrumbs', 'props' => new stdClass()],
];
$column = ['type' => 'column', 'props' => new stdClass(), 'children' => $elements];
$row = ['type' => 'row', 'children' => [$column]];
$section = ['type' => 'section', 'props' => new stdClass(), 'children' => [$row]];
$layout = ['type' => 'layout', 'children' => [$section], 'version' => '5.0.56'];

// YOOtheme keeps templates in the `yootheme` option (YOOtheme\Wordpress\Storage), key "templates".
$theme = json_decode(get_theme_mod('config') ?: '{}', true) ?: [];
unset($theme['templates']); // undo the first attempt, which used the wrong store
set_theme_mod('config', json_encode($theme));

$storage = json_decode(get_option('yootheme') ?: '{}', true) ?: [];
$storage['templates']['seobridge1'] = [
    'query' => [], 'type' => 'single-post', 'name' => 'SEO Bridge spike', 'layout' => $layout,
];
update_option('yootheme', json_encode($storage, JSON_UNESCAPED_SLASHES), false);
echo 'templates=' . implode(',', array_keys($storage['templates'])) . "\n";
