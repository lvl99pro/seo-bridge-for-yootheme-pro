<?php

declare(strict_types=1);

/**
 * Invisible element: its fields accept dynamic content, so a template can map
 * CMS fields (title, teaser, featured image, custom fields) to the page head.
 * It renders no markup; it only hands its resolved props to the collector.
 */
return [
    'name' => 'seo_bridge',
    'title' => 'SEO',
    'group' => 'system',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
        'content' => __DIR__ . '/templates/content.php',
    ],
    'fields' => [
        'seo_title' => [
            'label' => 'Title',
            'description' => 'Page title for search engines and social previews.',
            'source' => true,
        ],
        'seo_description' => [
            'label' => 'Description',
            'type' => 'textarea',
            'attrs' => ['rows' => 3],
            'description' => 'Meta description. HTML is stripped; long text is cut at 300 characters.',
            'source' => true,
        ],
        'seo_image' => [
            'label' => 'Social image',
            'type' => 'image',
            'description' => 'Image for Open Graph and Twitter cards.',
            'source' => true,
        ],
        'seo_no_schema' => [
            'label' => 'Structured data',
            'type' => 'checkbox',
            'text' => 'Remove all structured data (JSON-LD) from this page',
            'description' => 'Also removes the SEO plugin\'s schema. Use it when another tool outputs the schema, or the page must have none.',
        ],
        'name' => '${builder.name}',
        'source' => '${builder.source}',
        'status' => '${builder.status}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                ['title' => 'Content', 'fields' => ['seo_title', 'seo_description', 'seo_image', 'seo_no_schema']],
                '${builder.advanced}',
            ],
        ],
    ],
];
