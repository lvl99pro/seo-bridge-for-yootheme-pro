<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/**
 * Which YOOtheme template renders a Joomla article, decided from stored data only, so the
 * administrator can name it without rendering the page.
 *
 * Mirrors the matching YOOtheme Pro 5.0.x does on the front end (builder-joomla-source
 * MatchTemplate + builder-templates TemplateHelper; behaviour described, no code copied):
 * templates are tried in storage order, disabled ones and other types are skipped, and every
 * condition a template sets must hold:
 * - "catid": the article's category is listed; with "include_child_categories" = "include" a
 *   listed ancestor also matches, with "only" only an ancestor does;
 * - "tag": one of the article's tags is listed; "include_child_tags" works the same way with the
 *   tags' ancestors;
 * - "lang": the language the page is shown in is listed.
 * A condition left empty matches everything. An article with its own builder layout never uses a
 * template; the caller checks that first.
 */
final class JoomlaArticleTemplate
{
    public const TYPE = 'com_content.article';

    /**
     * @param list<int> $categoryAncestors ids above the article's category (not the category itself)
     * @param list<int> $tags              the article's tag ids
     * @param list<int> $tagAncestors      ids above those tags
     *
     * @return ?array<mixed> the template, with its storage key under "id"
     */
    public static function match(mixed $templates, int $category, array $categoryAncestors, array $tags, array $tagAncestors, string $language): ?array
    {
        foreach (is_array($templates) ? $templates : [] as $id => $template) {
            if (!is_array($template) || ($template['status'] ?? '') === 'disabled' || ($template['type'] ?? '') !== self::TYPE) {
                continue;
            }

            $query = is_array($template['query'] ?? null) ? $template['query'] : [];

            if (
                self::holds($query['catid'] ?? null, [$category], $categoryAncestors, $query['include_child_categories'] ?? false)
                && self::holds($query['tag'] ?? null, $tags, $tagAncestors, $query['include_child_tags'] ?? false)
                && (empty($query['lang']) || in_array($language, (array) $query['lang'], true))
            ) {
                return ['id' => (string) $id] + $template;
            }
        }

        return null;
    }

    /**
     * @param list<int> $own
     * @param list<int> $ancestors
     */
    private static function holds(mixed $listed, array $own, array $ancestors, mixed $children): bool
    {
        if (empty($listed)) {
            return true;
        }

        $ids = array_map('intval', array_filter((array) $listed, 'is_numeric'));
        $direct = array_intersect($own, $ids) !== [];

        if (!$children || ($direct && $children === 'include')) {
            return $direct;
        }

        if ($direct && $children === 'only') {
            return false;
        }

        return array_intersect($ancestors, $ids) !== [];
    }
}
