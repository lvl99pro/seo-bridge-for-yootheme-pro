<?php

// Sandbox fixture for the SEO Bridge spike: post 540 + a single-post template with the SEO element.
// Argument "no-schema" turns on the element's "remove structured data" switch; run without it to restore.
$noSchema = in_array('no-schema', $args ?? [], true);
// Featured image: attachment 526 (test-image-6.jpg), the one dev/run-wp-matrix.sh expects. Picking
// "the newest image" was flaky: 525 and 526 share the same post_date, so the order was a DB tie.
$featuredId = 526;
echo 'attachment=' . (wp_get_attachment_url($featuredId) ?: 'missing') . "\n";
if (wp_get_attachment_url($featuredId)) {
    set_post_thumbnail(540, $featuredId);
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
    // Schema element, type Event: name bound to the post title (dynamic), the rest static. The image
    // is a relative path, as YOOtheme image fields store it: the bridge must make it absolute.
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'Event',
        'event_start' => '2027-05-20 19:30',
        'event_end' => '2027-05-20 22:00',
        'event_location_name' => 'Teatro Guaira',
        'event_street' => 'Rua XV de Novembro, 971',
        'event_locality' => 'Curitiba',
        'event_country' => 'BR',
        'event_image' => 'wp-content/uploads/2026/12/test-image-5.jpg',
        'event_offer_url' => 'https://example.test/tickets',
        'event_offer_price' => '45,50',
        'event_offer_currency' => 'BRL',
        'event_offer_availability' => 'in_stock',
        'event_offer_valid_from' => '2027-03-01 10:00',
    ], 'source' => $src(['event_name' => $bind('title')])],
    // Schema element, type Product: static values; price with a comma decimal, relative image.
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'Product',
        'product_name' => 'Bridge test mug',
        'product_image' => 'wp-content/uploads/2026/12/test-image-5.jpg',
        'product_brand' => 'Clayworks',
        'product_sku' => 'MUG-350',
        'product_offer_price' => '39,90',
        'product_offer_currency' => 'BRL',
        'product_offer_availability' => 'in_stock',
        'product_offer_condition' => 'new',
    ]],
    // Schema element, type LocalBusiness (Bakery): hours in the typed format, geo with comma decimal.
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'LocalBusiness',
        'business_type' => 'Bakery',
        'business_name' => 'Bridge test bakery',
        'business_street' => 'Rua XV de Novembro, 100',
        'business_locality' => 'Curitiba',
        'business_country' => 'BR',
        'business_telephone' => '+55 41 3333-4444',
        'business_latitude' => '-25,428954',
        'business_longitude' => '-49.273251',
        'business_hours' => "Mo-Fr 07:00-19:00\nSa 07:00-12:00\nSu closed",
    ]],
    // Schema element, type Video: a YouTube link (thumbnail derived), duration typed as m:ss.
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'VideoObject',
        'video_name' => 'Bridge test video',
        'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        'video_upload_date' => '2026-11-02 10:00',
        'video_duration' => '3:33',
    ]],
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
