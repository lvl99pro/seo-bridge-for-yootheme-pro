<?php

declare(strict_types=1);

namespace Joomla\Plugin\System\SeoBridge\Extension;

defined('_JEXEC') or die;

use Joomla\CMS\Application\CMSApplicationInterface;
use Joomla\CMS\Document\HtmlDocument;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Plugin\CMSPlugin;
use Joomla\CMS\Uri\Uri;
use Joomla\Event\Priority;
use Joomla\Event\SubscriberInterface;
use SeoBridge\Core\Collector;
use SeoBridge\Core\PageSeoData;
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
 */
final class SeoBridge extends CMSPlugin implements SubscriberInterface
{
    private bool $booted = false;

    public static function getSubscribedEvents(): array
    {
        return [
            'onAfterInitialise' => ['onAfterInitialise', Priority::NORMAL],
            'onBeforeCompileHead' => ['onBeforeCompileHead', Priority::NORMAL],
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
            // Social crawlers ignore relative URLs. On Joomla, YOOtheme's base URL has no host, so
            // Url::to($path, [], $secure) yields "http:/path": prefix scheme+host+port ourselves.
            $image = (string) Url::to($data->image);

            if (!preg_match('#^https?://#i', $image)) {
                $image = Uri::getInstance()->toString(['scheme', 'host', 'port']) . '/' . ltrim($image, '/');
            }
            $document->setMetaData('og:image', $image, 'property');
            $document->setMetaData('twitter:card', 'summary_large_image');
        }
    }
}
