<?php
/**
 * Plugin Name: Dark Mode for YOOtheme Pro
 * Description: Flash-free light/dark scheme switching for YOOtheme Pro, using a second style designed in the YOOtheme customizer.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * License URI: https://opensource.org/license/mit
 * Text Domain: dark-mode-for-yootheme-pro
 * Requires at least: 6.4
 * Requires PHP: 8.3
 */

defined('ABSPATH') || exit();

use DarkMode\Wordpress\LegacyCopy;
use YOOtheme\Application;

// Loaded by path, not by the autoloader: it must work while YOOtheme Pro is inactive, and an older
// copy of this plugin (folder "darkmode", 0.9.0 and earlier) has no class of that name to clash with.
require_once __DIR__ . '/modules/darkmode-wordpress/src/LegacyCopy.php';

LegacyCopy::keepDataWhenDeleted();

// Both copies must never run at once (same classes, same hooks): this one waits until the old one is
// deactivated, and says so in the admin.
if (LegacyCopy::isActive()) {
    add_action('admin_notices', [LegacyCopy::class, 'notice']);

    return;
}

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        return;
    }

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
}, 20);
