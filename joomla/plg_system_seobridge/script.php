<?php

declare(strict_types=1);

defined('_JEXEC') or die;

use Joomla\CMS\Installer\InstallerScript;

/**
 * Refuses to install below the floors the plugin needs: Joomla 5.4 (oldest supported branch; the
 * plugin is built without a dispatcher argument, which needs 5.3+) and PHP 8.1.
 * InstallerScript's preflight() enforces both.
 */
class PlgSystemSeobridgeInstallerScript extends InstallerScript
{
    /** @var string */
    protected $minimumPhp = '8.1.0';

    /** @var string */
    protected $minimumJoomla = '5.4.0';
}
