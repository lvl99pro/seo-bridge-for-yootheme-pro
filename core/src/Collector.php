<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/**
 * Holds the SEO data of the current request.
 *
 * The builder element pushes its resolved props here when it renders; CMS adapters read them.
 * Listeners let an adapter react at render time (Joomla writes the document head then).
 */
final class Collector
{
    private static ?PageSeoData $data = null;

    /** @var list<callable(PageSeoData): void> */
    private static array $listeners = [];

    /** @param array<string, mixed> $props */
    public static function collect(array $props): void
    {
        $data = PageSeoData::fromProps($props);

        // First element wins: a page has one set of head values.
        if (self::$data !== null || $data->isEmpty()) {
            return;
        }

        self::$data = $data;

        foreach (self::$listeners as $listener) {
            $listener($data);
        }
    }

    public static function get(): ?PageSeoData
    {
        return self::$data;
    }

    /** @param callable(PageSeoData): void $listener */
    public static function listen(callable $listener): void
    {
        self::$listeners[] = $listener;
    }
}
