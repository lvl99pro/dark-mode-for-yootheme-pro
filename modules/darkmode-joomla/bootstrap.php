<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\Platform;

return [
    'services' => [
        Platform::class => JoomlaPlatform::class,
    ],

    'actions' => [
        // Native header option: before YOOtheme's own LoadModules (-10); Joomla actions run higher first.
        'onAfterCleanModuleList' => [HeaderModules::class => ['@handle', 0]],
    ],
];
