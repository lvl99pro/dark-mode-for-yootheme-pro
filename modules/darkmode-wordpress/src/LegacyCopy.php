<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

/**
 * Migration from the old plugin folder. Up to 0.9.0 the plugin installed into
 * wp-content/plugins/darkmode; it now uses its wordpress.org slug, so WordPress sees the old copy as a
 * second plugin. Deleting that copy runs its uninstall.php, which removes the option and the captured
 * sheets this copy reads: they are set aside before that uninstall and put back right after.
 */
final class LegacyCopy
{
    public const PLUGIN = 'darkmode/darkmode.php';

    /** @var array{option: mixed, files: array<string, string>}|null */
    private static ?array $kept = null;

    public static function isActive(): bool
    {
        if (in_array(self::PLUGIN, (array) get_option('active_plugins', []), true)) {
            return true;
        }

        return is_multisite() && isset(((array) get_site_option('active_sitewide_plugins', []))[self::PLUGIN]);
    }

    public static function keepDataWhenDeleted(): void
    {
        add_action('pre_uninstall_plugin', [self::class, 'setAside'], 10, 1);
        add_action('deleted_plugin', [self::class, 'putBack'], 10, 1);
    }

    /** @param string $plugin */
    public static function setAside($plugin): void
    {
        // WP-CLI's `plugin uninstall` runs the uninstall twice: keep the first, untouched copy.
        if ($plugin !== self::PLUGIN || self::$kept !== null) {
            return;
        }

        $files = [];
        // Fixed file names written by SheetStore (theme.{id}.alt[.diff][.rtl].css), as in uninstall.php.
        foreach (glob(self::dir() . '/theme.*.alt*.css') ?: [] as $file) {
            $files[basename($file)] = (string) file_get_contents($file);
        }
        self::$kept = ['option' => get_option(WordpressPlatform::OPTION, null), 'files' => $files];
    }

    /** @param string $plugin */
    public static function putBack($plugin): void
    {
        if ($plugin !== self::PLUGIN || self::$kept === null) {
            return;
        }
        $kept = self::$kept;
        self::$kept = null;

        if ($kept['option'] !== null) {
            update_option(WordpressPlatform::OPTION, $kept['option'], true);
        }
        if ($kept['files'] !== [] && wp_mkdir_p(self::dir())) {
            foreach ($kept['files'] as $name => $css) {
                file_put_contents(self::dir() . '/' . $name, $css);
            }
        }
        error_log((string) json_encode(['plugin' => 'darkmode', 'level' => 'INFO', 'event' => 'legacy_copy_data_kept', 'files' => count($kept['files'])], JSON_UNESCAPED_SLASHES)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one structured JSON event per line, no secrets or personal data
    }

    public static function notice(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Dark Mode for YOOtheme Pro: an older copy of this plugin (folder "darkmode") is still active, so this copy waits. Deactivate the older copy, then delete it: your schemes and settings are kept.', 'dark-mode-for-yootheme-pro'),
        );
    }

    private static function dir(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/darkmode';
    }
}
