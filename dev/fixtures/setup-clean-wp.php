<?php

// Clean-install fixture (dev/clean-install.sh): one post and a single-post template holding the
// SEO element and two Schema elements (Event, Product). Nothing here depends on sandbox ids.
$id = (int) (get_page_by_path('seo-bridge-clean', OBJECT, 'post')?->ID ?? 0);
if ($id === 0) {
    $id = wp_insert_post([
        'post_title' => 'SEO Bridge clean post',
        'post_name' => 'seo-bridge-clean',
        'post_status' => 'publish',
        'post_excerpt' => 'Clean install excerpt.',
        'post_content' => '<p>Clean install body.</p>',
    ]);
}
echo "post={$id}\n";

$src = fn(array $props) => ['query' => ['name' => 'posts.singlePost'], 'props' => $props];
$bind = fn(string $name, string $before = '') => ['name' => $name, 'filters' => ['search' => '', 'before' => $before]];
$elements = [
    ['type' => 'seo_bridge', 'props' => new stdClass(), 'source' => $src([
        'seo_title' => $bind('title', 'Bridge: '),
        'seo_description' => $bind('excerpt', 'Bridge: '),
    ])],
    ['type' => 'headline', 'props' => ['title_element' => 'h1'], 'source' => $src(['content' => $bind('title')])],
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'Event',
        'event_start' => '2027-05-20 19:30',
        'event_location_name' => 'City Hall',
        'event_locality' => 'Curitiba',
    ], 'source' => $src(['event_name' => $bind('title')])],
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'Product',
        'product_name' => 'Clean install mug',
        'product_offer_price' => '39,90',
        'product_offer_currency' => 'BRL',
    ]],
];
$layout = ['type' => 'layout', 'version' => '5.0.56', 'children' => [[
    'type' => 'section', 'props' => new stdClass(), 'children' => [[
        'type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => $elements]],
    ]],
]]];

$storage = json_decode(get_option('yootheme') ?: '{}', true) ?: [];
$storage['templates']['seobridge-clean'] = ['query' => [], 'type' => 'single-post', 'name' => 'SEO Bridge clean', 'layout' => $layout];
update_option('yootheme', json_encode($storage, JSON_UNESCAPED_SLASHES), false);
echo 'url=' . get_permalink($id) . "\n";
