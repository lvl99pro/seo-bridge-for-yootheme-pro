<?php

// Proof fixture: bind seo_image to a static image that is NOT the featured one, so the head
// shows whether og:image comes from the bridge or from the SEO plugin. setup-wp.php restores it.
// Pinned by file name: other sessions upload images to the shared library, so "the first other
// image" changes under the matrix (it expects test-image-5.jpg).
$pinned = get_posts(['post_type' => 'attachment', 'post_mime_type' => 'image', 'numberposts' => 1,
    'meta_query' => [['key' => '_wp_attached_file', 'value' => '/test-image-5.jpg', 'compare' => 'LIKE']]]);
$other = $pinned;
if ($other === []) {
    fwrite(STDERR, "test-image-5.jpg not in the media library\n");
    exit(1);
}
$url = wp_get_attachment_url($other[0]->ID);
$opt = json_decode(get_option('yootheme'), true);
$walk = function (&$node) use (&$walk, $url) {
    if (is_array($node) && ($node['type'] ?? '') === 'seo_bridge') {
        unset($node['source']['props']['seo_image']);
        $node['props'] = (array) $node['props'] + ['seo_image' => $url];
    }
    if (isset($node['children'])) {
        foreach ($node['children'] as &$c) {
            $walk($c);
        }
    }
};
$walk($opt['templates']['seobridge1']['layout']);
update_option('yootheme', json_encode($opt, JSON_UNESCAPED_SLASHES), false);
echo "static_image={$url}\n";
