<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoBridge\Core\Collector;

final class CollectorTest extends TestCase
{
    protected function setUp(): void
    {
        Collector::reset();
    }

    public function testNothingCollectedGivesNull(): void
    {
        self::assertNull(Collector::get());
    }

    public function testCollectsTheElementProps(): void
    {
        Collector::collect(['seo_title' => 'Title']);

        self::assertSame('Title', Collector::get()?->title);
    }

    public function testFirstNonEmptyElementWins(): void
    {
        Collector::collect(['seo_title' => 'First']);
        Collector::collect(['seo_title' => 'Second']);

        self::assertSame('First', Collector::get()?->title);
    }

    public function testEmptyElementDoesNotBlockALaterOne(): void
    {
        // A dynamic source that resolved to nothing must not take the slot.
        Collector::collect(['seo_title' => '   ', 'seo_description' => '<p></p>']);
        Collector::collect(['seo_title' => 'Later']);

        self::assertSame('Later', Collector::get()?->title);
    }

    public function testSwitchOnlyElementIsCollected(): void
    {
        Collector::collect(['seo_no_schema' => true]);

        self::assertTrue(Collector::get()?->noSchema);
    }

    public function testEverySchemaElementIsKeptInOrder(): void
    {
        Collector::collectSchema(['event_name' => 'A']);
        Collector::collectSchema(['event_name' => 'B']);

        self::assertSame([['event_name' => 'A'], ['event_name' => 'B']], Collector::schema());

        Collector::reset();
        self::assertSame([], Collector::schema());
    }
}
