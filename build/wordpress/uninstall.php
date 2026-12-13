<?php
/**
 * Runs when the plugin is deleted in Plugins → Installed Plugins (not on deactivation): removes the
 * plugin's option and the sheets it captured. YOOtheme's own files are never touched.
 */

defined('WP_UNINSTALL_PLUGIN') || exit();

delete_option('darkmode');

$darkmode_dir = wp_upload_dir(null, false)['basedir'] . '/darkmode';

// Fixed file names written by SheetStore (theme.{id}.alt[.diff][.rtl].css); nothing else is removed.
foreach (glob($darkmode_dir . '/theme.*.alt*.css') ?: [] as $darkmode_file) {
    wp_delete_file($darkmode_file);
}

if (is_dir($darkmode_dir) && !(new FilesystemIterator($darkmode_dir))->valid()) {
    rmdir($darkmode_dir); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- the plugin's own, now empty, upload dir
}
