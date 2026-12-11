<?php

// Turns the theme's site breadcrumbs (Customizer > Layout > Site > Breadcrumbs) on or off, for
// pages without a builder layout. They print a BreadcrumbList as JSON-LD.
// The theme settings live in the theme mod "config" (a JSON string), not in the "yootheme" option.
// Only site.breadcrumbs is touched; "off" removes the key (theme default) and an emptied "site".
// Usage: wp eval-file theme-breadcrumbs.php on|off
$config = json_decode((string) get_theme_mod('config', '{}'), true) ?: [];
if (($args[0] ?? '') === 'on') {
    $config['site']['breadcrumbs'] = true;
} else {
    unset($config['site']['breadcrumbs']);
    if (isset($config['site']) && $config['site'] === []) {
        unset($config['site']);
    }
}
set_theme_mod('config', json_encode($config, JSON_UNESCAPED_SLASHES));
echo 'site.breadcrumbs=' . json_encode($config['site']['breadcrumbs'] ?? null) . "\n";
