<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use DateTimeZone;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Schema\ProductSchema;

final class ProductSchemaTest extends TestCase
{
    private const PAGE = 'https://example.test/shop/mug/';

    /**
     * @param array<string, mixed> $props
     *
     * @return ?array<string, mixed>
     */
    private static function node(array $props): ?array
    {
        return ProductSchema::fromProps($props, self::PAGE, new DateTimeZone('America/Sao_Paulo'), 1, static fn(string $p): string => 'https://example.test/' . ltrim($p, '/'));
    }

    /** @return array<string, mixed> */
    private static function minimal(): array
    {
        return ['product_name' => 'Ceramic mug', 'product_offer_price' => '39,90', 'product_offer_currency' => 'brl'];
    }

    public function testMinimalProductHasAnOfferOnThePage(): void
    {
        self::assertSame([
            '@type' => 'Product',
            '@id' => self::PAGE . '#product',
            'name' => 'Ceramic mug',
            'offers' => ['@type' => 'Offer', 'url' => self::PAGE, 'price' => '39.90', 'priceCurrency' => 'BRL'],
        ], self::node(self::minimal()));
    }

    /** @return iterable<string, array{string, mixed}> */
    public static function requiredFields(): iterable
    {
        yield 'no name' => ['product_name', ''];
        yield 'no price' => ['product_offer_price', ''];
        yield 'text price' => ['product_offer_price', 'R$ 39'];
        yield 'negative price' => ['product_offer_price', '-1'];
        yield 'no currency' => ['product_offer_currency', ''];
        yield 'bad currency' => ['product_offer_currency', 'reais'];
    }

    #[DataProvider('requiredFields')]
    public function testMissingOrInvalidRequiredFieldGivesNoNode(string $field, mixed $value): void
    {
        self::assertNull(self::node([$field => $value] + self::minimal()));
    }

    public function testOptionalFields(): void
    {
        $node = self::node([
            'product_description' => '<p>Holds <b>350 ml</b>.</p>',
            'product_image' => 'images/mug.jpg',
            'product_brand' => 'Clayworks',
            'product_sku' => 'MUG-350',
            'product_gtin' => '0 12345-67890 5',
            'product_offer_url' => 'https://example.test/cart?add=mug',
            'product_offer_availability' => 'in_stock',
            'product_offer_condition' => 'new',
            'product_offer_valid_until' => '2027-12-31',
        ] + self::minimal());

        self::assertSame('Holds 350 ml.', $node['description'] ?? null);
        self::assertSame(['https://example.test/images/mug.jpg'], $node['image'] ?? null);
        self::assertSame(['@type' => 'Brand', 'name' => 'Clayworks'], $node['brand'] ?? null);
        self::assertSame('MUG-350', $node['sku'] ?? null);
        self::assertSame('012345678905', $node['gtin'] ?? null);
        self::assertSame([
            '@type' => 'Offer',
            'url' => 'https://example.test/cart?add=mug',
            'price' => '39.90',
            'priceCurrency' => 'BRL',
            'availability' => 'https://schema.org/InStock',
            'itemCondition' => 'https://schema.org/NewCondition',
            'priceValidUntil' => '2027-12-31',
        ], $node['offers'] ?? null);
    }

    public function testCalendarDateKeepsTheDayPickedInTheSiteZone(): void
    {
        // Midnight 31 Dec in Tokyo, as YOOtheme's calendar field stores it: 15:00 UTC the day before.
        $node = ProductSchema::fromProps(['product_offer_valid_until' => '2027-12-30T15:00:00.000Z'] + self::minimal(), self::PAGE, new DateTimeZone('Asia/Tokyo'));
        $offers = is_array($node['offers'] ?? null) ? $node['offers'] : [];

        self::assertSame('2027-12-31', $offers['priceValidUntil'] ?? null);
    }

    public function testBadOptionalValuesAreDropped(): void
    {
        $node = self::node([
            'product_sku' => 'MUG 350',
            'product_gtin' => '12345',
            'product_offer_availability' => 'plenty',
            'product_offer_condition' => 'mint',
            'product_offer_valid_until' => 'end of year',
        ] + self::minimal());

        self::assertSame(['@type', '@id', 'name', 'offers'], array_keys($node ?? []));
        self::assertSame(['@type', 'url', 'price', 'priceCurrency'], array_keys(is_array($node['offers'] ?? null) ? $node['offers'] : []));
    }

    public function testIdSuffixForASecondProduct(): void
    {
        $node = ProductSchema::fromProps(self::minimal(), self::PAGE . '#x', new DateTimeZone('UTC'), 2);

        self::assertSame(self::PAGE . '#product-2', $node['@id'] ?? null);
    }
}
