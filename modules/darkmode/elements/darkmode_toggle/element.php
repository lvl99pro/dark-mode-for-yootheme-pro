<?php

declare(strict_types=1);

namespace YOOtheme;

use DarkMode\Assets;
use DarkMode\Platform;
use DarkMode\Runtime;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

return [
    'name' => 'darkmode_toggle',
    'title' => 'Color Scheme Toggle',
    'group' => 'yoolab',
    'icon' => '${url:images/icon.svg}',
    'iconSmall' => '${url:images/iconSmall.svg}',
    'element' => true,
    'width' => 500,
    'defaults' => [
        'variant' => 'icon',
        'show_labels' => true,
        'show_auto' => true,
        'label_group' => 'Color scheme',
        'label_light' => 'Light',
        'label_dark' => 'Dark',
        'label_auto' => 'Auto',
        // Same default spacing as YOOtheme's native elements.
        'margin_top' => 'default',
        'margin_bottom' => 'default',
    ],
    'placeholder' => [],
    'templates' => [
        'render' => __DIR__ . '/templates/template.php',
        'content' => __DIR__ . '/templates/content.php',
    ],
    'transforms' => [
        // Builder nodes are decoded JSON, i.e. stdClass.
        'render' => function (\stdClass $node, array $params): ?bool {
            $config = app(Config::class);
            $isCustomizer = (bool) $config->get('app.isCustomizer');
            $active = Runtime::activeState(app(Platform::class), (int) $config->get('theme.id')) !== null;

            // No alternate scheme captured: nothing to switch, so the site shows no toggle. The
            // customizer still shows it, with a note, so it can be placed and styled.
            if (!$active && !$isCustomizer) {
                return false;
            }

            $node->props['darkmode_inactive'] = !$active;
            Assets::register(app(Metadata::class), Path::get('../../assets', __DIR__));

            return null;
        },
    ],
    'fields' => [
        'variant' => [
            'label' => 'Style',
            'description' => 'An icon button that cycles through the schemes, or buttons side by side.',
            'type' => 'select',
            'options' => [
                'Icon button' => 'icon',
                'Three buttons' => 'segmented',
            ],
        ],
        'show_labels' => [
            'label' => 'Labels',
            'description' => 'Show the text next to the icons (three-button style only). Screen readers always get the labels.',
            'type' => 'checkbox',
            'text' => 'Show labels',
            'enable' => 'variant == "segmented"',
        ],
        'show_auto' => [
            'label' => 'Auto',
            'description' => '"Auto" follows the visitor\'s operating system setting. Without it the toggle offers light and dark only; visitors who have not chosen yet still follow their system.',
            'type' => 'checkbox',
            'text' => 'Offer Auto',
        ],
        'label_group' => [
            'label' => 'Accessible name',
            'description' => 'Announced by screen readers, for example "Color scheme".',
        ],
        'label_light' => ['label' => 'Light label'],
        'label_dark' => ['label' => 'Dark label'],
        'label_auto' => [
            'label' => 'Auto label',
            'description' => '"Auto" follows the visitor\'s operating system setting.',
            'enable' => 'show_auto',
        ],
        // Standard builder fields, as in YOOtheme's own elements (spacing, alignment, visibility…).
        'position' => '${builder.position}',
        'position_left' => '${builder.position_left}',
        'position_right' => '${builder.position_right}',
        'position_top' => '${builder.position_top}',
        'position_bottom' => '${builder.position_bottom}',
        'position_z_index' => '${builder.position_z_index}',
        'blend' => '${builder.blend}',
        'margin_top' => '${builder.margin_top}',
        'margin_bottom' => '${builder.margin_bottom}',
        'maxwidth' => '${builder.maxwidth}',
        'maxwidth_breakpoint' => '${builder.maxwidth_breakpoint}',
        'block_align' => '${builder.block_align}',
        'block_align_breakpoint' => '${builder.block_align_breakpoint}',
        'block_align_fallback' => '${builder.block_align_fallback}',
        'animation' => '${builder.animation}',
        '_parallax_button' => '${builder._parallax_button}',
        'visibility' => '${builder.visibility}',
        'name' => '${builder.name}',
        'status' => '${builder.status}',
        'source' => '${builder.source}',
        'id' => '${builder.id}',
        'attributes' => '${builder.attrs}',
        'transform' => '${builder.transform}',
        'class' => '${builder.cls}',
    ],
    'fieldset' => [
        'default' => [
            'type' => 'tabs',
            'fields' => [
                [
                    'title' => 'Settings',
                    'fields' => [
                        [
                            'label' => 'Toggle',
                            'type' => 'group',
                            'divider' => true,
                            'fields' => ['variant', 'show_auto', 'show_labels'],
                        ],
                        [
                            'label' => 'General',
                            'type' => 'group',
                            'fields' => [
                                'position',
                                'position_left',
                                'position_right',
                                'position_top',
                                'position_bottom',
                                'position_z_index',
                                'blend',
                                'margin_top',
                                'margin_bottom',
                                'maxwidth',
                                'maxwidth_breakpoint',
                                'block_align',
                                'block_align_breakpoint',
                                'block_align_fallback',
                                'animation',
                                '_parallax_button',
                                'visibility',
                            ],
                        ],
                    ],
                ],
                [
                    'title' => 'Labels',
                    'fields' => ['label_group', 'label_light', 'label_dark', 'label_auto'],
                ],
                '${builder.advanced}',
            ],
        ],
    ],
];
