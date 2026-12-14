<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\SeoBridge\Admin;

defined('_JEXEC') or die;

use Joomla\CMS\Form\Form;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseInterface;
use Joomla\Database\ParameterType;
use SeoBridge\Core\JoomlaArticleTemplate;
use SeoBridge\Core\LayoutUsage;
use Throwable;

/**
 * Administrator screens that answer "where is this configured?", the Joomla side of the WordPress
 * help page and post box:
 * - a "How it works" tab on the plugin's own edit screen (Extensions → Plugins), listing the
 *   templates and articles that hold the bridge's elements;
 * - an "SEO Bridge" tab on the article edit screen naming the source of that article's values.
 * Both only read and are added as `note` fields, so nothing is saved; settings stay in the YOOtheme
 * builder, the only place where dynamic content can be bound.
 *
 * @phpstan-import-type Usage from LayoutUsage
 */
final class HelpScreens
{
    private const PLUGIN_FORM = 'com_plugins.plugin';

    private const ARTICLE_FORM = 'com_content.article';

    public function __construct(private readonly DatabaseInterface $db) {}

    public function prepareForm(Form $form, mixed $data): void
    {
        $data = is_object($data) ? get_object_vars($data) : (is_array($data) ? $data : []);

        try {
            match ($form->getName()) {
                self::PLUGIN_FORM => ($data['element'] ?? '') === 'seobridge' && ($data['folder'] ?? '') === 'system'
                    ? $this->addTab($form, 'params', 'seobridge_help', 'PLG_SYSTEM_SEOBRIDGE_HELP_TAB', $this->pluginHelp())
                    : null,
                self::ARTICLE_FORM => $this->addTab($form, 'attribs', 'seobridge', 'PLG_SYSTEM_SEOBRIDGE_ARTICLE_TAB', $this->articleBox(is_numeric($data['id'] ?? null) ? (int) $data['id'] : 0)),
                default => null,
            };
        } catch (Throwable $e) {
            // A help screen must never break the edit form it sits on.
            error_log('event=seo_bridge.admin_help_failed level=WARN form=' . $form->getName() . ' error=' . json_encode($e->getMessage()));
        }
    }

    /** A read-only tab: one `note` field whose description is the (already escaped) HTML. */
    private function addTab(Form $form, string $group, string $name, string $label, string $html): void
    {
        $attr = static fn(string $value): string => htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');

        $form->load(sprintf(
            '<form><fields name="%1$s"><fieldset name="%2$s" label="%3$s"><field name="%2$s_note" type="note" description="%4$s"/></fieldset></fields></form>',
            $attr($group),
            $attr($name),
            $attr($label),
            $attr($html),
        ));
    }

