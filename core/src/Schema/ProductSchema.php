<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use DateTimeZone;
use SeoBridge\Core\Text;

/**
 * schema.org Product node from the "Schema" element's props (type Product), with one Offer.
 *
 * Opt-in and backed by real fields only. The node needs a name and an Offer with a price and a
 * currency; without them no node is produced. That is the Offer path of Google's product snippet;
 * merchant listings also need an image and a price above zero (both recommended in the UI).
 * No rating or review fields: a site rating its own product is not something to automate.
 */
final class ProductSchema
{
    private const CONDITION = [
        'new' => 'NewCondition',
        'used' => 'UsedCondition',
        'refurbished' => 'RefurbishedCondition',
    ];

    /**
     * @param array<string, mixed>            $props
     * @param string                          $pageUrl  absolute URL of the page; the node's @id hangs off it
     * @param DateTimeZone                    $timezone for "price valid until" given without an offset
     * @param int                             $index    1 for the first Product on the page, 2 for the next…
     * @param (callable(string): string)|null $absolute turns a relative path/URL into an absolute URL
     *
     * @return ?array<string, mixed>
     */
    public static function fromProps(array $props, string $pageUrl, DateTimeZone $timezone, int $index = 1, ?callable $absolute = null): ?array
    {
        $name = Text::plain($props['product_name'] ?? '');
        $price = Fields::price($props['product_offer_price'] ?? null);
        $currency = Fields::currency($props['product_offer_currency'] ?? null);

        if ($name === '' || $price === null || $currency === null) {
            return null;
        }

        $page = (string) strtok($pageUrl, '#');
        $node = [
            '@type' => 'Product',
            '@id' => $page . ($index > 1 ? "#product-{$index}" : '#product'),
            'name' => $name,
        ];

        $description = Text::plain($props['product_description'] ?? '', 5000);

        if ($description !== '') {
            $node['description'] = $description;
        }

        $image = Fields::url($props['product_image'] ?? null, $absolute);

        if ($image !== '') {
            $node['image'] = [$image];
        }

        $brand = Text::plain($props['product_brand'] ?? '');

        if ($brand !== '') {
            $node['brand'] = ['@type' => 'Brand', 'name' => $brand];
        }

        // Google: sku without whitespace; gtin numeric, 8, 12, 13 or 14 digits.
        $sku = Text::plain($props['product_sku'] ?? '');

        if ($sku !== '' && !preg_match('/\s/', $sku)) {
            $node['sku'] = $sku;
        }

        $gtin = is_scalar($props['product_gtin'] ?? null) ? preg_replace('/[\s-]/', '', (string) $props['product_gtin']) : '';

        if (is_string($gtin) && preg_match('/^(\d{8}|\d{12,14})$/', $gtin)) {
            $node['gtin'] = $gtin;
        }

        $condition = $props['product_offer_condition'] ?? null;
        $validUntil = Fields::date($props['product_offer_valid_until'] ?? null, $timezone);
        $url = Fields::url($props['product_offer_url'] ?? null, $absolute);

        $node['offers'] = array_filter([
            '@type' => 'Offer',
            'url' => $url !== '' ? $url : $page,
            'price' => $price,
            'priceCurrency' => $currency,
            'availability' => Fields::availability($props['product_offer_availability'] ?? null),
            'itemCondition' => is_string($condition) && isset(self::CONDITION[$condition]) ? 'https://schema.org/' . self::CONDITION[$condition] : null,
            'priceValidUntil' => $validUntil?->format('Y-m-d'),
        ], static fn(?string $v): bool => $v !== null);

        return $node;
    }
}
