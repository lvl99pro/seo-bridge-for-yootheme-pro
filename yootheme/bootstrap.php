<?php

declare(strict_types=1);

/**
 * YOOtheme module: registers the invisible "SEO" builder element.
 * Loaded by the WordPress and Joomla adapters through YOOtheme\app()->load().
 */

use YOOtheme\Builder;

return [
    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addType('seo_bridge', __DIR__ . '/elements/seo_bridge/element.php');
        },
    ],
];
