<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Markup of the toggle element, from its builder props. Pure PHP so it can be unit-tested.
 * Icons are the plugin's own SVGs (UIkit has no sun/moon icons).
 *
 * - icon: one <button>; toggle.js cycles light → dark → auto and keeps aria-label current.
 * - segmented: role="radiogroup" with three role="radio" buttons, roving tabindex, arrow keys.
 * - Without "Auto" ($auto false): only light and dark are offered; the toggle reflects the scheme
 *   actually shown (a visitor who has not chosen yet still follows the operating system).
 */
final class Toggle
{
    public const PREFS = ['light', 'dark', 'auto'];

    private const ICONS = [
        'light' => '<svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="3.5" fill="none" stroke="currentColor" stroke-width="1.2"/><path d="M10 1.5v2.5M10 16v2.5M1.5 10H4M16 10h2.5M4 4l1.8 1.8M14.2 14.2L16 16M4 16l1.8-1.8M14.2 5.8L16 4" stroke="currentColor" stroke-width="1.2" stroke-linecap="round"/></svg>',
        'dark' => '<svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><path d="M15.5 12.6A6.5 6.5 0 0 1 7.4 4.5a6.5 6.5 0 1 0 8.1 8.1z" fill="none" stroke="currentColor" stroke-width="1.2" stroke-linejoin="round"/></svg>',
        'auto' => '<svg width="20" height="20" viewBox="0 0 20 20" aria-hidden="true" focusable="false"><circle cx="10" cy="10" r="7" fill="none" stroke="currentColor" stroke-width="1.2"/><path d="M10 3a7 7 0 0 1 0 14z" fill="currentColor"/></svg>',
    ];

    /** @param array<string, string> $labels pref => label, plus 'group' */
    private function __construct(
        public readonly string $variant,
        public readonly bool $showLabels,
        public readonly array $labels,
        public readonly bool $auto = true,
    ) {}

    /** @return list<string> the preferences this toggle offers */
    public function prefs(): array
    {
        return $this->auto ? self::PREFS : ['light', 'dark'];
    }

    /** @param array<string, mixed> $props */
    public static function fromProps(array $props): self
    {
        $text = static fn(string $key, string $default): string => is_string($props[$key] ?? null) && trim($props[$key]) !== '' ? trim($props[$key]) : $default;

        return new self(
            ($props['variant'] ?? 'icon') === 'segmented' ? 'segmented' : 'icon',
            ($props['show_labels'] ?? true) !== false,
            [
                'group' => $text('label_group', 'Color scheme'),
                'light' => $text('label_light', 'Light'),
                'dark' => $text('label_dark', 'Dark'),
                'auto' => $text('label_auto', 'Auto'),
            ],
            ($props['show_auto'] ?? true) !== false,
        );
    }

    public function markup(): string
    {
        return $this->variant === 'segmented' ? $this->segmented() : $this->iconButton();
    }

    private function iconButton(): string
    {
        // All three icons are present; CSS shows the one for html[data-color-scheme-pref].
        $icons = '';
        foreach ($this->prefs() as $pref) {
            $icons .= sprintf('<span class="darkmode-toggle__icon darkmode-toggle__icon--%s">%s</span>', $pref, self::ICONS[$pref]);
        }

        return sprintf(
            '<button type="button" class="uk-icon-button darkmode-toggle__button" data-darkmode-cycle%4$s aria-label="%1$s" title="%1$s"%2$s>%3$s</button>',
            self::e($this->labels['group']),
            $this->labelData(),
            $icons,
            $this->auto ? '' : ' data-darkmode-scheme-only',
        );
    }

    private function segmented(): string
    {
        $buttons = '';
        foreach ($this->prefs() as $i => $pref) {
            $label = self::e($this->labels[$pref]);
            $buttons .= sprintf(
                '<button type="button" role="radio" aria-checked="false" tabindex="%s" class="uk-button uk-button-default uk-button-small darkmode-toggle__option" data-darkmode-pref="%s"%s>%s%s</button>',
                $i === 0 ? '0' : '-1',
                $pref,
                $this->showLabels ? '' : sprintf(' aria-label="%1$s" title="%1$s"', $label),
                self::ICONS[$pref],
                $this->showLabels ? '<span class="darkmode-toggle__label">' . $label . '</span>' : '',
            );
        }

        return sprintf('<div class="uk-button-group" role="radiogroup" aria-label="%s">%s</div>', self::e($this->labels['group']), $buttons);
    }

    /** Labels for toggle.js, which rebuilds the icon button's aria-label as "Group: Current". */
    private function labelData(): string
    {
        $out = '';
        foreach (['group', ...$this->prefs()] as $key) {
            $out .= sprintf(' data-label-%s="%s"', $key, self::e($this->labels[$key]));
        }

        return $out;
    }

    private static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}
