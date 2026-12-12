<?php
/**
 * Plugin Name: Dark Mode for YOOtheme Pro
 * Description: Flash-free light/dark scheme switching for YOOtheme Pro, using a second style designed in the YOOtheme customizer.
 * Version: {{VERSION}}
 * Author: Lucas C.S.
 * Author URI: https://github.com/lucascouts
 * License: MIT
 * Text Domain: darkmode
 * Requires at least: 6.4
 * Requires PHP: 8.1
 */

defined('ABSPATH') || exit();

use YOOtheme\Application;

// Based on the YOOtheme Starter Plugin entry file (MIT, see NOTICE).
add_action('after_setup_theme', function () {
    // YOOtheme Pro is not the active theme: stay inert.
    if (!class_exists(Application::class, false)) {
        return;
    }

    require __DIR__ . '/vendor/autoload.php';

    Application::getInstance()->load(__DIR__ . '/modules/*/bootstrap.php');
}, 20);
