<?php

declare(strict_types=1);

/**
 * Invisible element: describes the page's main entity as schema.org structured data, merged into
 * the SEO plugin's JSON-LD graph. Opt-in, backed by real fields: when a field Google requires is
 * empty, nothing is output. Fields accept dynamic content.
 */
$text = static fn(string $label, string $description = '') => [
    'label' => $label,
    'description' => $description,
    'source' => true,
];

// YOOtheme's calendar field (a browser date-time picker). It stores ISO 8601 in UTC, converted
// from the site time zone; a dynamic date (custom field) can be mapped instead.
$date = static fn(string $label, string $description = '') => ['type' => 'datetime'] + $text($label, $description);

$availability = [
    'Not specified' => '',
    'In stock' => 'in_stock',
    'Limited' => 'limited',
    'Pre-order' => 'pre_order',
    'Sold out' => 'sold_out',
];

$event = [
    'event_name' => $text('Name (required)'),
    'event_start' => $date('Start date (required)', 'Pick a date and time, or map a dynamic date (YYYY-MM-DD, optionally HH:MM). Times without an offset use the site time zone.'),
    'event_end' => $date('End date'),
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
    'event_offer_url' => $text('Tickets URL', 'Without it, no ticket offer is output.'),
    'event_offer_price' => $text('Price'),
    'event_offer_currency' => $text('Currency', 'Three-letter code, e.g. BRL.'),
    'event_offer_availability' => ['label' => 'Availability', 'type' => 'select', 'options' => $availability],
    'event_offer_valid_from' => $date('On sale from', 'When tickets go on sale.'),
    'event_organizer' => $text('Organizer'),
    'event_performer' => $text('Performer'),
];

$product = [
    'product_name' => $text('Name (required)'),
    'product_description' => ['label' => 'Description', 'type' => 'textarea', 'attrs' => ['rows' => 3], 'source' => true],
    'product_image' => ['label' => 'Image', 'type' => 'image', 'source' => true, 'description' => 'Recommended: Google merchant listings need an image.'],
    'product_brand' => $text('Brand'),
    'product_sku' => $text('SKU', 'No spaces.'),
    'product_gtin' => $text('GTIN', 'EAN/UPC barcode: 8, 12, 13 or 14 digits.'),
    'product_offer_price' => $text('Price (required)', 'A number, e.g. 39.90. No currency symbol.'),
    'product_offer_currency' => $text('Currency (required)', 'Three-letter code, e.g. BRL.'),
    'product_offer_availability' => [
        'label' => 'Availability',
        'type' => 'select',
        'options' => $availability + ['Out of stock' => 'out_of_stock', 'Back order' => 'back_order', 'Discontinued' => 'discontinued'],
    ],
    'product_offer_condition' => [
        'label' => 'Condition',
        'type' => 'select',
        'options' => ['Not specified' => '', 'New' => 'new', 'Used' => 'used', 'Refurbished' => 'refurbished'],
    ],
    'product_offer_valid_until' => $date('Price valid until', 'Only the date is used. A date in the past can hide the result.'),
    'product_offer_url' => $text('Buy URL', 'Defaults to this page.'),
];

$subtypes = [];

foreach (\SeoBridge\Core\Schema\LocalBusinessSchema::TYPES as $subtype) {
    // "CafeOrCoffeeShop" → "Cafe or coffee shop"
    $subtypes[ucfirst(strtolower((string) preg_replace('/(?<!^)([A-Z])/', ' $1', $subtype)))] = $subtype;
}

$business = [
    'business_type' => ['label' => 'Business type', 'type' => 'select', 'options' => $subtypes, 'description' => 'The most specific type that fits.'],
    'business_name' => $text('Name (required)'),
    'business_description' => ['label' => 'Description', 'type' => 'textarea', 'attrs' => ['rows' => 3], 'source' => true],
    'business_image' => ['label' => 'Image', 'type' => 'image', 'source' => true],
    'business_url' => $text('URL', 'This location\'s page. Defaults to this page.'),
    'business_telephone' => $text('Telephone', 'With country and area code, e.g. +55 41 3333-4444.'),
    'business_price_range' => $text('Price range', 'e.g. $$ or R$ 20-50.'),
    'business_street' => $text('Street address'),
    'business_locality' => $text('City', 'A street or a city is required.'),
    'business_postal_code' => $text('Postal code'),
    'business_region' => $text('Region'),
    'business_country' => $text('Country', 'Two-letter code, e.g. BR.'),
    'business_latitude' => $text('Latitude', 'At least 5 decimals, e.g. -25.42895.'),
    'business_longitude' => $text('Longitude', 'At least 5 decimals, e.g. -49.27325.'),
    'business_hours' => [
        'label' => 'Opening hours',
        'type' => 'textarea',
        'attrs' => ['rows' => 4, 'placeholder' => "Mo-Fr 09:00-18:00\nSa 09:00-12:00\nSu closed"],
        'source' => true,
        'description' => 'One line per group: days (Mo Tu We Th Fr Sa Su, ranges and lists) and hours, "closed" or "24h". Two intervals: 09:00-12:00, 14:00-18:00.',
    ],
    'business_menu' => $text('Menu URL', 'Food businesses.'),
    'business_cuisine' => $text('Cuisine', 'Food businesses, e.g. Italian.'),
];

