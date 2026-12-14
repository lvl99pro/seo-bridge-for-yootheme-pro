<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\SeoBridge\Extension;

defined('_JEXEC') or die;

use DateTimeZone;
use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Model\PrepareFormEvent;
use Joomla\CMS\Event\Plugin\System\Schemaorg\BeforeCompileHeadEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Database\DatabaseAwareInterface;
use Joomla\Database\DatabaseAwareTrait;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use Joomla\Plugin\System\SeoBridge\Admin\HelpScreens;
use SeoBridge\Core\Collector;
use SeoBridge\Core\JoomlaHead;
use SeoBridge\Core\PageSeoData;
use SeoBridge\Core\Schema\GraphEnricher;
use SeoBridge\Core\Schema\TypedNodes;
use SeoBridge\Core\ThemeVersion;
use Throwable;
use YOOtheme\Url;

use function YOOtheme\app;

/**
 * Joomla adapter.
 *
 * Timing: YOOtheme boots at onAfterInitialise (Priority::HIGH); we load our module right after.
 * The SEO element only collects values when it renders. They are written at onBeforeCompileHead,
 * after the component, template and modules have rendered: an article's own builder layout renders
 * inside the component, BEFORE com_content sets the page title, so writing at render time would
 * be overwritten. Scope: no SEO extension (standalone). What the user set by hand wins (JoomlaHead):
 * a Meta Description of the article, category or menu item, a Browser Page Title of the menu item.
 *
 * Joomla core schema.org: its system plugin builds the JSON-LD graph at onBeforeCompileHead from
 * the document title/description, so the head is written first (Priority::HIGH). The graph is then
 * enriched at onSchemaBeforeCompileHead with a low priority, after the core content plugin has
 * added the Article node (GraphEnricher: host values win, bridge image fills gaps).
 * With the element's "no structured data" switch on, the core schema.org listener is removed for
 * this request instead, so no ld+json script is printed (an emptied graph would still print one).
 * Typed nodes (Schema element) are queued as the bridge's own ld+json script at onBeforeCompileHead;
 * when the core schema.org plugin then builds its graph, they are merged into it instead and the
 * bridge's script is disabled, so there is one graph either way.
 * That happens at onBeforeRender: the dispatcher iterates a snapshot of the listeners, so removing
 * one during onBeforeCompileHead itself has no effect. By then the component has rendered, so an
 * element in a template or in an article's own layout has been collected; one in a module renders
 * later and can still feed the head, but not the switch.
 */
final class SeoBridge extends CMSPlugin implements SubscriberInterface, DatabaseAwareInterface
{
    use DatabaseAwareTrait;

    private const CORE_SCHEMA_PLUGIN = 'Joomla\\Plugin\\System\\Schemaorg\\Extension\\Schemaorg';

    private const TYPED_ASSET = 'seobridge.schema';

    private bool $booted = false;

    /** Core classes autoloaded and YOOtheme Pro supported: the admin help screens may run. */
    private bool $coreLoaded = false;

    /** YOOtheme Pro version the bridge refused to run on (administrator requests only) */
    private ?string $refused = null;

