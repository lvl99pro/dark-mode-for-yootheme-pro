<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Lightweight mode: turns two compiled YOOtheme sheets into a small override sheet that carries only
 * the colour declarations the alternate scheme changes. PHP port of spike/diff.mjs.
 *
 * The rules are scoped with html:not([data-color-scheme="<base>"]): the same specificity boost as
 * the spike (0,1,1), and still matching when the attribute is absent (no JavaScript). The <link> is
 * switched like the full alternate sheet: media="(prefers-color-scheme: <alt>)" without JavaScript,
 * then head.js sets its media before first paint. The base sheet stays active underneath.
 *
 * Known limit (documented in the settings): colour declarations that exist only in the base sheet
 * cannot be removed by an override, so inverse sections can differ slightly from the full sheet.
 *
 * The parser targets Less' compiled output. It splits selector lists and declarations only at top
 * level (outside (), [] and quotes), so `:not(a, b)` and `url(data:…;base64,…)` survive.
 */
final class CssDiff
{
    private const COLOUR_PROPS = [
        'color', 'background', 'background-color', 'background-image', 'border-color',
        'border-top-color', 'border-right-color', 'border-bottom-color', 'border-left-color',
        'border', 'border-top', 'border-right', 'border-bottom', 'border-left',
        'box-shadow', 'text-shadow', 'outline-color', 'outline', 'fill', 'stroke',
        'text-decoration-color', 'caret-color', 'column-rule-color', 'accent-color',
        '-webkit-text-fill-color', '-webkit-text-stroke-color', '--uk-inverse',
    ];

    /** At-rules whose content is not selector rules: skipped whole. */
    private const OPAQUE_AT = '/^@(?:-webkit-)?(?:keyframes|font-face|charset|import|namespace|page)\b/i';

    private const SEP = "\x01";

    public static function build(string $base, string $alt, Scheme $altScheme): string
    {
        $from = self::parse($base);
        $to = self::parse($alt);
        $colour = array_flip(self::COLOUR_PROPS);

        /** @var array<string, array<string, list<array{string, string}>>> $emit ctx => selector => decls */
        $emit = [];
        foreach ($to as $key => $value) {
            [$ctx, $selector, $prop] = explode(self::SEP, $key);
            if (!isset($colour[$prop]) || ($from[$key] ?? null) === $value) {
                continue;
            }
            $emit[$ctx][$selector][] = [$prop, $value];
        }

        if ($emit === []) {
            return '';
        }

        return '/* Dark Mode for YOOtheme Pro: lightweight ' . $altScheme->value . " scheme (generated) */\n"
            . self::render($emit, 'html:not([data-color-scheme="' . $altScheme->opposite()->value . '"])');
    }

    /**
     * @return array<string, string> "ctx \x01 selector \x01 property" => value (last one wins)
     */
    private static function parse(string $css): array
    {
        $css = (string) preg_replace('~/\*.*?\*/~s', '', $css);
        $out = [];
        $ctx = [];
        $length = strlen($css);
        $i = 0;

        while ($i < $length) {
            $head = trim(self::readUntil($css, $i, '{};'));
            if ($i >= $length) {
                break;
            }
            $ch = $css[$i++];

            if ($ch === ';') {
                continue;
            }
            if ($ch === '}') {
                array_pop($ctx);
                continue;
            }

            if (str_starts_with($head, '@')) {
                if (preg_match(self::OPAQUE_AT, $head)) {
                    self::skipBlock($css, $i);
                    continue;
                }
                $ctx[] = (string) preg_replace('/\s+/', ' ', $head);
                continue;
            }

            $body = self::readUntil($css, $i, '}');
            $i++;
            $context = implode("\x02", $ctx);
            $selectors = array_filter(array_map(
                static fn(string $s): string => (string) preg_replace('/\s+/', ' ', trim($s)),
                self::splitTop($head, ','),
            ), static fn(string $s): bool => $s !== '');

            foreach (self::splitTop($body, ';') as $declaration) {
                $colon = strpos($declaration, ':');
                if ($colon === false) {
                    continue;
                }
                $prop = strtolower(trim(substr($declaration, 0, $colon)));
                $value = trim(substr($declaration, $colon + 1));
                if ($prop === '' || $value === '') {
                    continue;
                }
                foreach ($selectors as $selector) {
                    $out[$context . self::SEP . $selector . self::SEP . $prop] = $value;
                }
            }
        }

        return $out;
    }

