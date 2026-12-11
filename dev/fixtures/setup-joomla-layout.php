<?php

// Article with its OWN builder layout (no template applies): the SEO element sits in the article's
// layout, with static description/image typed in the element and a dynamic title. Idempotent.
// Run inside the Joomla container: php /fx/setup-joomla-layout.php
require '/var/www/html/configuration.php';
$c = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p = $c->dbprefix;

$src = fn(array $props) => ['query' => ['name' => 'article'], 'props' => $props];
$elements = [
    ['type' => 'seo_bridge', 'props' => [
        'seo_description' => 'Static article description typed in the builder element.',
        'seo_image' => 'images/headers/maple.jpg',
    ], 'source' => $src([
        // "before" proves the head title comes from the bridge.
        'seo_title' => ['name' => 'title', 'filters' => ['search' => '', 'before' => 'Layout: ']],
    ])],
    ['type' => 'headline', 'props' => ['title_element' => 'h1'], 'source' => $src(['content' => ['name' => 'title', 'filters' => ['search' => '']]])],
];
$layout = ['type' => 'layout', 'version' => '5.0.56', 'children' => [[
    'type' => 'section', 'props' => new stdClass(), 'children' => [[
        'type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => $elements]],
    ]],
]]];

// Same storage format as YOOtheme's PageController: the layout JSON in a comment in `fulltext`.
$fulltext = '<!-- ' . json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->';
$intro = '<p>Layout article intro.</p>';

$exists = $db->query("SELECT id FROM {$p}content WHERE alias = 'seo-bridge-layout'")->fetch_row();
if ($exists) {
    $stmt = $db->prepare("UPDATE {$p}content SET introtext = ?, `fulltext` = ?, images = '{}' WHERE id = ?");
    $stmt->bind_param('ssi', $intro, $fulltext, $exists[0]);
} else {
    $now = gmdate('Y-m-d H:i:s');
    $stmt = $db->prepare("INSERT INTO {$p}content
        (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, publish_up,
         images, urls, attribs, metakey, metadesc, metadata, access, language, version)
        VALUES ('SEO Bridge layout article', 'seo-bridge-layout', ?, ?, 1, 2, ?, 0, ?, ?, '{}', '{}', '{}', '', '', '{}', 1, '*', 1)");
    $stmt->bind_param('sssss', $intro, $fulltext, $now, $now, $now);
}
$stmt->execute();

$id = $db->query("SELECT id FROM {$p}content WHERE alias = 'seo-bridge-layout'")->fetch_row()[0];
echo "article={$id} url=http://127.0.0.1:8090/index.php?option=com_content&view=article&id={$id}&catid=2\n";