    private function pluginHelp(): string
    {
        // The tab's fieldset legend already says "How it works".
        $html = '<ol>';

        foreach (['PLG_SYSTEM_SEOBRIDGE_HELP_STEP1', 'PLG_SYSTEM_SEOBRIDGE_HELP_STEP2', 'PLG_SYSTEM_SEOBRIDGE_HELP_STEP3'] as $step) {
            $html .= '<li>' . self::text($step) . '</li>';
        }

        $html .= '</ol><p>' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_NOTHING_HERE') . '</p>';
        $html .= '<h3>' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_WINS') . '</h3><p>' . $this->precedence() . '</p>';

        $templates = LayoutUsage::templates($this->templates());
        $html .= '<h3>' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_TEMPLATES') . '</h3>';
        $html .= $templates === []
            ? '<p>' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_NO_TEMPLATES') . '</p>'
            : self::table(
                ['PLG_SYSTEM_SEOBRIDGE_HELP_COL_TEMPLATE', 'PLG_SYSTEM_SEOBRIDGE_HELP_COL_APPLIES', 'PLG_SYSTEM_SEOBRIDGE_HELP_COL_SETS'],
                array_map(static fn(array $t): array => [
                    self::escape($t['name']) . ($t['disabled'] ? ' <em>(' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_DISABLED') . ')</em>' : ''),
                    self::typeLabel($t['type']) . ($t['conditions'] ? '<br><small>' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_CONDITIONS') . '</small>' : ''),
                    self::describe($t['usage']),
                ], $templates),
            );

        $articles = $this->builderArticles();
        $html .= '<h3>' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_ARTICLES') . '</h3>';
        $html .= $articles === []
            ? '<p>' . self::text('PLG_SYSTEM_SEOBRIDGE_HELP_NO_ARTICLES') . '</p>'
            : self::table(
                ['PLG_SYSTEM_SEOBRIDGE_HELP_COL_ARTICLE', 'PLG_SYSTEM_SEOBRIDGE_HELP_COL_SETS'],
                array_map(static fn(array $a): array => [
                    sprintf('<a href="%s">%s</a>', self::escape('index.php?option=com_content&task=article.edit&id=' . $a['id']), self::escape($a['title'])),
                    self::describe($a['usage']),
                ], $articles),
            );

        $style = $this->yoothemeStyle();

        if ($style > 0) {
            $html .= sprintf(
                '<p><a class="btn btn-primary" href="%s">%s</a></p>',
                // YOOtheme's customizer route (as its own "Customize" link on the style screen builds it);
                // "return" brings the user back here and must be a local path, which YOOtheme checks.
                self::escape('index.php?option=com_ajax&p=customizer&templateStyle=' . $style . '&format=html&return='
                    . rawurlencode(Uri::getInstance()->toString(['path', 'query']))),
                self::text('PLG_SYSTEM_SEOBRIDGE_HELP_OPEN_YOOTHEME'),
            );
        }

        return $html;
    }

    private function articleBox(int $id): string
    {
        $article = $id > 0 ? $this->article($id) : null;

        if ($article === null) {
            return '<p>' . self::text('PLG_SYSTEM_SEOBRIDGE_ARTICLE_UNSAVED') . '</p>' . $this->helpLink();
        }

        $own = self::ownLayout($article['fulltext']);

        if ($own !== null) {
            // An article with its own builder layout never uses a template.
            $usage = LayoutUsage::summarize($own);
            $html = '<p>' . self::text(LayoutUsage::isEmpty($usage) ? 'PLG_SYSTEM_SEOBRIDGE_ARTICLE_OWN_EMPTY' : 'PLG_SYSTEM_SEOBRIDGE_ARTICLE_OWN') . '</p>';
        } else {
            $template = JoomlaArticleTemplate::match(
                $this->templates(),
                $article['catid'],
                $this->ancestors('#__categories', [$article['catid']], 'com_content'),
                $tags = $this->tags($id),
                $this->ancestors('#__tags', $tags),
                $article['language'] === '*' ? $this->siteLanguage() : $article['language'],
            );
            $usage = is_array($template['layout'] ?? null) ? LayoutUsage::summarize($template['layout']) : null;
            $name = is_string($template['name'] ?? null) ? $template['name'] : '';

            $html = match (true) {
                $usage === null => '<p>' . self::text('PLG_SYSTEM_SEOBRIDGE_ARTICLE_NONE') . '</p>',
                LayoutUsage::isEmpty($usage) => '<p>' . Text::sprintf('PLG_SYSTEM_SEOBRIDGE_ARTICLE_TEMPLATE_EMPTY', self::escape($name)) . '</p>',
                default => '<p>' . Text::sprintf('PLG_SYSTEM_SEOBRIDGE_ARTICLE_TEMPLATE', self::escape($name)) . '</p>',
            };

            if ($article['language'] === '*') {
                $html .= '<p><small>' . self::text('PLG_SYSTEM_SEOBRIDGE_ARTICLE_ALL_LANGUAGES') . '</small></p>';
            }
        }

        if ($usage !== null && !LayoutUsage::isEmpty($usage)) {
            $html .= '<p>' . self::describe($usage) . '</p><p>' . $this->precedence() . '</p>';
        }

        return $html . $this->helpLink();
    }

    /** Which value wins, in Joomla's words; the core schema.org plugin changes the JSON-LD part. */
    private function precedence(): string
    {
        return self::text('PLG_SYSTEM_SEOBRIDGE_HELP_PRECEDENCE') . ' ' . self::text(
            PluginHelper::isEnabled('system', 'schemaorg') ? 'PLG_SYSTEM_SEOBRIDGE_HELP_SCHEMA_ON' : 'PLG_SYSTEM_SEOBRIDGE_HELP_SCHEMA_OFF',
        );
    }

    private function helpLink(): string
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('extension_id'))
            ->from($this->db->quoteName('#__extensions'))
            ->where($this->db->quoteName('type') . " = 'plugin'")
            ->where($this->db->quoteName('folder') . " = 'system'")
            ->where($this->db->quoteName('element') . " = 'seobridge'");
        $id = $this->db->setQuery($query)->loadResult();

