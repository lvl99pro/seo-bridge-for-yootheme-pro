<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\SeoBridge\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Event\Plugin\System\Schemaorg\BeforeCompileHeadEvent;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use SeoBridge\Core\Collector;
use SeoBridge\Core\PageSeoData;
use SeoBridge\Core\Schema\GraphEnricher;
use YOOtheme\Url;

use function YOOtheme\app;

/**
 * Joomla adapter.
 *
 * Timing: YOOtheme boots at onAfterInitialise (Priority::HIGH); we load our module right after.
 * The SEO element only collects values when it renders. They are written at onBeforeCompileHead,
 * after the component, template and modules have rendered: an article's own builder layout renders
 * inside the component, BEFORE com_content sets the page title, so writing at render time would
 * be overwritten. Scope: no SEO extension (standalone).
 *
 * Joomla core schema.org: its system plugin builds the JSON-LD graph at onBeforeCompileHead from
 * the document title/description, so the head is written first (Priority::HIGH). The graph is then
 * enriched at onSchemaBeforeCompileHead with a low priority, after the core content plugin has
 * added the Article node (GraphEnricher: host values win, bridge image fills gaps).
 * With the element's "no structured data" switch on, the core schema.org listener is removed for
 * this request instead, so no ld+json script is printed (an emptied graph would still print one).
 * That happens at onBeforeRender: the dispatcher iterates a snapshot of the listeners, so removing
 * one during onBeforeCompileHead itself has no effect. By then the component has rendered, so an
 * element in a template or in an article's own layout has been collected; one in a module renders
 * later and can still feed the head, but not the switch.
 */
final class SeoBridge extends CMSPlugin implements SubscriberInterface
{
    private const CORE_SCHEMA_PLUGIN = 'Joomla\\Plugin\\System\\Schemaorg\\Extension\\Schemaorg';

    private bool $booted = false;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL],
            'onBeforeRender' => ['onBeforeRender', Priority::NORMAL],
            'onBeforeCompileHead' => ['onBeforeCompileHead', Priority::HIGH],
            'onSchemaBeforeCompileHead' => ['onSchemaBeforeCompileHead', Priority::LOW],
        ];
    }

    public function onAfterInitialise(): void
    {
        $app = $this->getApplication();

        if ($app === null || !$app->isClient('site') || !function_exists('YOOtheme\app')) {
            return;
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

        app()->load(dirname(__DIR__, 2) . '/yootheme/bootstrap.php');
        $this->booted = true;
    }

    public function onBeforeCompileHead(): void
    {
        $data = $this->booted ? Collector::get() : null;

        if ($data !== null) {
            $this->writeHead($data);
        }
    }

    public function onBeforeRender(): void
    {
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
        $schema->set('@graph', GraphEnricher::enrich($graph, $image, Uri::root()));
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

    private function writeHead(PageSeoData $data): void
    {
        $app = $this->getApplication();
        $document = $app?->getDocument();

        if ($app === null || !$document instanceof HtmlDocument) {
            return;
        }

        if ($data->title !== '') {
            $document->setTitle($this->withSiteName($app, $data->title));
            $document->setMetaData('og:title', $data->title, 'property');
        }

        if ($data->description !== '') {
            $document->setDescription($data->description);
            $document->setMetaData('og:description', $data->description, 'property');
        }

        if ($data->image !== '') {
            $document->setMetaData('og:image', $this->absoluteImage($data->image), 'property');
            $document->setMetaData('twitter:card', 'summary_large_image');
        }
    }
}