    /** @var list<array<string, mixed>> typed nodes queued for this request */
    private array $typed = [];

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL],
            'onBeforeRender' => ['onBeforeRender', Priority::NORMAL],
            'onBeforeCompileHead' => ['onBeforeCompileHead', Priority::HIGH],
            'onSchemaBeforeCompileHead' => ['onSchemaBeforeCompileHead', Priority::LOW],
            'onContentPrepareForm' => ['onContentPrepareForm', Priority::NORMAL],
        ];
    }

    public function onAfterInitialise(): void
    {
        $app = $this->getApplication();
        $site = $app?->isClient('site') === true;

        // The builder (customizer, layout saves) runs in the administrator: the elements must be
        // registered there too, or it shows them as unknown ("?") and cannot edit them.
        // Not app(Config)->get('theme.version'): YOOtheme fills the Joomla theme config later.
        $manifest = JPATH_ROOT . '/templates/yootheme/templateDetails.xml';

        if ($app === null || !($site || $app->isClient('administrator')) || !is_file($manifest)) {
            return; // YOOtheme Pro is not installed.
        }

        spl_autoload_register(static function (string $class): void {
            $prefix = 'SeoBridge\\Core\\';

            if (str_starts_with($class, $prefix)) {
                $file = dirname(__DIR__, 2) . '/core/src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';

                if (is_file($file)) {
                    require $file;
                }
            }
        });

        // Checked before YOOtheme's own boot test: the administrator dashboard does not boot YOOtheme,
        // and that is where the notice must show.
        $version = ThemeVersion::fromManifest(file_get_contents($manifest));

        if (!ThemeVersion::supported($version)) {
            $this->refuse($app, $version);

            return;
        }

        $this->coreLoaded = true;

        if (!function_exists('YOOtheme\app')) {
            return; // YOOtheme is not booted on this administrator screen.
        }

        app()->load(dirname(__DIR__, 2) . '/yootheme/bootstrap.php');
        // Head and schema output: front end only.
        $this->booted = $site;
    }

    /**
     * Stays off on a YOOtheme Pro version with the image handler RCE (see ThemeVersion): no element,
     * no head output. The WARN goes to the log on administrator requests only, so the front end of
     * an outdated site does not flood it; the notice waits for onBeforeRender (identity loaded) and
     * is shown only to users who may manage extensions, never on the login screen.
     */
    private function refuse(CMSApplicationInterface $app, mixed $version): void
    {
        if (!$app->isClient('administrator')) {
            return;
        }

        error_log(ThemeVersion::logLine($version));
        $this->refused = is_string($version) ? $version : '';
    }

    private function noticeRefused(): void
    {
        $app = $this->getApplication();

        if ($this->refused === null || $app === null || $app->getIdentity()?->authorise('core.manage', 'com_installer') !== true) {
            return;
        }

        // The plugin's own language folder (language/en-GB); loaded only when the notice is shown.
        $this->loadLanguage();
        $version = $this->refused !== '' ? $this->refused : Text::_('PLG_SYSTEM_SEOBRIDGE_UNKNOWN_VERSION');

        // Messages are printed as HTML: the version comes from a file on disk, escape it anyway.
        $app->enqueueMessage(Text::sprintf(
            'PLG_SYSTEM_SEOBRIDGE_UNSUPPORTED_YOOTHEME',
            htmlspecialchars($version, ENT_QUOTES, 'UTF-8'),
            ThemeVersion::MINIMUM,
        ), 'warning');
    }

    /** Read-only help tabs on the plugin's and the article's edit screens (administrator only). */
    public function onContentPrepareForm(PrepareFormEvent $event): void
    {
        if (!$this->coreLoaded || $this->getApplication()?->isClient('administrator') !== true) {
            return;
        }

        $this->loadLanguage();
        (new HelpScreens($this->getDatabase()))->prepareForm($event->getForm(), $event->getData());
    }

    public function onBeforeCompileHead(): void
    {
        $data = $this->booted ? Collector::get() : null;

        if ($data !== null) {
            $this->writeHead($data);
        }

        if ($this->booted && $data?->noSchema !== true && Collector::schema() !== []) {
            $this->queueTypedNodes();
        }
    }

    /**
     * Builds the typed nodes and queues them as the bridge's own JSON-LD script. If the core
     * schema.org plugin runs, onSchemaBeforeCompileHead merges them into its graph and disables
     * this script.
     */
    private function queueTypedNodes(): void
    {
        $app = $this->getApplication();
        $document = $app?->getDocument();

        if ($app === null || !$document instanceof HtmlDocument) {
            return;
        }

        try {
            $offset = $app->get('offset', 'UTC');
            $timezone = new DateTimeZone(is_string($offset) && $offset !== '' ? $offset : 'UTC');
        } catch (Throwable) {
            $timezone = new DateTimeZone('UTC');
        }

        $pageUrl = Uri::getInstance()->toString(['scheme', 'host', 'port', 'path', 'query']);
        // Logs get the path only: a query string can carry tokens or personal data.
        $logPath = Uri::getInstance()->getPath();
        $errors = [];
        $this->typed = TypedNodes::build(Collector::schema(), $pageUrl, $timezone, fn(string $path): string => $this->absoluteImage($path), $errors);

        // A Schema element that failed is skipped; someone must look at its values.
        foreach ($errors as $error) {
            error_log('event=seo_bridge.schema_error level=ERROR path=' . $logPath . ' error=' . json_encode($error));
        }

        if ($this->typed === []) {
            return;
        }

        $json = json_encode(
            ['@context' => 'https://schema.org', '@graph' => $this->typed],
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_INVALID_UTF8_SUBSTITUTE,
        );

        if ($json === false) {
            error_log('event=seo_bridge.schema_error level=ERROR path=' . $logPath . ' error=' . json_encode(json_last_error_msg()));
        } else {
            $document->getWebAssetManager()->addInline('script', $json, ['name' => self::TYPED_ASSET], ['type' => 'application/ld+json']);
        }
    }

    public function onBeforeRender(): void
    {
        $this->noticeRefused();

        if ($this->booted && Collector::get()?->noSchema === true) {
            $this->removeCoreSchema();
        }
    }

    /**
     * Detaches the core schema.org system plugin from onBeforeCompileHead for this request.
     */
    private function removeCoreSchema(): void
    {
        $dispatcher = $this->getDispatcher();

        foreach ($dispatcher->getListeners('onBeforeCompileHead') as $listener) {
            if (is_array($listener) && is_object($listener[0]) && is_a($listener[0], self::CORE_SCHEMA_PLUGIN)) {
                $dispatcher->removeListener('onBeforeCompileHead', $listener);
            }
        }
    }

    public function onSchemaBeforeCompileHead(BeforeCompileHeadEvent $event): void
    {
        if (!$this->booted) {
            return;
        }

        $schema = $event->getSchema();
        $graph = $schema->toArray()['@graph'] ?? null;

        if (!is_array($graph)) {
            return;
        }

        $data = Collector::get();
        $image = $data === null || $data->image === '' ? '' : $this->absoluteImage($data->image);
        $graph = GraphEnricher::enrich($graph, $image, Uri::root());

        if ($this->typed !== []) {
            $graph = TypedNodes::merge($graph, $this->typed);
            $document = $this->getApplication()?->getDocument();

            if ($document instanceof HtmlDocument) {
                $document->getWebAssetManager()->disableAsset('script', self::TYPED_ASSET);
            }
        }

        $schema->set('@graph', $graph);
    }

    /**
     * Social crawlers ignore relative URLs. On Joomla, YOOtheme's base URL has no host, so
     * Url::to($path, [], $secure) yields "http:/path": prefix scheme+host+port ourselves.
     */
    private function absoluteImage(string $path): string
    {
        $image = (string) Url::to($path);

        if (!preg_match('#^https?://#i', $image)) {
            $image = Uri::getInstance()->toString(['scheme', 'host', 'port']) . '/' . ltrim($image, '/');
        }

        return $image;
    }

    /**
     * Applies the global "Site Name in Page Titles" setting, as Joomla's HtmlView does,
     * so the bridge replaces only the page part of the title.
     */
    private function withSiteName(CMSApplicationInterface $app, string $title): string
    {
        $siteName = $app->get('sitename');
        $siteName = is_string($siteName) ? $siteName : '';
        $position = $app->get('sitename_pagetitles', 0);

        return match (is_numeric($position) ? (int) $position : 0) {
            1 => Text::sprintf('JPAGETITLE', $siteName, $title),
            2 => Text::sprintf('JPAGETITLE', $title, $siteName),
            default => $title,
        };
    }

    /** The menu item's Browser Page Title, when that item links to the page being shown. */
    private function ownTitle(CMSApplicationInterface $app): ?string
    {
        if (!$app instanceof SiteApplication) {
            return null;
        }

        $active = $app->getMenu()?->getActive();
        $pageTitle = $active?->getParams()->get('page_title', '');
        $input = $app->getInput();

        if (
            $active === null || !is_string($pageTitle)
            || !JoomlaHead::ownTitle($active->query, $pageTitle, $input->getCmd('option'), $input->getCmd('view'), $input->getInt('id'))
        ) {
            return null;
        }

        return trim($pageTitle);
    }

    private function writeHead(PageSeoData $data): void
    {
        $app = $this->getApplication();
        $document = $app?->getDocument();

        if ($app === null || !$document instanceof HtmlDocument) {
            return;
        }

        if ($data->title !== '') {
            $own = $this->ownTitle($app);

            // A Browser Page Title typed on the menu item stays; social previews follow it.
            if ($own === null) {
                $document->setTitle($this->withSiteName($app, $data->title));
            }

            $document->setMetaData('og:title', $own ?? $data->title, 'property');
        }

        if ($data->description !== '') {
            $current = $document->getDescription() ?? '';
            $siteDefault = $app->get('MetaDesc', '');

            // A Meta Description typed for this page stays; social previews follow it.
            if (JoomlaHead::ownDescription($current, is_string($siteDefault) ? $siteDefault : '')) {
                $document->setMetaData('og:description', $current, 'property');
            } else {
                $document->setDescription($data->description);
                $document->setMetaData('og:description', $data->description, 'property');
            }
        }

        if ($data->image !== '') {
            $document->setMetaData('og:image', $this->absoluteImage($data->image), 'property');
            $document->setMetaData('twitter:card', 'summary_large_image');
        }
    }
}
