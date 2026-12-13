<?php

// Sandbox fixture: a category archive template and a static front page, each with the SEO element.
// Run with `wp eval-file`. Arguments:
//   archive on|own|off  category template with the element (own: plus a description typed in
//                       The SEO Framework for "Uncategorized"); off removes both
//   front on|own|off    static front page = "seo-bridge-page" (own layout with the element; own:
//                       plus a home page description typed in TSF); off restores the posts page
// The sandbox shows the latest posts on its front page: "front off" puts that back.
[$what, $mode] = array_pad($args ?? [], 2, 'off');

$tsfOptions = get_option('autodescription-site-settings');
$tsfOptions = is_array($tsfOptions) ? $tsfOptions : [];
$term = get_term_by('slug', 'uncategorized', 'category');

if ($what === 'archive') {
    $storage = json_decode(get_option('yootheme') ?: '{}', true) ?: [];
    unset($storage['templates']['seobridge-category']);

    if ($mode !== 'off') {
        $element = ['type' => 'seo_bridge', 'props' => [
            // Archives keep the SEO plugin's title (term variables): this one must not show.
            'seo_title' => 'Bridge archive title',
            'seo_description' => 'Archive description typed in the builder element.',
            'seo_image' => 'wp-content/uploads/2026/12/test-image-5.jpg',
        ]];
        $layout = ['type' => 'layout', 'version' => '5.0.56', 'children' => [['type' => 'section', 'props' => new stdClass(),
            'children' => [['type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [$element]]]]]]]];
        $storage['templates']['seobridge-category'] = [
            'query' => [], 'type' => 'taxonomy-category', 'name' => 'SEO Bridge category', 'layout' => $layout,
        ];
    }

    update_option('yootheme', json_encode($storage, JSON_UNESCAPED_SLASHES), false);

    if ($term instanceof WP_Term) {
        $mode === 'own'
            ? update_term_meta($term->term_id, 'autodescription-term-settings', ['description' => 'Term description written by hand.'])
            : delete_term_meta($term->term_id, 'autodescription-term-settings');
    }
} elseif ($what === 'front') {
    $page = get_page_by_path('seo-bridge-page');

    if ($mode !== 'off' && $page instanceof WP_Post) {
        update_option('show_on_front', 'page');
        update_option('page_on_front', $page->ID);
    } else {
        update_option('show_on_front', 'posts');
        update_option('page_on_front', 0);
    }

    if ($mode === 'own') {
        $tsfOptions['homepage_description'] = 'Home description written by hand.';
    } else {
        unset($tsfOptions['homepage_description']);
    }

    update_option('autodescription-site-settings', $tsfOptions);
}

echo "fixture={$what} mode={$mode}\n";