    /**
     * Serialises the rules under $scope, grouping identical declaration blocks to keep it small.
     *
     * @param array<string, array<string, list<array{string, string}>>> $emit
     */
    private static function render(array $emit, string $scope): string
    {
        $css = '';
        foreach ($emit as $ctx => $bySelector) {
            $groups = [];
            foreach ($bySelector as $selector => $declarations) {
                $body = implode(';', array_map(static fn(array $d): string => $d[0] . ':' . $d[1], $declarations));
                // A selector list is dropped whole when one member is unknown to the browser
                // (::-moz-range-track in Chrome), so vendor-prefixed selectors get their own rule.
                $key = preg_match('/:-(?:moz|ms|webkit|o)-/', (string) $selector) ? $body . self::SEP . $selector : $body;
                $groups[$key]['body'] = $body;
                $groups[$key]['selectors'][] = self::scope((string) $selector, $scope);
            }

            $block = '';
            foreach ($groups as $group) {
                $block .= implode(',', $group['selectors']) . '{' . $group['body'] . "}\n";
            }

            // Nested contexts (@supports inside @media) become nested blocks.
            $contexts = $ctx === '' ? [] : explode("\x02", (string) $ctx);
            foreach (array_reverse($contexts) as $at) {
                $block = $at . "{\n" . $block . "}\n";
            }
            $css .= $block;
        }

        return $css;
    }

    private static function scope(string $selector, string $scope): string
    {
        if ($selector === ':root' || $selector === 'html') {
            return $scope;
        }
        if (preg_match('/^(?:html|:root)(?=[\s.:\[>~+#])/', $selector, $m)) {
            return $scope . substr($selector, strlen($m[0]));
        }

        return $scope . ' ' . $selector;
    }

    /** Advances $i to the first of $chars outside quotes; returns the text before it. */
    private static function readUntil(string $css, int &$i, string $chars): string
    {
        $start = $i;
        $length = strlen($css);
        $quote = null;
        for (; $i < $length; $i++) {
            $ch = $css[$i];
            if ($quote !== null) {
                if ($ch === '\\') {
                    $i++;
                } elseif ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif (str_contains($chars, $ch)) {
                break;
            }
        }

        return substr($css, $start, $i - $start);
    }

    /** $i is just after an opening brace: moves past the matching closing brace. */
    private static function skipBlock(string $css, int &$i): void
    {
        $depth = 1;
        $length = strlen($css);
        while ($i < $length && $depth > 0) {
            self::readUntil($css, $i, '{}');
            if ($i < $length) {
                $depth += $css[$i] === '{' ? 1 : -1;
                $i++;
            }
        }
    }

    /** @return list<string> */
    private static function splitTop(string $text, string $separator): array
    {
        $parts = [];
        $depth = 0;
        $quote = null;
        $start = 0;
        $length = strlen($text);
        for ($k = 0; $k < $length; $k++) {
            $ch = $text[$k];
            if ($quote !== null) {
                if ($ch === '\\') {
                    $k++;
                } elseif ($ch === $quote) {
                    $quote = null;
                }
                continue;
            }
            if ($ch === '"' || $ch === "'") {
                $quote = $ch;
            } elseif ($ch === '(' || $ch === '[') {
                $depth++;
            } elseif ($ch === ')' || $ch === ']') {
                $depth--;
            } elseif ($ch === $separator && $depth === 0) {
                $parts[] = substr($text, $start, $k - $start);
                $start = $k + 1;
            }
        }
        $parts[] = substr($text, $start);

        return $parts;
    }
}
