<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\Platform;

return [
    'services' => [
        Platform::class => WordpressPlatform::class,
    ],

    'actions' => [
        'admin_menu' => [SettingsPage::class => '@addMenu'],
        'admin_post_darkmode_capture' => [SettingsPage::class => '@capture'],
        'admin_post_darkmode_generate' => [SettingsPage::class => '@generate'],
        'admin_post_darkmode_lightweight' => [SettingsPage::class => '@lightweight'],
        'admin_post_darkmode_remove' => [SettingsPage::class => '@remove'],
    ],
];
