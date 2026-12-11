<?php

// Page with its OWN builder layout (no template): the SEO element sits in the page's layout.
// The page has no featured image and no image in its content, so the SEO plugin finds no image of
// its own: the bridge image must be added, not swapped. Run with `wp eval-file`; idempotent.

$slug = 'seo-bridge-page';
// Pinned by file name: other sessions upload images to the shared library, so "the first other
// image" changes under the matrix (it expects test-image-5.jpg).
$pinned = get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1,
    'meta_query' => [['key' => '_wp_attached_file', 'value' => '/test-image-5.jpg', 'compare' => 'LIKE']]]);
$image = $pinned;
if ($image === []) {
    fwrite(STDERR, "test-image-5.jpg not in the media library\n");
    exit(1);
}
$imagePath = ltrim((string) wp_make_link_relative(wp_get_attachment_url($image[0]->ID)), '/');

$src = fn(array $props) => ['query' => ['name' => 'pages.singlePage'], 'props' => $props];

$elements = [
    ['type' => 'seo_bridge', 'props' => [
        // Static values typed in the element, mixed with a dynamic title.
        'seo_description' => 'Static page description typed in the builder element.',
        'seo_image' => $imagePath,
    ], 'source' => $src([
        // "before" proves the head title comes from the bridge.
        'seo_title' => ['name' => 'title', 'filters' => ['search' => '', 'before' => 'Page: ']],
    ])],
    ['type' => 'headline', 'props' => ['title_element' => 'h1'], 'source' => $src(['content' => ['name' => 'title', 'filters' => ['search' => '']]])],
];
$column = ['type' => 'column', 'props' => new stdClass(), 'children' => $elements];
$row = ['type' => 'row', 'children' => [$column]];
$section = ['type' => 'section', 'props' => new stdClass(), 'children' => [$row]];
$layout = ['type' => 'layout', 'children' => [$section], 'version' => '5.0.56'];

// Same storage format as YOOtheme's PageController: intro text, <!--more-->, layout JSON in a comment.
$json = json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$content = wp_slash("Bridge page fixture.\n<!--more-->\n<!-- {$json} -->");

$existing = get_page_by_path($slug);
$postarr = [
    'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $slug,
    'post_title' => 'Bridge page fixture', 'post_content' => $content, 'post_excerpt' => '',
];
$id = $existing ? wp_update_post(['ID' => $existing->ID] + $postarr) : wp_insert_post($postarr);
delete_post_thumbnail($id);

echo "page={$id} url=" . get_permalink($id) . " image={$imagePath}\n";
