<?php

/**
 * Plugin Name:       SEO Bridge for YOOtheme Pro
 * Description:       Feeds your SEO plugin with values from YOOtheme Pro layouts and dynamic templates, and adds typed structured data (Event, Product, Local business, Video).
 * Version:           0.4.0
 * Author:            Lucas C.S.
 * Author URI:        https://github.com/lucascouts
 * Requires at least: 6.4
 * Requires PHP:      8.3
 * License:           MIT
 * License URI:       https://opensource.org/license/mit
 * Text Domain:       seo-bridge-for-yootheme-pro
 */

declare(strict_types=1);

defined('ABSPATH') || exit;

spl_autoload_register(static function (string $class): void {
    $map = ['SeoBridge\\Core\\' => __DIR__ . '/core/src/', 'SeoBridge\\WordPress\\' => __DIR__ . '/src/'];

    foreach ($map as $prefix => $dir) {
        if (str_starts_with($class, $prefix)) {
            $file = $dir . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});

SeoBridge\WordPress\Plugin::boot(__DIR__);
