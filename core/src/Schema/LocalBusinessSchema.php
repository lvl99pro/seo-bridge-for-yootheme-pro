<?php

declare(strict_types=1);

namespace SeoBridge\Core\Schema;

use SeoBridge\Core\Text;

/**
 * schema.org LocalBusiness node (or a more specific subtype) from the "Schema" element's props.
 *
 * Opt-in and backed by real fields only. Google requires a name and an address; without a name
 * and a street or a city no node is produced. No rating or review fields: Google accepts them only
 * on sites that review other businesses.
 */
final class LocalBusinessSchema
{
    /** Subtypes offered in the UI; Google asks for the most specific one. */
    public const TYPES = [
        'LocalBusiness', 'Restaurant', 'CafeOrCoffeeShop', 'BarOrPub', 'Bakery', 'Store', 'ClothingStore',
        'Hotel', 'MedicalClinic', 'Dentist', 'Physician', 'Pharmacy', 'BeautySalon', 'HairSalon', 'DaySpa',
        'HealthClub', 'AutoRepair', 'LegalService', 'AccountingService', 'RealEstateAgent',
        'TravelAgency', 'ChildCare', 'HomeAndConstructionBusiness', 'Electrician', 'Plumber',
    ];

    /**
     * @param array<string, mixed>            $props
     * @param string                          $pageUrl  absolute URL of the page; the node's @id hangs off it
     * @param int                             $index    1 for the first business on the page, 2 for the next…
     * @param (callable(string): string)|null $absolute turns a relative path/URL into an absolute URL
     *
     * @return ?array<string, mixed>
     */
    public static function fromProps(array $props, string $pageUrl, int $index = 1, ?callable $absolute = null): ?array
    {
        $name = Text::plain($props['business_name'] ?? '');
        $address = array_filter([
            'streetAddress' => Text::plain($props['business_street'] ?? ''),
            'addressLocality' => Text::plain($props['business_locality'] ?? ''),
            'postalCode' => Text::plain($props['business_postal_code'] ?? ''),
            'addressRegion' => Text::plain($props['business_region'] ?? ''),
            'addressCountry' => Text::plain($props['business_country'] ?? ''),
        ], static fn(string $v): bool => $v !== '');

        if ($name === '' || !(isset($address['streetAddress']) || isset($address['addressLocality']))) {
            return null;
        }

        $page = (string) strtok($pageUrl, '#');
        $url = Fields::url($props['business_url'] ?? null, $absolute);
        $node = [
            '@type' => Fields::choice($props['business_type'] ?? null, array_combine(self::TYPES, self::TYPES), 'LocalBusiness'),
            '@id' => $page . ($index > 1 ? "#localbusiness-{$index}" : '#localbusiness'),
            'name' => $name,
            'address' => ['@type' => 'PostalAddress'] + $address,
            'url' => $url !== '' ? $url : $page,
        ];

        $description = Text::plain($props['business_description'] ?? '', 5000);

        if ($description !== '') {
            $node['description'] = $description;
        }

        $image = Fields::url($props['business_image'] ?? null, $absolute);

        if ($image !== '') {
            $node['image'] = [$image];
        }

        // Digits with the usual separators; Google wants the country code ("+55 41 …").
        $phone = Text::plain($props['business_telephone'] ?? '');

        if (preg_match('/^\+?[\d\s().\-]{6,}$/', $phone)) {
            $node['telephone'] = $phone;
        }

        $price = Text::plain($props['business_price_range'] ?? '');

        if ($price !== '' && mb_strlen($price) < 100) {
            $node['priceRange'] = $price;
        }

        if (($geo = self::geo($props['business_latitude'] ?? null, $props['business_longitude'] ?? null)) !== null) {
            $node['geo'] = $geo;
        }

        if (($hours = OpeningHours::parse($props['business_hours'] ?? null)) !== []) {
            $node['openingHoursSpecification'] = $hours;
        }

        $menu = Fields::url($props['business_menu'] ?? null, $absolute);

        if ($menu !== '') {
            $node['menu'] = $menu;
        }

        $cuisine = Text::plain($props['business_cuisine'] ?? '');

        if ($cuisine !== '') {
            $node['servesCuisine'] = $cuisine;
        }

        return $node;
    }

    /**
     * Both coordinates in range with at least 5 decimals (Google's precision rule), else none.
     *
     * @return ?array{'@type': string, latitude: float, longitude: float}
     */
    private static function geo(mixed $lat, mixed $lng): ?array
    {
        $values = [];

        foreach ([[$lat, 90], [$lng, 180]] as [$value, $max]) {
            $value = is_scalar($value) ? str_replace(',', '.', trim((string) $value)) : '';

            if (!preg_match('/^-?\d{1,3}\.\d{5,}$/', $value) || abs((float) $value) > $max) {
                return null;
            }

            $values[] = (float) $value;
        }

        return ['@type' => 'GeoCoordinates', 'latitude' => $values[0], 'longitude' => $values[1]];
    }
}
