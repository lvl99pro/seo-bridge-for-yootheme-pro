<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/**
 * Minimum YOOtheme Pro version the bridge runs on.
 *
 * YOOtheme Pro 5.0.0–5.0.52 have an unauthenticated remote code execution in the image handler
 * (CVE-2026-102785, CVSS 10). The bridge turns builder image paths into public URLs through
 * YOOtheme's URL resolver, so on those versions it stays off and asks for an update instead.
 * An unknown or malformed version fails closed.
 */
final class ThemeVersion
{
    public const MINIMUM = '5.0.53';

    public static function supported(mixed $version): bool
    {
        if (!is_string($version) || preg_match('/^\d+\.\d+\.\d+(?:[.-][0-9A-Za-z.-]+)?$/', $version) !== 1) {
            return false;
        }

        // A pre-release of the minimum itself (5.0.53-beta) predates the fix.
        return version_compare($version, self::MINIMUM, '>=');
    }

    /**
     * Version from an extension manifest (Joomla templateDetails.xml). The Joomla theme config holds
     * no version until YOOtheme initialises the theme, after the bridge has to boot.
     */
    public static function fromManifest(string|false $xml): ?string
    {
        if ($xml === false || preg_match('#<extension\b[^>]*>.*?<version>\s*([^<\s]+)\s*</version>#s', $xml, $m) !== 1) {
            return null;
        }

        return $m[1];
    }

    /** Structured WARN line for the log; the version is the theme's, never user input. */
    public static function logLine(mixed $version): string
    {
        $found = is_string($version) && preg_match('/^[0-9A-Za-z.-]{1,32}$/', $version) === 1 ? $version : 'unknown';

        return sprintf('event=seo_bridge.unsupported_yootheme level=WARN version=%s minimum=%s', $found, self::MINIMUM);
    }
}