        return is_numeric($id) ? sprintf(
            '<p><a href="%s">%s</a></p>',
            self::escape('index.php?option=com_plugins&task=plugin.edit&extension_id=' . (int) $id),
            self::text('PLG_SYSTEM_SEOBRIDGE_HELP_LINK'),
        ) : '';
    }

    /** YOOtheme keeps its templates in its system plugin's custom_data (key "templates"). */
    private function templates(): mixed
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('custom_data'))
            ->from($this->db->quoteName('#__extensions'))
            ->where($this->db->quoteName('type') . " = 'plugin'")
            ->where($this->db->quoteName('folder') . " = 'system'")
            ->where($this->db->quoteName('element') . " = 'yootheme'");
        $json = $this->db->setQuery($query)->loadResult();
        $data = is_string($json) && $json !== '' ? json_decode($json, true) : null;

        return is_array($data) ? ($data['templates'] ?? null) : null;
    }

    /** @return ?array{catid: int, language: string, fulltext: string} */
    private function article(int $id): ?array
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName(['catid', 'language', 'fulltext']))
            ->from($this->db->quoteName('#__content'))
            ->where($this->db->quoteName('id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);
        $row = $this->db->setQuery($query)->loadAssoc();

        return is_array($row) ? [
            'catid' => is_numeric($row['catid'] ?? null) ? (int) $row['catid'] : 0,
            'language' => is_string($row['language'] ?? null) && $row['language'] !== '' ? $row['language'] : '*',
            'fulltext' => is_string($row['fulltext'] ?? null) ? $row['fulltext'] : '',
        ] : null;
    }

    /** @return list<int> */
    private function tags(int $id): array
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('tag_id'))
            ->from($this->db->quoteName('#__contentitem_tag_map'))
            ->where($this->db->quoteName('type_alias') . " = 'com_content.article'")
            ->where($this->db->quoteName('content_item_id') . ' = :id')
            ->bind(':id', $id, ParameterType::INTEGER);

        return self::ids($this->db->setQuery($query)->loadColumn());
    }

    /**
     * Ids above the given nested-set nodes (categories, tags), without the tree root.
     *
     * @param list<int> $ids
     *
     * @return list<int>
     */
    private function ancestors(string $table, array $ids, ?string $extension = null): array
    {
        if ($ids === []) {
            return [];
        }

        $query = $this->db->getQuery(true)
            ->select('DISTINCT ' . $this->db->quoteName('p.id'))
            ->from($this->db->quoteName($table, 'n'))
            ->join('INNER', $this->db->quoteName($table, 'p'), $this->db->quoteName('p.lft') . ' < ' . $this->db->quoteName('n.lft') . ' AND ' . $this->db->quoteName('p.rgt') . ' > ' . $this->db->quoteName('n.rgt'))
            ->whereIn($this->db->quoteName('n.id'), $ids)
            ->where($this->db->quoteName('p.parent_id') . ' > 0');

        if ($extension !== null) {
            $query->where($this->db->quoteName('p.extension') . ' = :extension')
                ->bind(':extension', $extension);
        }

        return self::ids($this->db->setQuery($query)->loadColumn());
    }

    /** The site's default language: what an "All languages" article is shown in by default. */
    private function siteLanguage(): string
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('params'))
            ->from($this->db->quoteName('#__extensions'))
            ->where($this->db->quoteName('type') . " = 'component'")
            ->where($this->db->quoteName('element') . " = 'com_languages'");
        $json = $this->db->setQuery($query)->loadResult();
        $params = is_string($json) ? json_decode($json, true) : null;

        return is_array($params) && is_string($params['site'] ?? null) ? $params['site'] : 'en-GB';
    }

    /**
     * Articles whose own builder layout holds one of the bridge's elements, newest first. The LIKE
     * only narrows the scan; each hit is confirmed by decoding its layout.
     *
     * @return list<array{id: int, title: string, usage: Usage}>
     */
    private function builderArticles(): array
    {
        $like = '%"type":"seo_%';
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName(['id', 'title', 'fulltext']))
            ->from($this->db->quoteName('#__content'))
            ->where($this->db->quoteName('fulltext') . ' LIKE :like')
            ->whereIn($this->db->quoteName('state'), [0, 1])
            ->order($this->db->quoteName('modified') . ' DESC')
            ->bind(':like', $like);
        $articles = [];

        foreach ($this->db->setQuery($query, 0, 50)->loadAssocList() as $row) {
            $layout = self::ownLayout(is_string($row['fulltext'] ?? null) ? $row['fulltext'] : '');
            $usage = $layout === null ? null : LayoutUsage::summarize($layout);

            if ($usage !== null && !LayoutUsage::isEmpty($usage) && is_numeric($row['id'] ?? null)) {
                $id = (int) $row['id'];
                $articles[] = ['id' => $id, 'title' => is_string($row['title'] ?? null) && $row['title'] !== '' ? $row['title'] : '#' . $id, 'usage' => $usage];
            }
        }

        return $articles;
    }

    /** The default site template style, when it is YOOtheme Pro. */
    private function yoothemeStyle(): int
    {
        $query = $this->db->getQuery(true)
            ->select($this->db->quoteName('id'))
            ->from($this->db->quoteName('#__template_styles'))
            ->where($this->db->quoteName('client_id') . ' = 0')
            ->where($this->db->quoteName('home') . " = '1'")
            ->where($this->db->quoteName('template') . " = 'yootheme'");
        $id = $this->db->setQuery($query)->loadResult();

        return is_numeric($id) ? (int) $id : 0;
    }

    /**
     * An article's own builder layout: YOOtheme stores it as JSON in an HTML comment in `fulltext`.
     *
     * @return ?array<mixed>
     */
    private static function ownLayout(string $fulltext): ?array
    {
        if (!preg_match('/<!--\s*(\{.*\})\s*-->/s', $fulltext, $m)) {
            return null;
        }

        $layout = json_decode($m[1], true);

        return is_array($layout) && ($layout['type'] ?? null) === 'layout' ? $layout : null;
    }

    /** @param Usage $usage */
    private static function describe(array $usage): string
    {
        $labels = [
            'seo_title' => 'PLG_SYSTEM_SEOBRIDGE_HELP_FIELD_TITLE',
            'seo_description' => 'PLG_SYSTEM_SEOBRIDGE_HELP_FIELD_DESCRIPTION',
            'seo_image' => 'PLG_SYSTEM_SEOBRIDGE_HELP_FIELD_IMAGE',
        ];
        $parts = [];

        foreach ($usage['fields'] as $field => $kind) {
            $parts[] = self::text($labels[$field]) . ' (' . self::text($kind === 'dynamic' ? 'PLG_SYSTEM_SEOBRIDGE_HELP_DYNAMIC' : 'PLG_SYSTEM_SEOBRIDGE_HELP_FIXED') . ')';
        }

        if ($usage['schema_types'] !== []) {
            $parts[] = Text::sprintf('PLG_SYSTEM_SEOBRIDGE_HELP_STRUCTURED', self::escape(implode(', ', $usage['schema_types'])));
        }

        return $parts === [] ? self::text('PLG_SYSTEM_SEOBRIDGE_HELP_EMPTY_FIELDS') : ucfirst(implode('; ', $parts)) . '.';
    }

    /** A YOOtheme template type in the site's words; unknown types as stored. */
    private static function typeLabel(string $type): string
    {
        $key = [
            'com_content.article' => 'PLG_SYSTEM_SEOBRIDGE_HELP_TYPE_ARTICLE',
            'com_content.category' => 'PLG_SYSTEM_SEOBRIDGE_HELP_TYPE_CATEGORY',
            'com_content.featured' => 'PLG_SYSTEM_SEOBRIDGE_HELP_TYPE_FEATURED',
            'com_tags.tag' => 'PLG_SYSTEM_SEOBRIDGE_HELP_TYPE_TAG',
            'com_search.search' => 'PLG_SYSTEM_SEOBRIDGE_HELP_TYPE_SEARCH',
            'com_finder.search' => 'PLG_SYSTEM_SEOBRIDGE_HELP_TYPE_SEARCH',
            'error-404' => 'PLG_SYSTEM_SEOBRIDGE_HELP_TYPE_404',
        ][$type] ?? null;

        return $key === null ? self::escape($type) : self::text($key);
    }

    /**
     * @param list<string> $head language keys
     * @param list<list<string>> $rows already-escaped HTML cells
     */
    private static function table(array $head, array $rows): string
    {
        $html = '<table class="table table-striped"><thead><tr>';

        foreach ($head as $cell) {
            $html .= '<th scope="col">' . self::text($cell) . '</th>';
        }

        $html .= '</tr></thead><tbody>';

        foreach ($rows as $row) {
            $html .= '<tr><td>' . implode('</td><td>', $row) . '</td></tr>';
        }

        return $html . '</tbody></table>';
    }

    /**
     * @param mixed $values
     *
     * @return list<int>
     */
    private static function ids(mixed $values): array
    {
        return array_values(array_map('intval', array_filter(is_array($values) ? $values : [], 'is_numeric')));
    }

    /** A translated string, escaped: language files are trusted, but a translation may carry "<". */
    private static function text(string $key): string
    {
        return self::escape(Text::_($key));
    }

    private static function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
    }
}
