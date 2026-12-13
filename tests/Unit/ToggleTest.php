<?php

declare(strict_types=1);

use DarkMode\Toggle;

describe('Toggle', function () {
    it('defaults to an icon button with all three icons and English labels', function () {
        $t = Toggle::fromProps([]);
        $html = $t->markup();

        expect($t->variant)->toBe('icon')
            ->and($html)->toContain('<button type="button"')
            ->and($html)->toContain('data-darkmode-cycle')
            ->and($html)->toContain('aria-label="Color scheme"')
            ->and($html)->toContain('data-label-dark="Dark"')
            ->and(substr_count($html, 'darkmode-toggle__icon--'))->toBe(3)
            ->and(substr_count($html, 'aria-hidden="true"'))->toBe(3);
    });

    it('renders a radiogroup with one tabbable radio', function () {
        $html = Toggle::fromProps(['variant' => 'segmented'])->markup();

        expect($html)->toContain('role="radiogroup" aria-label="Color scheme"')
            ->and(substr_count($html, 'role="radio"'))->toBe(3)
            ->and(substr_count($html, 'tabindex="0"'))->toBe(1)
            ->and($html)->toContain('<span class="darkmode-toggle__label">Auto</span>');
    });

    it('moves labels to aria-label when they are hidden', function () {
        $html = Toggle::fromProps(['variant' => 'segmented', 'show_labels' => false])->markup();

        expect($html)->not->toContain('darkmode-toggle__label')
            ->and($html)->toContain('aria-label="Light" title="Light"');
    });

    it('escapes owner-provided labels and ignores blank ones', function () {
        $html = Toggle::fromProps([
            'variant' => 'segmented',
            'label_group' => '"><script>x()</script>',
            'label_dark' => '   ',
            'label_light' => 'Claro',
        ])->markup();

        expect($html)->not->toContain('<script>')
            ->and($html)->toContain('aria-label="&quot;&gt;&lt;script&gt;x()&lt;/script&gt;"')
            ->and($html)->toContain('>Dark</span>')
            ->and($html)->toContain('>Claro</span>');
    });

    it('offers light and dark only when Auto is switched off', function () {
        $icon = Toggle::fromProps(['show_auto' => false])->markup();
        $group = Toggle::fromProps(['variant' => 'segmented', 'show_auto' => false])->markup();

        expect($icon)->toContain('data-darkmode-scheme-only')
            ->and($icon)->not->toContain('darkmode-toggle__icon--auto')
            ->and($icon)->not->toContain('data-label-auto')
            ->and(substr_count($icon, 'darkmode-toggle__icon--'))->toBe(2)
            ->and(substr_count($group, 'role="radio"'))->toBe(2)
            ->and($group)->not->toContain('data-darkmode-pref="auto"')
            ->and(Toggle::fromProps([])->markup())->not->toContain('data-darkmode-scheme-only');
    });

    it('treats unknown variants as the icon button', function () {
        expect(Toggle::fromProps(['variant' => 'bogus'])->variant)->toBe('icon');
    });
});
