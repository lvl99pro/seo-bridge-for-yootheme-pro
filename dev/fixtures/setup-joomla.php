<?php

// Sandbox fixture for the SEO Bridge spike (Joomla): article 1 + an article template with the SEO element.
// Argument "no-schema" turns on the element's "remove structured data" switch; run without it to restore.
$noSchema = in_array('no-schema', $argv, true);
require '/var/www/html/configuration.php';
$c = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p = $c->dbprefix;

// Article 1 has its own builder layout (templates never apply to it): restore its title, use a plain article.
$db->query("UPDATE {$p}content SET title = 'asdfadsfasdf' WHERE id = 1");

$images = json_encode(['image_intro' => 'images/joomla_black.png', 'image_intro_alt' => 'Joomla logo']);
$intro = '<p>Spike teaser: this <strong>intro text</strong> should become the meta description.</p>';
$exists = $db->query("SELECT id FROM {$p}content WHERE alias = 'seo-bridge-spike'")->fetch_row();
if (!$exists) {
    $now = gmdate('Y-m-d H:i:s');
    $stmt = $db->prepare("INSERT INTO {$p}content
        (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, publish_up,
         images, urls, attribs, metakey, metadesc, metadata, access, language, version)
        VALUES ('SEO Bridge spike article', 'seo-bridge-spike', ?, '', 1, 2, ?, 0, ?, ?, ?, '{}', '{}', '', '', '{}', 1, '*', 1)");
    $stmt->bind_param('sssss', $intro, $now, $now, $now, $images);
    $stmt->execute();
}
$articleId = $db->query("SELECT id FROM {$p}content WHERE alias = 'seo-bridge-spike'")->fetch_row()[0];
echo "article={$articleId}\n";

$src = fn(array $props) => ['query' => ['name' => 'article'], 'props' => $props];
$bind = fn(string $name) => ['name' => $name, 'filters' => ['search' => '']];
$elements = [
    ['type' => 'seo_bridge', 'props' => $noSchema ? ['seo_no_schema' => true] : new stdClass(), 'source' => $src([
        // "before" proves the head title comes from the bridge, not the host's own default.
        'seo_title' => ['name' => 'title', 'filters' => ['search' => '', 'before' => 'Bridge: ']],
        'seo_description' => $bind('teaser'),
        'seo_image' => $bind('images.image_intro'),
    ])],
    ['type' => 'headline', 'props' => ['title_element' => 'h1'], 'source' => $src(['content' => $bind('title')])],
    // Schema element, type Event: name bound to the article title (dynamic), the rest static; the
    // relative image path must come out absolute.
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'Event',
        'event_start' => '2027-05-20 19:30',
        'event_location_name' => 'Teatro Guaira',
        'event_locality' => 'Curitiba',
        'event_image' => 'images/headers/maple.jpg',
        'event_offer_url' => 'https://example.test/tickets',
        'event_offer_price' => '45,50',
        'event_offer_currency' => 'BRL',
        'event_offer_availability' => 'pre_order',
        'event_offer_valid_from' => '2027-03-01 10:00',
    ], 'source' => $src(['event_name' => $bind('title')])],
    // Schema element, type Product: static values; price with a comma decimal, relative image.
    ['type' => 'seo_schema', 'props' => [
        'schema_type' => 'Product',
        'product_name' => 'Bridge test mug',
        'product_image' => 'images/headers/maple.jpg',
        'product_gtin' => '0 12345-67890 5',
        'product_offer_price' => '39,90',
        'product_offer_currency' => 'eur',
        'product_offer_condition' => 'used',
        'product_offer_valid_until' => '2027-12-31',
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
    // Builder Breadcrumbs element: RDFa BreadcrumbList (Joomla core prints none, so it is kept).
    ['type' => 'breadcrumbs', 'props' => new stdClass()],
];
$layout = ['type' => 'layout', 'version' => '5.0.56', 'children' => [[
    'type' => 'section', 'props' => new stdClass(), 'children' => [[
        'type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => $elements]],
    ]],
]]];

$row = $db->query("SELECT custom_data FROM {$p}extensions WHERE element = 'yootheme' AND folder = 'system'")->fetch_row();
$data = json_decode($row[0] ?: '{}', true) ?: [];
$data['templates']['seobridge1'] = ['query' => [], 'type' => 'com_content.article', 'name' => 'SEO Bridge spike', 'layout' => $layout];
$json = json_encode($data, JSON_UNESCAPED_SLASHES);
$stmt = $db->prepare("UPDATE {$p}extensions SET custom_data = ? WHERE element = 'yootheme' AND folder = 'system'");
$stmt->bind_param('s', $json);
$stmt->execute();
echo 'templates=' . implode(',', array_keys($data['templates'])) . "\n";
