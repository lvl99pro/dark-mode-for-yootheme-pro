<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\Platform;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

return [
    'services' => [
        Platform::class => WordpressPlatform::class,
    ],

    'actions' => [
        'admin_menu' => [SettingsPage::class => '@addMenu'],
        'admin_post_yoolab_darkmode_capture' => [SettingsPage::class => '@capture'],
        'admin_post_yoolab_darkmode_generate' => [SettingsPage::class => '@generate'],
        'admin_post_yoolab_darkmode_lightweight' => [SettingsPage::class => '@lightweight'],
        'admin_post_yoolab_darkmode_remove' => [SettingsPage::class => '@remove'],
        // Inline head script with the CSP nonce hooks of WordPress (see HeadScript).
        'wp_head' => [HeadScript::class => ['@print', 9]],
        // Native header option: before YOOtheme's own dynamic_sidebar_after listener (10).
        'dynamic_sidebar_after' => [HeaderItem::class => ['@append', 9]],
    ],

    'filters' => [
        'is_active_sidebar' => [HeaderItem::class => ['@isActive', 10, 2]],
    ],
];
