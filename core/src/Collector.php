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

    /** @var list<array<string, mixed>> props of every "Schema" element on the page, in render order */
    private static array $schema = [];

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
     * A "Schema" element's resolved props. Unlike head values, every element counts: a page may
     * describe several entities. Turning props into nodes needs the page URL and the site's time
     * zone, so the CMS adapter does it (see Schema\EventSchema).
     *
     * @param array<string, mixed> $props
     */
    public static function collectSchema(array $props): void
    {
        self::$schema[] = $props;
    }

    /** @return list<array<string, mixed>> */
    public static function schema(): array
    {
        return self::$schema;
    }

    /**
     * Forgets the collected values. A web request starts empty anyway; this is for tests and
     * long-running processes that render several pages (e.g. the static exporter).
     */
    public static function reset(): void
    {
        self::$data = null;
        self::$schema = [];
    }
}
