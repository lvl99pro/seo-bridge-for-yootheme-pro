<?php

declare(strict_types=1);

namespace SeoBridge\Core;

/**
 * What a Joomla user set by hand wins over the SEO element, the same rule as with the WordPress
 * SEO plugins. These checks read only what Joomla itself already decided for the page.
 */
final class JoomlaHead
{
    /**
     * Joomla starts every page with the site's global Meta Description and replaces it with the
     * article's, category's or menu item's own one when set. Anything else than the global value
     * was therefore typed for this page.
     */
    public static function ownDescription(string $current, string $siteDefault): bool
    {
        $current = trim($current);

        return $current !== '' && $current !== trim($siteDefault);
    }

    /**
     * A "Browser Page Title" is set on a menu item, and Joomla uses it only when that item links
     * to the page being shown (same component, view and id).
     *
     * @param array<mixed> $menuQuery the active menu item's link query (option, view, id)
     */
    public static function ownTitle(array $menuQuery, string $pageTitle, string $option, string $view, int $id): bool
    {
        if (trim($pageTitle) === '' || ($menuQuery['option'] ?? null) !== $option || ($menuQuery['view'] ?? null) !== $view) {
            return false;
        }

        return !isset($menuQuery['id']) || (is_numeric($menuQuery['id']) && (int) $menuQuery['id'] === $id);
    }
}
