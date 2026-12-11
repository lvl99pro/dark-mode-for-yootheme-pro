<?php
/**
 * Runs when the plugin is deleted in Plugins → Installed Plugins (not on deactivation): removes the
 * plugin's option and the sheets it captured. YOOtheme's own files are never touched.
 */

defined('WP_UNINSTALL_PLUGIN') || exit();

delete_option('darkmode');

$dir = wp_upload_dir(null, false)['basedir'] . '/darkmode';

// Fixed file names written by SheetStore (theme.{id}.alt[.diff][.rtl].css); nothing else is removed.
foreach (glob($dir . '/theme.*.alt*.css') ?: [] as $file) {
    // nosemgrep: php.lang.security.unlink-use.unlink-use -- glob of a fixed pattern in the plugin's own directory
    unlink($file);
}

if (is_dir($dir) && !(new FilesystemIterator($dir))->valid()) {
    rmdir($dir);
}
