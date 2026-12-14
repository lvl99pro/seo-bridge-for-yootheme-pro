<?php

declare(strict_types=1);

namespace SeoBridge\Tests\Core;

use PHPUnit\Framework\TestCase;
use SeoBridge\Core\JoomlaArticleTemplate;

final class JoomlaArticleTemplateTest extends TestCase
{
    /**
     * @param array<string, mixed> $query
     *
     * @return array<string, mixed>
     */
    private static function template(string $name, array $query = [], string $type = JoomlaArticleTemplate::TYPE, string $status = ''): array
    {
        return ['name' => $name, 'type' => $type, 'status' => $status, 'query' => $query, 'layout' => ['type' => 'layout']];
    }

    /**
     * @param array<array-key, array<string, mixed>> $templates
     * @param list<int> $categoryAncestors
     * @param list<int> $tags
     * @param list<int> $tagAncestors
     */
    private static function matchedName(array $templates, int $category = 8, array $categoryAncestors = [2], array $tags = [], array $tagAncestors = [], string $language = 'en-GB'): ?string
    {
        $match = JoomlaArticleTemplate::match($templates, $category, $categoryAncestors, $tags, $tagAncestors, $language);

        return is_string($match['name'] ?? null) ? $match['name'] : null;
    }

    public function testFirstTemplateWithoutConditionsWinsAndKeepsItsId(): void
    {
        $match = JoomlaArticleTemplate::match(['a' => self::template('A'), 'b' => self::template('B')], 8, [], [], [], 'en-GB');

        self::assertSame('a', $match['id'] ?? null);
        self::assertSame('A', $match['name'] ?? null);
    }

    public function testSkipsDisabledTemplatesAndOtherTypes(): void
    {
        self::assertSame('C', self::matchedName([
            'a' => self::template('A', status: 'disabled'),
            'b' => self::template('B', type: 'com_content.category'),
            'c' => self::template('C'),
        ]));
    }

    public function testCategoryCondition(): void
    {
        $templates = ['other' => self::template('Other', ['catid' => ['9']]), 'mine' => self::template('Mine', ['catid' => ['8']])];

        self::assertSame('Mine', self::matchedName($templates));
        self::assertNull(self::matchedName(['other' => self::template('Other', ['catid' => ['9']])]));
    }

    public function testChildCategoryModes(): void
    {
        // Parent category 2 is listed; the article sits in its child 8.
        self::assertNull(self::matchedName([self::template('Plain', ['catid' => [2]])]));
        self::assertSame('Include', self::matchedName([self::template('Include', ['catid' => [2], 'include_child_categories' => 'include'])]));
        self::assertSame('Only', self::matchedName([self::template('Only', ['catid' => [2], 'include_child_categories' => 'only'])]));
        // "only": the listed category itself no longer matches.
        self::assertNull(self::matchedName([self::template('Only', ['catid' => [8], 'include_child_categories' => 'only'])]));
        self::assertSame('Include', self::matchedName([self::template('Include', ['catid' => [8], 'include_child_categories' => 'include'])]));
    }

    public function testTagConditionWithAndWithoutChildren(): void
    {
        self::assertSame('Tag', self::matchedName([self::template('Tag', ['tag' => ['5']])], tags: [5, 6]));
        self::assertNull(self::matchedName([self::template('Tag', ['tag' => ['5']])], tags: [6]));
        self::assertNull(self::matchedName([self::template('Tag', ['tag' => ['5']])]));
        self::assertSame('Parent', self::matchedName([self::template('Parent', ['tag' => [3], 'include_child_tags' => 'include'])], tags: [6], tagAncestors: [3]));
    }

    public function testLanguageCondition(): void
    {
        self::assertSame('EN', self::matchedName([self::template('PT', ['lang' => ['pt-BR']]), self::template('EN', ['lang' => ['en-GB']])]));
        self::assertNull(self::matchedName([self::template('PT', ['lang' => ['pt-BR']])]));
    }

    public function testEveryConditionMustHold(): void
    {
        $template = self::template('Both', ['catid' => [8], 'tag' => [5]]);

        self::assertSame('Both', self::matchedName([$template], tags: [5]));
        self::assertNull(self::matchedName([$template], tags: [6]));
    }

    public function testNoTemplatesOrBrokenStorage(): void
    {
        self::assertNull(JoomlaArticleTemplate::match(null, 8, [], [], [], 'en-GB'));
        self::assertNull(JoomlaArticleTemplate::match(['x' => 'not a template'], 8, [], [], [], 'en-GB'));
    }
}
