<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Builds the head metadata for the full-sheet swap, as plain arrays (no YOOtheme dependency):
 *
 *   <link id="darkmode-base" href=theme.{id}.css media="(prefers-color-scheme: light)" data-scheme="light">
 *   <link id="darkmode-alt"  href=…/theme.{id}.alt.css media="(prefers-color-scheme: dark)" data-scheme="dark">
 *   <script>head.js</script>
 *   <link assets/logo.css> inverse logo in the dark scheme (light base only)
 *
 * Lightweight mode ($diff): the base link keeps media="all" and the second link is the colour diff
 * (data-mode="diff"), switched exactly like the full alternate sheet.
 *
 * The media queries alone give correct "auto" behaviour without JavaScript; head.js then applies
 * the visitor's saved choice before first paint and sets the CSS `color-scheme` on <html>.
 * (No <meta name="color-scheme">: YOOtheme on WordPress prints only style:* and script:* metadata.)
 */
final class HeadTags
{
    /**
     * @param array<string, mixed> $baseAttributes the attributes YOOtheme set on style:theme
     * @param array{href: string, version: string} $logoCss assets/logo.css: in the dark scheme, show
     *        YOOtheme's native inverse logo. Only for a light base (on a dark base the main logo is
     *        already the light-ink one; YOOtheme has no "logo for light backgrounds" field).
     *        A file, not inline CSS: YOOtheme on Joomla does not forward inline <style> metadata.
     * @return array<string, array<string, mixed>|string> metadata name => attributes, or inline value
     */
    public static function build(State $state, array $baseAttributes, string $altUrl, string $script, array $logoCss, bool $diff = false): array
    {
        return [
            'style:theme' => [
                'id' => 'darkmode-base',
                'media' => $diff ? 'all' : $state->base->mediaQuery(),
                'data-scheme' => $state->base->value,
            ] + $baseAttributes,
            'style:darkmode-alt' => [
                'href' => $altUrl,
                'id' => 'darkmode-alt',
                'media' => $state->alt()->mediaQuery(),
                'data-scheme' => $state->alt()->value,
                'version' => $state->version(),
            ] + ($diff ? ['data-mode' => 'diff'] : []),
            'script:darkmode-head' => $script,
        ] + ($state->base === Scheme::Light ? ['style:darkmode-logo' => $logoCss] : []);
    }

    /**
     * The inline script, printed on every page: block comments (documentation only) and line
     * indentation are stripped. head.js uses no `/*` inside strings or regexes, so this is safe.
     */
    public static function script(string $source): string
    {
        $js = (string) preg_replace('~/\*.*?\*/~s', '', $source);

        return trim((string) preg_replace('~\n\s*~', "\n", $js));
    }
}
