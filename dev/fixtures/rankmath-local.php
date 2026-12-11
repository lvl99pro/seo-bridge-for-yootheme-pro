<?php

/**
 * Rank Math Local SEO switch for the live dedup check (run with `wp eval-file`).
 *
 *   on <name> <business type>  company knowledge graph with that name and local business type
 *   off                        restore the settings saved by the first "on"
 *
 * The original settings are kept in the option below until "off", so an interrupted run can
 * still be restored.
 */

$backupKey = 'seo_bridge_rankmath_local_backup';
$mode = $args[0] ?? '';

if ($mode === 'on') {
    if (get_option($backupKey) === false) {
        update_option($backupKey, [
            'titles' => get_option('rank-math-options-titles'),
            'modules' => get_option('rank_math_modules'),
        ], false);
    }

    $titles = (array) get_option('rank-math-options-titles', []);
    $titles['knowledgegraph_type'] = 'company';
    $titles['knowledgegraph_name'] = (string) ($args[1] ?? '');
    $titles['local_business_type'] = (string) ($args[2] ?? 'LocalBusiness');
    update_option('rank-math-options-titles', $titles);

    $modules = (array) get_option('rank_math_modules', []);
    if (!in_array('local-seo', $modules, true)) {
        $modules[] = 'local-seo';
        update_option('rank_math_modules', array_values($modules));
    }

    echo "rankmath_local=on type={$titles['local_business_type']}\n";
} elseif ($mode === 'off') {
    $backup = get_option($backupKey);
    if (is_array($backup)) {
        foreach (['titles' => 'rank-math-options-titles', 'modules' => 'rank_math_modules'] as $key => $option) {
            $backup[$key] === false ? delete_option($option) : update_option($option, $backup[$key]);
        }
        delete_option($backupKey);
    }
    echo "rankmath_local=off restored=" . (is_array($backup) ? 'yes' : 'nothing') . "\n";
} else {
    fwrite(STDERR, "usage: rankmath-local.php on <name> <type> | off\n");
    exit(1);
}
