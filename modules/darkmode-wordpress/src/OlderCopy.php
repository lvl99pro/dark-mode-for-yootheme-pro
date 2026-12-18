<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

/**
 * Migration from the older plugin folders. The plugin installed into wp-content/plugins/darkmode up
 * to 0.9.0 and into dark-mode-for-yootheme-pro from 0.10.0 to 0.10.3; it now uses its wordpress.org
 * slug, so WordPress sees an older copy as a second plugin. Deleting that copy runs its uninstall.php,
 * which removes the option and the captured sheets this copy reads: they are set aside before that
 * uninstall and put back right after (`deleted_plugin`, or at `shutdown` when no deletion follows,
 * e.g. `wp plugin uninstall --skip-delete`).
 *
 * Only while this copy is active: WordPress does not load an inactive plugin, so the readme, the
 * upgrade notice and the admin notice all say to activate this copy before deleting the older one.
 *
 * Named OlderCopy, not LegacyCopy: the 0.10.x copies load a DarkMode\Wordpress\LegacyCopy from their
 * own folder, and two class declarations of one name in one request are a fatal error.
 */
final class OlderCopy
{
    /** Main files of the older copies, oldest first. */
    public const PLUGINS = [
        'darkmode/darkmode.php',
        'dark-mode-for-yootheme-pro/dark-mode-for-yootheme-pro.php',
    ];

    /** @var array{plugin: string, option: mixed, files: array<string, string>}|null */
    private static ?array $kept = null;

    /** The older copy that is active on this site or network-wide, if any. */
    public static function active(): ?string
    {
        $site = (array) get_option('active_plugins', []);
        $network = is_multisite() ? (array) get_site_option('active_sitewide_plugins', []) : [];

        foreach (self::PLUGINS as $plugin) {
            if (in_array($plugin, $site, true) || isset($network[$plugin])) {
                return $plugin;
            }
        }

        return null;
    }

    public static function keepDataWhenDeleted(): void
    {
        add_action('pre_uninstall_plugin', [self::class, 'setAside'], 10, 1);
        add_action('deleted_plugin', [self::class, 'putBack'], 10, 1);
    }

    /** `shutdown` fallback: puts the data back when the uninstall ran without a deletion. */
    public static function putBackOnShutdown(): void
    {
        if (self::$kept !== null) {
            self::putBack(self::$kept['plugin']);
        }
    }

    /** @param string $plugin */
    public static function setAside($plugin): void
    {
        // WP-CLI's `plugin uninstall` runs the uninstall twice: keep the first, untouched copy.
        if (!in_array($plugin, self::PLUGINS, true) || self::$kept !== null) {
            return;
        }

        $files = [];
        // Fixed file names written by SheetStore (theme.{id}.alt[.diff][.rtl].css), as in uninstall.php.
        foreach (glob(self::dir() . '/theme.*.alt*.css') ?: [] as $file) {
            $files[basename($file)] = (string) file_get_contents($file);
        }
        // Moving the option to its new name first leaves the old uninstall nothing to delete.
        self::$kept = ['plugin' => $plugin, 'option' => WordpressPlatform::stored(), 'files' => $files];
        add_action('shutdown', [self::class, 'putBackOnShutdown'], 10, 0);
    }

    /** @param string $plugin */
    public static function putBack($plugin): void
    {
        if (self::$kept === null || $plugin !== self::$kept['plugin']) {
            return;
        }
        $kept = self::$kept;
        self::$kept = null;

        if ($kept['option'] !== null && $kept['option'] !== []) {
            update_option(WordpressPlatform::OPTION, $kept['option'], true);
        }
        $failed = [];
        if ($kept['files'] !== [] && !wp_mkdir_p(self::dir())) {
            $failed = array_keys($kept['files']);
        } else {
            foreach ($kept['files'] as $name => $css) {
                if (!self::write(self::dir() . '/' . $name, $css)) {
                    $failed[] = $name;
                }
            }
        }

        if ($failed !== []) {
            WordpressPlatform::write('ERROR', 'legacy_copy_data_lost', ['copy' => $kept['plugin'], 'files' => count($kept['files']), 'failed' => implode(',', $failed)]);

            return;
        }
        WordpressPlatform::write('INFO', 'legacy_copy_data_kept', ['copy' => $kept['plugin'], 'files' => count($kept['files'])]);
    }

    /** Same pattern as SheetStore: write a temporary file, then rename it into place. */
    private static function write(string $path, string $contents): bool
    {
        $tmp = $path . '.' . bin2hex(random_bytes(6)) . '.tmp';
        if (@file_put_contents($tmp, $contents) !== strlen($contents)) {
            @unlink($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- our own temporary file

            return false;
        }
        if (!@rename($tmp, $path)) { // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- atomic replace, as in SheetStore
            @unlink($tmp); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- our own temporary file

            return false;
        }

        return true;
    }

    public static function notice(): void
    {
        $plugin = self::active();
        if ($plugin === null || !current_user_can('activate_plugins')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html(sprintf(
                /* translators: %s: folder name of the older copy of the plugin */
                __('Yoolab Dark Mode for YOOtheme Pro: an older copy of this plugin (folder "%s") is still active, so this copy waits. Keep this copy active, deactivate the older copy, then delete it: your schemes and settings are kept.', 'yoolab-dark-mode-for-yootheme-pro'),
                dirname($plugin),
            )),
        );
    }

    private static function dir(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/darkmode';
    }
}
