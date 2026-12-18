<?php
/**
 * Runs when the plugin is deleted in Plugins → Installed Plugins (not on deactivation): removes the
 * plugin's option and the sheets it captured, on every site of a multisite network. YOOtheme's own
 * files are never touched.
 *
 * An older copy in the "darkmode" (0.9.0 and earlier) or "dark-mode-for-yootheme-pro" (0.10.x) folder
 * reads the same option and files: while one is still installed nothing is removed, so deleting this
 * copy never breaks the one still in use.
 */

defined('WP_UNINSTALL_PLUGIN') || exit();

if (is_file(WP_PLUGIN_DIR . '/darkmode/darkmode.php') || is_file(WP_PLUGIN_DIR . '/dark-mode-for-yootheme-pro/dark-mode-for-yootheme-pro.php')) {
    return;
}

// A closure, not a named function: WP-CLI includes this file twice in one process.
$darkmode_uninstall = static function (): void {
    delete_option('yoolab_darkmode');
    // The 0.10.1 name, when it was never moved: only if it holds this plugin's state.
    $darkmode_legacy = get_option('darkmode', null);
    if (is_array($darkmode_legacy) && isset($darkmode_legacy['alt_hash'], $darkmode_legacy['theme_id'])) {
        delete_option('darkmode');
    }

    $dir = wp_upload_dir(null, false)['basedir'] . '/darkmode';

    // Fixed file names written by SheetStore (theme.{id}.alt[.diff][.rtl].css); nothing else is removed.
    foreach (glob($dir . '/theme.*.alt*.css') ?: [] as $file) {
        wp_delete_file($file);
    }

    if (is_dir($dir) && !(new FilesystemIterator($dir))->valid()) {
        rmdir($dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own, now empty, upload dir
    }
};

if (!is_multisite()) {
    $darkmode_uninstall();

    return;
}

foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $darkmode_site) {
    switch_to_blog((int) $darkmode_site);
    $darkmode_uninstall();
    restore_current_blog();
}
