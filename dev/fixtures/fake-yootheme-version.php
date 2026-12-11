<?php

/**
 * Dev-only mu-plugin: makes YOOtheme Pro report an old version, but only for requests that carry
 * the header "X-Seo-Bridge-Fake-Yootheme: <version>", so other users of the shared sandbox are
 * unaffected. Proves the bridge refuses to run below ThemeVersion::MINIMUM. Never shipped.
 */

declare(strict_types=1);

add_action('after_setup_theme', static function (): void {
    $fake = $_SERVER['HTTP_X_SEO_BRIDGE_FAKE_YOOTHEME'] ?? '';

    if (!is_string($fake) || preg_match('/^\d+\.\d+\.\d+$/', $fake) !== 1 || !function_exists('YOOtheme\app')) {
        return;
    }

    YOOtheme\app(YOOtheme\Config::class)->set('theme.version', $fake);
}, 19); // the bridge reads the version at priority 20
