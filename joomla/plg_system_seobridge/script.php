<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerScript;

/**
 * Refuses to install below the floors the plugin needs: PHP 8.3 and Joomla 5.4 (oldest supported
 * branch; the plugin is built without a dispatcher argument, which needs 5.3+).
 */
class PlgSystemSeobridgeInstallerScript extends InstallerScript
{
    /** @var string */
    protected $minimumPhp = '8.3.0';

    /** @var string */
    protected $minimumJoomla = '5.4.0';

    /**
     * Joomla ignores a minimum PHP in the install manifest; this is the only guard. The code targets
     * PHP 8.3 and older PHP would fail on every request. The parent then checks the Joomla version.
     *
     * @param string $type
     * @param mixed  $parent
     */
    public function preflight($type, $parent): bool
    {
        if ($type !== 'uninstall' && PHP_VERSION_ID < 80300) {
            Factory::getApplication()->enqueueMessage(
                htmlspecialchars('SEO Bridge for YOOtheme Pro needs PHP 8.3 or newer (this site runs ' . PHP_VERSION . '). Nothing was installed.', ENT_QUOTES, 'UTF-8'),
                'error',
            );

            return false;
        }

        return (bool) parent::preflight($type, $parent);
    }
}
