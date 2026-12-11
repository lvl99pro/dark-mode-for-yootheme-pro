<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * YOOtheme compiles its sheet to live in ~theme/css/ and references fonts and images relatively
 * (`url(../fonts/x.woff2)`). A captured copy is served from another directory, so those references
 * are rewritten against the theme's CSS URL. Absolute, root-relative, protocol-relative, data: and
 * fragment references are left alone, which also makes the rewrite idempotent.
 */
final class CssUrls
{
    public static function absolutize(string $css, string $baseUrl): string
    {
        $base = rtrim($baseUrl, '/') . '/';

        return (string) preg_replace_callback(
            '/url\(\s*(?:"([^"]*)"|\'([^\']*)\'|([^)\'"\s]*))\s*\)/i',
            static function (array $m) use ($base): string {
                // PREG_UNMATCHED_AS_NULL: every group is present, null when it did not match.
                $quote = $m[1] !== null ? '"' : ($m[2] !== null ? "'" : '');
                $value = (string) ($m[1] ?? $m[2] ?? $m[3]);

                if ($value === '' || preg_match('~^(?:[a-z][a-z0-9+.-]*:|/|#)~i', $value)) {
                    return $m[0];
                }

                return 'url(' . $quote . $base . $value . $quote . ')';
            },
            $css,
            -1,
            $count,
            PREG_UNMATCHED_AS_NULL,
        );
    }
}
