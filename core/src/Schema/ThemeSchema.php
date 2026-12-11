<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use SeoBridge\Core\Collector;

/**
 * YOOtheme's own structured data, which can duplicate the host's: the theme breadcrumbs print a
 * BreadcrumbList as JSON-LD, the builder Breadcrumbs element prints it as RDFa.
 */
final class ThemeSchema
{
    /** RDFa attributes YOOtheme puts on breadcrumbs markup; values never contain a quote. */
    private const RDFA_ATTRIBUTE = '#\s(?:vocab|typeof|property)="[^"]*"#i';

    /** RDFa-only <meta property=… content=…> tags inside body markup (e.g. ListItem position). */
    private const RDFA_META = '#<meta\b(?=[^>]*\sproperty=")[^>]*>\s*#i';

    /**
     * The theme's breadcrumb schema steps aside when the host graph already has a BreadcrumbList,
     * or when the page's "no structured data" switch is on.
     */
    public static function suppressBreadcrumbs(): bool
    {
        return Collector::get()?->noSchema === true || HostSchema::has('BreadcrumbList');
    }

    /**
     * Removes RDFa from a rendered template, keeping the visible markup. Only for templates whose
     * output is body markup (never the head, where og: tags also use `property`).
     */
    public static function stripRdfa(string $html): string
    {
        $html = (string) preg_replace(self::RDFA_META, '', $html);

        // Only inside tags: text that happens to contain `typeof="…"` stays.
        return (string) preg_replace_callback(
            '#<[a-z][^>]*>#i',
            static fn(array $tag): string => (string) preg_replace(self::RDFA_ATTRIBUTE, '', $tag[0]),
            $html,
        );
    }
}
