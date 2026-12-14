<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoBridge\Core\JoomlaHead;

final class JoomlaHeadTest extends TestCase
{
    public function testDescriptionTypedForThePageWins(): void
    {
        self::assertTrue(JoomlaHead::ownDescription('Written on the article.', 'Site description.'));
    }

    public function testGlobalOrEmptyDescriptionIsNotOwn(): void
    {
        self::assertFalse(JoomlaHead::ownDescription('Site description.', 'Site description.'));
        self::assertFalse(JoomlaHead::ownDescription(' Site description. ', 'Site description.'));
        self::assertFalse(JoomlaHead::ownDescription('', 'Site description.'));
        self::assertFalse(JoomlaHead::ownDescription('', ''));
    }

    public function testBrowserPageTitleOfTheMenuItemLinkingToThePage(): void
    {
        $query = ['option' => 'com_content', 'view' => 'article', 'id' => '12'];

        self::assertTrue(JoomlaHead::ownTitle($query, 'Hand title', 'com_content', 'article', 12));
        self::assertFalse(JoomlaHead::ownTitle($query, '', 'com_content', 'article', 12), 'empty page title');
        self::assertFalse(JoomlaHead::ownTitle($query, 'Hand title', 'com_content', 'article', 13), 'another article');
        self::assertFalse(JoomlaHead::ownTitle($query, 'Hand title', 'com_content', 'category', 12), 'another view');
    }

    public function testMenuItemWithoutIdCoversItsView(): void
    {
        self::assertTrue(JoomlaHead::ownTitle(['option' => 'com_content', 'view' => 'featured'], 'Home', 'com_content', 'featured', 0));
    }
}
