<?php

declare(strict_types=1);

/**
 * YOOtheme module: registers the invisible "SEO" and "Schema" builder elements, and lets the theme's own
 * breadcrumb schema step aside when the host already describes the breadcrumbs (or the page's
 * "no structured data" switch is on). Loaded by the WordPress and Joomla adapters through
 * YOOtheme\app()->load().
 */

use SeoBridge\Core\Schema\ThemeSchema;
use YOOtheme\Builder;
use YOOtheme\Metadata;
use YOOtheme\View;

use function YOOtheme\app;

return [
    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addType('seo_bridge', __DIR__ . '/elements/seo_bridge/element.php');
            $builder->addType('seo_schema', __DIR__ . '/elements/seo_schema/element.php');
        },

        View::class => function (View $view): void {
            // Theme breadcrumbs (site setting, WP widget, Joomla breadcrumbs module): the visible
            // trail stays; its JSON-LD, queued in Metadata and printed later, is dropped.
            $view->addLoader(static function (string $name, array $params, callable $next): mixed {
                $html = $next($name, $params);

                if (ThemeSchema::suppressBreadcrumbs()) {
                    app(Metadata::class)->del('script:schemaorg-breadcrumb');
                }

                return $html;
            }, '~theme/templates/breadcrumbs');

            // Builder Breadcrumbs element: same trail, as RDFa attributes in its markup.
            $view->addLoader(static function (string $name, array $params, callable $next): mixed {
                $html = $next($name, $params);

                return is_string($html) && ThemeSchema::suppressBreadcrumbs() ? ThemeSchema::stripRdfa($html) : $html;
            }, '*/elements/breadcrumbs/templates/template*');
        },
    ],
];
