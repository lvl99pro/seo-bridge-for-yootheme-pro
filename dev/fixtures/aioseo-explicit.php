<?php

/**
 * Values a user would type for post 540 in AIOSEO's post editor (run with `wp eval-file`).
 * AIOSEO keeps them in its own table, not in post meta.
 *
 *   on <image url>   custom title, description and Facebook image (Twitter reuses it)
 *   off              clears those columns again (the row itself is AIOSEO's: it stays)
 */

global $wpdb;

$table = $wpdb->prefix . 'aioseo_posts';
$postId = 540;
$mode = $args[0] ?? '';

if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) !== $table) {
    echo $mode === 'off' ? "aioseo_explicit=off table=absent\n" : '';
    if ($mode !== 'off') {
        fwrite(STDERR, "aioseo_posts table missing: activate AIOSEO first\n");
        exit(1);
    }
    return;
}

$values = $mode === 'on' ? [
    'title' => 'Custom title #separator_sa #site_title',
    'description' => 'Description written by hand.',
    'og_image_type' => 'custom_image',
    'og_image_custom_url' => (string) ($args[1] ?? ''),
    'twitter_use_og' => 1,
] : [
    'title' => null,
    'description' => null,
    'og_image_type' => 'default',
    'og_image_custom_url' => null,
    'twitter_use_og' => 1,
];

if (!in_array($mode, ['on', 'off'], true)) {
    fwrite(STDERR, "usage: aioseo-explicit.php on <image url> | off\n");
    exit(1);
}

$exists = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE post_id = %d", $postId));

if ($exists > 0) {
    $wpdb->update($table, $values, ['post_id' => $postId]);
} elseif ($mode === 'on') {
    $now = current_time('mysql', true);
    $wpdb->insert($table, $values + ['post_id' => $postId, 'created' => $now, 'updated' => $now]);
}

echo "aioseo_explicit={$mode} rows=" . max($exists, $mode === 'on' ? 1 : 0) . "\n";
