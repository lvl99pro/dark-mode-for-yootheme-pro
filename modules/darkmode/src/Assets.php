<?php

declare(strict_types=1);

namespace DarkMode;

use YOOtheme\Metadata;

/**
 * Toggle runtime (script + stylesheet). Registered from the toggle element's render transform, so
 * pages without a toggle load nothing. Metadata de-duplicates by name.
 */
final class Assets
{
    /** @var array<string, string> file path => version, computed once per request */
    private static array $versions = [];

    public static function register(Metadata $metadata, string $dir): void
    {
        $css = $dir . '/toggle.css';
        $js = $dir . '/toggle.js';

        $metadata->set('style:darkmode-toggle', ['href' => $css, 'version' => self::version($css)]);
        $metadata->set('script:darkmode-toggle', ['src' => $js, 'defer' => true, 'version' => self::version($js)]);
    }

    /** Cache-busting version from the file content; "0" if unreadable. */
    public static function version(string $file): string
    {
        return self::$versions[$file] ??= (is_readable($file) ? (string) hash_file('crc32b', $file) : '0');
    }
}
