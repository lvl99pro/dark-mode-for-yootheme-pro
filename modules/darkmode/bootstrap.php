<?php

declare(strict_types=1);

namespace DarkMode;

use YOOtheme\Builder;
use YOOtheme\Path;

return [
    'routes' => [
        ['post', '/darkmode/capture', [CustomizerCapture::class, 'capture']],
        ['post', '/darkmode/generate', [CustomizerCapture::class, 'generate']],
        ['post', '/darkmode/contrast', [CustomizerCapture::class, 'contrast']],
    ],

    'events' => [
        // After YOOtheme's LoadThemeHead (-10), which registers style:theme.
        'theme.head' => [Listener\LoadHead::class => ['@handle', -20]],
        'customizer.init' => [CustomizerCapture::class => '@handle'],
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addTypePath(Path::get('./elements/*/element.php', __DIR__));
        },
    ],
];
