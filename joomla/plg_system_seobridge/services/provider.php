<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Extension\PluginInterface;
use Joomla\CMS\Factory;
use Joomla\CMS\Plugin\PluginHelper;
use Joomla\Database\DatabaseInterface;
use Joomla\DI\Container;
use Joomla\DI\ServiceProviderInterface;
use Joomla\Event\DispatcherInterface;
use Joomla\Plugin\System\SeoBridge\Extension\SeoBridge;

return new class implements ServiceProviderInterface {
    public function register(Container $container): void
    {
        $container->set(PluginInterface::class, function (Container $container) {
            // Config-only constructor (Joomla 5.3+); the dispatcher argument goes away in 7.0.
            $plugin = new SeoBridge((array) PluginHelper::getPlugin('system', 'seobridge'));
            $plugin->setDispatcher($container->get(DispatcherInterface::class));
            $plugin->setApplication(Factory::getApplication());
            // The admin help screens read YOOtheme's templates and articles.
            $plugin->setDatabase($container->get(DatabaseInterface::class));

            return $plugin;
        });
    }
};
