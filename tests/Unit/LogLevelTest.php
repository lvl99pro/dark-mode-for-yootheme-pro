<?php

declare(strict_types=1);

use DarkMode\LogLevel;

it('writes WARN and ERROR by default and INFO only while debugging', function () {
    expect(LogLevel::allows('ERROR', null, false))->toBeTrue()
        ->and(LogLevel::allows('WARN', null, false))->toBeTrue()
        ->and(LogLevel::allows('INFO', null, false))->toBeFalse()
        ->and(LogLevel::allows('INFO', null, true))->toBeTrue();
});

it('follows the configured threshold, case-insensitive, and OFF silences everything', function () {
    expect(LogLevel::allows('INFO', 'info', false))->toBeTrue()
        ->and(LogLevel::allows('WARN', 'ERROR', true))->toBeFalse()
        ->and(LogLevel::allows('ERROR', 'error', false))->toBeTrue()
        ->and(LogLevel::allows('ERROR', 'OFF', true))->toBeFalse();
});

it('ignores an unknown configured value and falls back to the default', function () {
    expect(LogLevel::allows('INFO', 'verbose', false))->toBeFalse()
        ->and(LogLevel::allows('WARN', 'verbose', false))->toBeTrue();
});
