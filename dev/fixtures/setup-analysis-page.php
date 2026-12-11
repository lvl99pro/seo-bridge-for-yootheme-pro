<?php

// Page "seo-bridge-analysis": its own builder layout, saved the way YOOtheme's PageController::savePage
// does (post_content = layout rendered in the "content" context, <!--more-->, layout JSON). Holds
// static elements (heading, text with the keyphrase, image with alt) and one dynamic headline bound
// to the page title, to see what the editors' SEO analysis receives. Focus keyphrase: "maple syrup".
$layout = ['type' => 'layout', 'version' => '5.0.56', 'children' => [[
    'type' => 'section', 'props' => new stdClass(), 'children' => [[
        'type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [
            ['type' => 'headline', 'props' => ['content' => 'Why maple syrup matters', 'title_element' => 'h2']],
            ['type' => 'text', 'props' => ['content' => '<p>Maple syrup is made from the sap of maple trees. This paragraph exists only in the builder layout.</p>']],
            ['type' => 'image', 'props' => ['image' => 'wp-content/uploads/2026/12/test-image-5.jpg', 'image_alt' => 'Bottle of maple syrup']],
            ['type' => 'headline', 'props' => ['title_element' => 'h3'], 'source' => [
                'query' => ['name' => 'pages.singlePage'], 'props' => ['content' => ['name' => 'title']],
            ]],
        ]]],
    ]],
]]];
$json = json_encode($layout);
$builder = \YOOtheme\app(\YOOtheme\Builder::class);
$fulltext = json_encode($builder->withParams(['context' => 'save'])->load($json), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
$introtext = $builder->withParams(['context' => 'content'])->render($json);

$existing = get_page_by_path('seo-bridge-analysis');
$id = wp_insert_post([
    'ID' => $existing ? $existing->ID : 0,
    'post_type' => 'page',
    'post_status' => 'publish',
    'post_title' => 'Analysis fixture',
    'post_name' => 'seo-bridge-analysis',
    'post_content' => wp_slash("{$introtext}\n<!--more-->\n<!-- {$fulltext} -->"),
]);
update_post_meta($id, '_yoast_wpseo_focuskw', 'maple syrup');
update_post_meta($id, 'rank_math_focus_keyword', 'maple syrup');
echo "page={$id}\nintro=" . preg_replace('/\s+/', ' ', (string) $introtext) . "\n";
