<?php

/**
 * Installer script. On uninstall, removes the sheets the plugin captured (images/darkmode); the
 * state lives in this plugin's own #__extensions row and goes with it. YOOtheme's files are never
 * touched.
 */

defined('_JEXEC') or exit;

use Joomla\CMS\Factory;
use Joomla\CMS\Installer\InstallerAdapter;
use Joomla\CMS\Installer\InstallerScriptInterface;

return new class () implements InstallerScriptInterface {
    public function install(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function update(InstallerAdapter $adapter): bool
    {
        return true;
    }

    public function uninstall(InstallerAdapter $adapter): bool
    {
        $dir = JPATH_ROOT . '/images/darkmode';

        // Fixed file names written by SheetStore (theme.{id}.alt[.diff][.rtl].css); nothing else.
        foreach (glob($dir . '/theme.*.alt*.css') ?: [] as $file) {
            // nosemgrep: php.lang.security.unlink-use.unlink-use -- glob of a fixed pattern in the plugin's own directory
            unlink($file);
        }

        if (is_dir($dir) && !(new FilesystemIterator($dir))->valid()) {
            rmdir($dir);
        }

        return true;
    }

    /**
     * Refuses to install below the floor. The plugin's own code needs PHP 8.1 (enums, readonly) and
     * would break every request with a parse error; this file keeps to syntax older PHP can read.
     */
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $problems = [];
        if (PHP_VERSION_ID < 80100) {
            $problems[] = 'PHP 8.1 or newer (this site runs ' . PHP_VERSION . ')';
        }
        if (version_compare(JVERSION, '5.0', '<')) {
            $problems[] = 'Joomla 5.0 or newer (this site runs ' . JVERSION . ')';
        }
        if ($problems === []) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Dark Mode for YOOtheme Pro needs ' . implode(' and ', $problems) . '. Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }
};
