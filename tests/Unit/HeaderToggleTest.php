<?php

declare(strict_types=1);

use DarkMode\HeaderToggle;

describe('HeaderToggle', function () {
    $header = [
        'header.layout' => ['label' => 'Layout'],
        'header.social' => ['label' => 'Social Icons'],
        'header.social_gap' => ['label' => 'Gap'],
        'header.other' => ['label' => 'Other'],
    ];

    it('adds the position and no-Auto fields right after the social icon fields', function () use ($header) {
        $out = HeaderToggle::addFields($header, false);

        expect(array_keys($out))->toBe(['header.layout', 'header.social', 'header.social_gap', HeaderToggle::DESKTOP, HeaderToggle::NO_AUTO, 'header.other'])
            ->and($out[HeaderToggle::DESKTOP]['options']['Navbar End'])->toBe('navbar:end')
            ->and($out[HeaderToggle::DESKTOP]['options']['Hide'])->toBe('')
            ->and(HeaderToggle::addFields($out, false))->toBe($out); // idempotent
    });

    it('offers only mobile positions (no toolbar) in the Mobile panel, at the end when social is missing', function () {
        $out = HeaderToggle::addFields(['mobile.breakpoint' => []], true);
        $options = $out[HeaderToggle::MOBILE]['options'];

        expect(array_keys($out))->toBe(['mobile.breakpoint', HeaderToggle::MOBILE])
            ->and($options['Navbar End'])->toBe('navbar-mobile:end')
            ->and(implode(' ', $options))->not->toContain('toolbar');
    });

    it('places the toggle where the config says, desktop or mobile', function () {
        expect(HeaderToggle::placement('navbar', 'navbar:end', ''))->toBe('end')
            ->and(HeaderToggle::placement('navbar-mobile', 'navbar:end', 'navbar-mobile:start'))->toBe('start')
            ->and(HeaderToggle::placement('toolbar-right', 'navbar:end', null))->toBeNull()
            ->and(HeaderToggle::placement('navbar', 'navbar:middle', null))->toBeNull()
            ->and(HeaderToggle::placement('navbar', null, null))->toBeNull();
    });

    it('lists every configured placement, desktop first', function () {
        expect(HeaderToggle::placements('toolbar-right:start', 'navbar-mobile:end'))->toBe([['toolbar-right', 'start'], ['navbar-mobile', 'end']])
            ->and(HeaderToggle::placements('', null))->toBe([])
            ->and(HeaderToggle::placements('navbar', 'navbar:middle'))->toBe([]);
    });

    it('renders only with an alternate scheme or in the customizer, visible right away only there', function () {
        expect(HeaderToggle::visibility(false, false))->toBeNull()
            ->and(HeaderToggle::visibility(true, false))->toBeFalse()
            ->and(HeaderToggle::visibility(false, true))->toBeTrue()
            ->and(HeaderToggle::visibility(true, true))->toBeTrue();
    });

    it('renders a hidden icon toggle, with or without Auto', function () {
        $default = HeaderToggle::markup(null, false);
        $noAuto = HeaderToggle::markup(true, true);

        expect($default)->toContain('data-darkmode-toggle="icon" hidden>')
            ->and($default)->toContain('darkmode-toggle__icon--auto')
            ->and($default)->not->toContain('data-darkmode-scheme-only')
            ->and($noAuto)->not->toContain(' hidden>')
            ->and($noAuto)->toContain('data-darkmode-scheme-only');
    });
});
