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

        // Source order of the alternate sheet is kept: later rules must still win over earlier ones
        // of the same specificity (e.g. a plain rule after an @media block).
        /** @var list<array{string, string, string, string}> $emit [ctx, selector, prop, value] */
        $emit = [];
        foreach ($to as $key => $value) {
            [$ctx, $selector, $prop] = explode(self::SEP, $key);
            if (!isset($colour[$prop]) || ($from[$key] ?? null) === $value) {
                continue;
            }
            $emit[] = [$ctx, $selector, $prop, $value];
        }

        if ($emit === []) {
            return '';
        }

        return '/* Yoolab Dark Mode for YOOtheme Pro: lightweight ' . $altScheme->value . " scheme (generated) */\n"
            . self::render($emit, 'html:not([data-color-scheme="' . $altScheme->opposite()->value . '"])');
    }

    /**
     * @return array<string, string> "ctx \x01 selector \x01 property" => value. A repeated key takes the
     *     value and the position of its last occurrence: that one wins in the cascade.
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

            $declarations = [];
            foreach (self::splitTop($body, ';') as $declaration) {
                $colon = strpos($declaration, ':');
                if ($colon === false) {
                    continue;
                }
                $prop = strtolower(trim(substr($declaration, 0, $colon)));
                $value = trim(substr($declaration, $colon + 1));
                if ($prop !== '' && $value !== '') {
                    $declarations[] = [$prop, $value];
                }
            }
            // Selector outer, declarations inner: one selector's declarations stay adjacent.
            foreach ($selectors as $selector) {
                foreach ($declarations as [$prop, $value]) {
                    $key = $context . self::SEP . $selector . self::SEP . $prop;
                    unset($out[$key]);
                    $out[$key] = $value;
                }
            }
        }

        return $out;
    }

    /**
     * Serialises the rules under $scope in source order. Only neighbours are merged (same selector,
     * then identical blocks, then the same at-rule context), so no rule moves past another.
     *
     * @param list<array{string, string, string, string}> $emit [ctx, selector, prop, value]
     */
    private static function render(array $emit, string $scope): string
    {
        // 1. Adjacent declarations of one selector -> one rule.
        $rules = [];
        foreach ($emit as [$ctx, $selector, $prop, $value]) {
            $last = array_key_last($rules);
            if ($last !== null && $rules[$last]['ctx'] === $ctx && $rules[$last]['selector'] === $selector) {
                $rules[$last]['decls'][] = $prop . ':' . $value;
                continue;
            }
            $rules[] = ['ctx' => $ctx, 'selector' => $selector, 'decls' => [$prop . ':' . $value]];
        }

        // 2. Adjacent rules with the same block -> one selector list. A list is dropped whole when one
        // member is unknown to the browser (::-moz-range-track in Chrome): vendor selectors stay alone.
        $groups = [];
        foreach ($rules as $rule) {
            $body = implode(';', $rule['decls']);
            $vendor = (bool) preg_match('/:-(?:moz|ms|webkit|o)-/', $rule['selector']);
            $last = array_key_last($groups);
            if ($last !== null && !$vendor && !$groups[$last]['vendor']
                && $groups[$last]['ctx'] === $rule['ctx'] && $groups[$last]['body'] === $body) {
                $groups[$last]['selectors'][] = self::scope($rule['selector'], $scope);
                continue;
            }
            $groups[] = ['ctx' => $rule['ctx'], 'body' => $body, 'vendor' => $vendor, 'selectors' => [self::scope($rule['selector'], $scope)]];
        }

        // 3. Adjacent groups in the same context -> one at-rule block (nested contexts nest).
        $css = '';
        $count = count($groups);
        for ($g = 0; $g < $count; $g++) {
            $ctx = $groups[$g]['ctx'];
            $block = '';
            for (; $g < $count && $groups[$g]['ctx'] === $ctx; $g++) {
                $block .= implode(',', $groups[$g]['selectors']) . '{' . $groups[$g]['body'] . "}\n";
            }
            $g--;
            foreach (array_reverse($ctx === '' ? [] : explode("\x02", $ctx)) as $at) {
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
