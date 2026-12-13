<?php

declare(strict_types=1);

namespace DarkMode;

use YOOtheme\Builder;
use YOOtheme\Path;
use YOOtheme\View;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

return [
    'routes' => [
        ['post', '/darkmode/capture', [CustomizerCapture::class, 'capture']],
        ['post', '/darkmode/generate', [CustomizerCapture::class, 'generate']],
        ['post', '/darkmode/contrast', [CustomizerCapture::class, 'contrast']],
    ],

    'events' => [
        // After YOOtheme's LoadThemeHead (-10), which registers style:theme.
        'theme.head' => [Listener\LoadHead::class => ['@handle', -20]],
        'customizer.init' => [
            CustomizerCapture::class => '@handle',
            // After YOOtheme's LoadCustomizerData (0), which loads the Header and Mobile panels.
            Listener\LoadHeaderFields::class => ['@handle', -5],
        ],
        // Per-element dark images; both listeners are no-ops below YOOtheme Pro 5.0.53.
        'builder.type' => [Listener\LoadDarkImages::class => '@type'],
        // Before YOOtheme's own image listeners (30…0), so the final markup comes back to us.
        'html.image' => [Listener\LoadDarkImages::class => ['@image', 40]],
    ],

    'extend' => [
        Builder::class => function (Builder $builder): void {
            $builder->addTypePath(Path::get('./elements/*/element.php', __DIR__));
        },
        // Tracks which element is rendering, for per-element dark images (DarkImages::loader).
        View::class => function (View $view): void {
            $view->addLoader([DarkImages::class, 'loader']);
        },
    ],
];
