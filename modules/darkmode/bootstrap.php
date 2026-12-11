<?php

declare(strict_types=1);

namespace DarkMode;

use YOOtheme\Builder;
use YOOtheme\Path;

return [
    'events' => [
        // After YOOtheme's LoadThemeHead (-10), which registers style:theme.
        'theme.head' => [Listener\LoadHead::class => ['@handle', -20]],
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addTypePath(Path::get('./elements/*/element.php', __DIR__));
        },
    ],
];
