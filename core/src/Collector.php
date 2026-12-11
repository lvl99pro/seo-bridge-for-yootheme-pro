<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/**
 * Holds the SEO data of the current request.
 *
 * The builder element pushes its resolved props here when it renders; CMS adapters read them
 * when the head is built (WordPress: before wp_head; Joomla: onBeforeCompileHead).
 */
final class Collector
{
    private static ?PageSeoData $data = null;

    /** @param array<string, mixed> $props */
    public static function collect(array $props): void
    {
        $data = PageSeoData::fromProps($props);

        // First element wins: a page has one set of head values.
        if (self::$data !== null || $data->isEmpty()) {
            return;
        }

        self::$data = $data;
    }

    public static function get(): ?PageSeoData
    {
        return self::$data;
    }

    /**
     * Forgets the collected values. A web request starts empty anyway; this is for tests and
     * long-running processes that render several pages (e.g. the static exporter).
     */
    public static function reset(): void
    {
        self::$data = null;
    }
}
