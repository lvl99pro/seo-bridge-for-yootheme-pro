<?php
// Proof fixture: bind seo_image to a static image that is NOT the featured one, so the head
// shows whether og:image comes from the bridge or from the SEO plugin. setup-wp.php restores it.
$other = get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1, 'exclude' => [526]]);
$url = wp_get_attachment_url($other[0]->ID);
$opt = json_decode(get_option('yootheme'), true);
$walk = function (&$node) use (&$walk, $url) {
    if (is_array($node) && ($node['type'] ?? '') === 'seo_bridge') {
        unset($node['source']['props']['seo_image']);
        $node['props'] = (array) $node['props'] + ['seo_image' => $url];
    }
    if (isset($node['children'])) { foreach ($node['children'] as &$c) { $walk($c); } }
};
$walk($opt['templates']['seobridge1']['layout']);
update_option('yootheme', json_encode($opt, JSON_UNESCAPED_SLASHES), false);
echo "static_image={$url}\n";
