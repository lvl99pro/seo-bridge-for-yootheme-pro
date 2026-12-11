<?php

declare(strict_types=1);

/**
 * Invisible element: describes the page's main entity as schema.org structured data, merged into
 * the SEO plugin's JSON-LD graph. Opt-in, backed by real fields: when a field Google requires is
 * empty (name, start date, location), nothing is output. Fields accept dynamic content.
 */
$text = static fn(string $label, string $description = '') => [
    'label' => $label,
    'description' => $description,
    'source' => true,
];

return [
    'name' => 'seo_schema',
    'title' => 'Schema',
    'group' => 'system',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    // Without defaults the selects show empty and the choice is not stored (seen in the builder UI).
    // Same values the core assumes when a prop is missing.
    'defaults' => [
        'schema_type' => 'Event',
        'event_status' => 'scheduled',
        'event_attendance' => 'offline',
        'event_offer_availability' => '',
    ],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
        'content' => __DIR__ . '/templates/content.php',
    ],
    'fields' => [
        'schema_type' => [
            'label' => 'Type',
            'type' => 'select',
            'options' => ['Event' => 'Event'],
            'description' => 'More types will follow. Required fields are marked; with one empty, no structured data is output.',
        ],
        'event_name' => $text('Name (required)'),
        'event_start' => $text('Start date (required)', 'YYYY-MM-DD, optionally with time (YYYY-MM-DD HH:MM) and offset. Without an offset the site time zone applies.'),
        'event_end' => $text('End date'),
        'event_description' => ['label' => 'Description', 'type' => 'textarea', 'attrs' => ['rows' => 3], 'source' => true],
        'event_image' => ['label' => 'Image', 'type' => 'image', 'source' => true],
        'event_status' => [
            'label' => 'Status',
            'type' => 'select',
            'options' => [
                'Scheduled' => 'scheduled',
                'Cancelled' => 'cancelled',
                'Postponed' => 'postponed',
                'Rescheduled' => 'rescheduled',
                'Moved online' => 'moved_online',
            ],
        ],
        'event_attendance' => [
            'label' => 'Attendance',
            'type' => 'select',
            'options' => ['In person' => 'offline', 'Online' => 'online', 'Both' => 'mixed'],
            'description' => 'In person needs a street or a city; online needs the online URL; both need both.',
        ],
        'event_location_name' => $text('Venue name'),
        'event_street' => $text('Street address'),
        'event_locality' => $text('City'),
        'event_postal_code' => $text('Postal code'),
        'event_region' => $text('Region'),
        'event_country' => $text('Country', 'Two-letter code, e.g. BR.'),
        'event_online_url' => $text('Online URL'),
        'event_offer_url' => $text('Tickets URL'),
        'event_offer_price' => $text('Price'),
        'event_offer_currency' => $text('Currency', 'Three-letter code, e.g. BRL.'),
        'event_offer_availability' => [
            'label' => 'Availability',
            'type' => 'select',
            'options' => [
                'Not specified' => '',
                'In stock' => 'in_stock',
                'Limited' => 'limited',
                'Pre-order' => 'pre_order',
                'Sold out' => 'sold_out',
            ],
        ],
        'event_offer_valid_from' => $text('On sale from', 'YYYY-MM-DD, optionally with time, when tickets go on sale.'),
        'event_organizer' => $text('Organizer'),
        'event_performer' => $text('Performer'),
        'name' => '${builder.name}',
        'source' => '${builder.source}',
        'status' => '${builder.status}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                ['title' => 'Content', 'fields' => ['schema_type', 'event_name', 'event_start', 'event_end', 'event_description', 'event_image', 'event_status', 'event_attendance']],
                ['title' => 'Location', 'fields' => ['event_location_name', 'event_street', 'event_locality', 'event_postal_code', 'event_region', 'event_country', 'event_online_url']],
                ['title' => 'Tickets', 'fields' => ['event_offer_url', 'event_offer_price', 'event_offer_currency', 'event_offer_availability', 'event_offer_valid_from', 'event_organizer', 'event_performer']],
                '${builder.advanced}',
            ],
        ],
    ],
];
