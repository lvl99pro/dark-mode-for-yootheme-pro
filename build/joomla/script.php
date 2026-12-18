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
     * Refuses to install below the floor. The plugin's own code targets PHP 8.3 and
     * would break every request with a parse error; this file keeps to syntax older PHP can read.
     */
    public function preflight(string $type, InstallerAdapter $adapter): bool
    {
        if ($type === 'uninstall') {
            return true;
        }

        $problems = [];
        if (PHP_VERSION_ID < 80300) {
            $problems[] = 'PHP 8.3 or newer (this site runs ' . PHP_VERSION . ')';
        }
        // 5.4 is the oldest Joomla branch still supported; services/provider.php needs 5.3+.
        // The patch floors are the releases that fixed the critical 2026 core advisories
        // (CVE-2026-123214, -127297, -129393 in 5.4.11 / 6.2.1; CVE-2026-133347 in 5.4.12 / 6.2.2).
        $minimum = version_compare(JVERSION, '6.0', '>=') ? '6.2.2' : '5.4.12';
        if (version_compare(JVERSION, $minimum, '<')) {
            $problems[] = 'Joomla ' . $minimum . ' or newer (this site runs ' . JVERSION . ')';
        }
        if ($problems === []) {
            return true;
        }

        Factory::getApplication()->enqueueMessage(
            htmlspecialchars('Yoolab Dark Mode for YOOtheme Pro needs ' . implode(' and ', $problems) . '. Nothing was installed.', ENT_QUOTES, 'UTF-8'),
            'error',
        );

        return false;
    }

    public function postflight(string $type, InstallerAdapter $adapter): bool
    {
        return true;
    }
};
