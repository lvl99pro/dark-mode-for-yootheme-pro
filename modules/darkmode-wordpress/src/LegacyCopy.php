<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

/**
 * Migration from the old plugin folder. Up to 0.9.0 the plugin installed into
 * wp-content/plugins/darkmode; it now uses its wordpress.org slug, so WordPress sees the old copy as a
 * second plugin. Deleting that copy runs its uninstall.php, which removes the option and the captured
 * sheets this copy reads: they are set aside before that uninstall and put back right after
 * (`deleted_plugin`, or at `shutdown` when no deletion follows, e.g. `wp plugin uninstall --skip-delete`).
 *
 * Only while this copy is active: WordPress does not load an inactive plugin, so the readme, the
 * upgrade notice and the admin notice all say to activate this copy before deleting the old one.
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

    /** `shutdown` fallback: puts the data back when the uninstall ran without a deletion. */
    public static function putBackOnShutdown(): void
    {
        self::putBack(self::PLUGIN);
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
        add_action('shutdown', [self::class, 'putBackOnShutdown'], 10, 0);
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
            self::log('ERROR', 'legacy_copy_data_lost', ['files' => count($kept['files']), 'failed' => implode(',', $failed)]);

            return;
        }
        self::log('INFO', 'legacy_copy_data_kept', ['files' => count($kept['files'])]);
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

    /** @param array<string, scalar> $fields */
    private static function log(string $level, string $event, array $fields): void
    {
        error_log((string) json_encode(['plugin' => 'darkmode', 'level' => $level, 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one structured JSON event per line, no secrets or personal data
    }

    public static function notice(): void
    {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html__('Dark Mode for YOOtheme Pro: an older copy of this plugin (folder "darkmode") is still active, so this copy waits. Keep this copy active, deactivate the older copy, then delete it: your schemes and settings are kept.', 'dark-mode-for-yootheme-pro'),
        );
    }

    private static function dir(): string
    {
        return wp_upload_dir(null, false)['basedir'] . '/darkmode';
    }
}
