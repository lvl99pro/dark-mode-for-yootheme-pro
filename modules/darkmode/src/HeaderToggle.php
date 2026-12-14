<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Native header option (prototype): "Color Scheme Toggle" in the customizer's Layout → Header and
 * Layout → Mobile panels, with the same position values YOOtheme uses for its own header items
 * (`<position>:start|end`, e.g. `navbar:end`). CMS-neutral: the CMS adapters ask where to render
 * and get the markup from here.
 */
final class HeaderToggle
{
    public const DESKTOP = 'header.darkmode_toggle';

    public const MOBILE = 'mobile.header.darkmode_toggle';

    /** Checkbox, unset by default: a never-saved option must mean "Auto offered". */
    public const NO_AUTO = 'header.darkmode_toggle_no_auto';

    /** @var array<string, string> label => value, desktop (the toolbar exists on desktop only) */
    private const DESKTOP_POSITIONS = [
        'Hide' => '',
        'Toolbar Left Start' => 'toolbar-left:start',
        'Toolbar Left End' => 'toolbar-left:end',
        'Toolbar Right Start' => 'toolbar-right:start',
        'Toolbar Right End' => 'toolbar-right:end',
        'Navbar Start' => 'navbar:start',
        'Navbar End' => 'navbar:end',
        'Header Start' => 'header:start',
        'Header End' => 'header:end',
        'Dialog Start' => 'dialog:start',
        'Dialog End' => 'dialog:end',
    ];

    /** @var array<string, string> */
    private const MOBILE_POSITIONS = [
        'Hide' => '',
        'Navbar Start' => 'navbar-mobile:start',
        'Navbar End' => 'navbar-mobile:end',
        'Header Start' => 'header-mobile:start',
        'Header End' => 'header-mobile:end',
        'Dialog Start' => 'dialog-mobile:start',
        'Dialog End' => 'dialog-mobile:end',
    ];

    /**
     * Inserts the fields into a customizer panel's field map, right after YOOtheme's social-icon
     * fields (or at the end when those are missing).
     *
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function addFields(array $fields, bool $mobile): array
    {
        $ours = $mobile
            ? [self::MOBILE => [
                'label' => 'Color Scheme Toggle',
                'description' => 'Select where the mobile header shows the light/dark toggle (Dark Mode plugin).',
                'type' => 'select',
                'options' => self::MOBILE_POSITIONS,
                'show' => 'mobile.breakpoint',
            ]]
            : [
                self::DESKTOP => [
                    'label' => 'Color Scheme Toggle',
                    'description' => 'Select where the header shows the light/dark toggle (Dark Mode plugin).',
                    'type' => 'select',
                    'options' => self::DESKTOP_POSITIONS,
                ],
                self::NO_AUTO => [
                    'type' => 'checkbox',
                    'text' => 'Light and dark only (no Auto)',
                    'description' => 'Auto follows the visitor\'s operating system. Also applies to the mobile header toggle.',
                    'enable' => self::DESKTOP . ' || ' . self::MOBILE,
                ],
            ];

        if (isset($fields[array_key_first($ours)])) {
            return $fields;
        }

        $prefix = $mobile ? 'mobile.header.social' : 'header.social';
        $after = null;
        foreach (array_keys($fields) as $key) {
            if (str_starts_with((string) $key, $prefix)) {
                $after = $key;
            }
        }

        if ($after === null) {
            return $fields + $ours;
        }

        $out = [];
        foreach ($fields as $key => $value) {
            $out[$key] = $value;
            if ($key === $after) {
                $out += $ours;
            }
        }

        return $out;
    }

    /**
     * Where the toggle goes for a sidebar/module position, from the theme config values.
     *
     * @param mixed $desktop value of ~theme.header.darkmode_toggle
     * @param mixed $mobile value of ~theme.mobile.header.darkmode_toggle
     * @return 'start'|'end'|null
     */
    public static function placement(string $position, mixed $desktop, mixed $mobile): ?string
    {
        foreach ([$desktop, $mobile] as $value) {
            if (!is_string($value) || !str_contains($value, ':')) {
                continue;
            }
            [$pos, $edge] = explode(':', $value, 2);
            if ($pos === $position && in_array($edge, ['start', 'end'], true)) {
                return $edge;
            }
        }

        return null;
    }

    /**
     * Every configured placement, desktop first (Joomla walks the config, WordPress asks per sidebar).
     *
     * @return list<array{0: string, 1: 'start'|'end'}> [position, edge]
     */
    public static function placements(mixed $desktop, mixed $mobile): array
    {
        $out = [];
        foreach ([$desktop, $mobile] as $value) {
            $position = is_string($value) ? explode(':', $value, 2)[0] : '';
            if ($position !== '' && ($edge = self::placement($position, $value, null)) !== null) {
                $out[] = [$position, $edge];
            }
        }

        return $out;
    }

    /**
     * Places the toggle in a header position's item list, the same way on WordPress and Joomla:
     * "start" = right after the position's menu items at the head of the list (YOOtheme puts the
     * logo and the location menu in front of them on WordPress; on Joomla the menu is a module),
     * "end" = after the widgets/modules. YOOtheme then adds its own search, social and dialog
     * items around them (its "start" ones first, its "end" ones last), and counts the toggle as one
     * item in split and push indexes, exactly like those.
     *
     * @param list<object> $items the whole list (Joomla: every position, in order)
     * @param 'start'|'end' $edge
     * @param callable(object): bool $inPosition
     * @param callable(object): bool $isMenu
     * @return list<object>
     */
    public static function insert(array $items, object $item, string $edge, callable $inPosition, callable $isMenu): array
    {
        $at = null;
        foreach ($items as $i => $current) {
            if (!$inPosition($current)) {
                continue;
            }
            if ($edge === 'end') {
                $at = $i + 1;
            } elseif ($isMenu($current)) {
                $at = $i + 1;
            } else {
                $at ??= $i;
                break;
            }
        }
        // No item in the position yet: start goes in front, end at the back.
        $at ??= $edge === 'start' ? 0 : count($items);
        array_splice($items, $at, 0, [$item]);

        return $items;
    }

    /**
     * null = render nothing (no alternate scheme and not in the customizer); otherwise whether the
     * toggle is visible right away (customizer preview) or revealed by toggle.js (site).
     */
    public static function visibility(bool $active, bool $customizer): ?bool
    {
        return $active || $customizer ? $customizer : null;
    }

    /**
     * The toggle markup for a header item. Hidden on the site until toggle.js runs (as the element).
     */
    public static function markup(mixed $noAuto, bool $visible): string
    {
        $toggle = Toggle::fromProps(['variant' => 'icon', 'show_auto' => !in_array($noAuto, [true, 1, '1', 'true'], true)]);

        return sprintf(
            '<div class="darkmode-toggle darkmode-toggle--icon darkmode-toggle--header" data-darkmode-toggle="icon"%s>%s</div>',
            $visible ? '' : ' hidden',
            $toggle->markup(),
        );
    }
}
