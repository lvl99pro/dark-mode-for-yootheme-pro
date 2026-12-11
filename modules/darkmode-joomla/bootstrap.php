<?php

declare(strict_types=1);

namespace DarkMode\Joomla;

use DarkMode\Platform;

return [
    'services' => [
        Platform::class => JoomlaPlatform::class,
    ],
];