$video = [
    'video_name' => $text('Name (required)', 'Video features show only on the video\'s own page, where the video is the main content.'),
    'video_description' => ['label' => 'Description', 'type' => 'textarea', 'attrs' => ['rows' => 3], 'source' => true],
    'video_url' => $text('Video URL', 'The video file (.mp4, .webm, .m3u8…), or a YouTube or Vimeo link. Not the page the video is on.'),
    'video_thumbnail' => ['label' => 'Thumbnail', 'type' => 'image', 'source' => true, 'description' => 'Required, except for YouTube links (taken from YouTube).'],
    'video_upload_date' => $date('Upload date (required)'),
    'video_duration' => $text('Duration', 'e.g. 4:35 or 1:02:10.'),
    'video_expires' => $date('Expires', 'Only for videos that stop being available.'),
];

// Each type's fields show only while that type is selected.
foreach ($video as $key => $field) {
    $video[$key]['show'] = "\$match(schema_type, '^VideoObject\$')";
}

foreach ($business as $key => $field) {
    $business[$key]['show'] = "\$match(schema_type, '^LocalBusiness\$')";
}

foreach ($event as $key => $field) {
    $event[$key]['show'] = "\$match(schema_type, '^Event\$')";
}

foreach ($product as $key => $field) {
    $product[$key]['show'] = "\$match(schema_type, '^Product\$')";
}

return [
    'name' => 'seo_schema',
    'title' => 'Schema',
    'group' => 'yoolab',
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
        'product_offer_availability' => '',
        'product_offer_condition' => '',
        'business_type' => 'LocalBusiness',
    ],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
        'content' => __DIR__ . '/templates/content.php',
    ],
    'fields' => [
        'schema_type' => [
            'label' => 'Type',
            'type' => 'select',
            'options' => ['Event' => 'Event', 'Product' => 'Product', 'Local business' => 'LocalBusiness', 'Video' => 'VideoObject'],
            'description' => 'Required fields are marked; with one empty, no structured data is output.',
        ],
    ] + $event + $product + $business + $video + [
        'name' => '${builder.name}',
        'source' => '${builder.source}',
        'status' => '${builder.status}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                // Two tabs whatever the type: YOOtheme 5.0.x always draws every tab (no condition
                // on a whole tab), so a type-specific tab would sit empty for the other types.
                ['title' => 'Content', 'fields' => [
                    'schema_type',
                    'event_name', 'event_start', 'event_end', 'event_description', 'event_image', 'event_status', 'event_attendance',
                    'product_name', 'product_description', 'product_image', 'product_brand', 'product_sku', 'product_gtin',
                    'business_type', 'business_name', 'business_description', 'business_image', 'business_url', 'business_telephone', 'business_price_range',
                    'video_name', 'video_description', 'video_url', 'video_thumbnail',
                ]],
                ['title' => 'Details', 'fields' => [
                    'event_location_name', 'event_street', 'event_locality', 'event_postal_code', 'event_region', 'event_country', 'event_online_url',
                    'event_offer_url', 'event_offer_price', 'event_offer_currency', 'event_offer_availability', 'event_offer_valid_from', 'event_organizer', 'event_performer',
                    'product_offer_price', 'product_offer_currency', 'product_offer_availability', 'product_offer_condition', 'product_offer_valid_until', 'product_offer_url',
                    'business_street', 'business_locality', 'business_postal_code', 'business_region', 'business_country', 'business_latitude', 'business_longitude',
                    'business_hours', 'business_menu', 'business_cuisine',
                    'video_upload_date', 'video_duration', 'video_expires',
                ]],
                '${builder.advanced}',
            ],
        ],
    ],
];
