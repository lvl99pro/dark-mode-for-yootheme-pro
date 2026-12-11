<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Static contrast check of the alternate scheme, without a browser: pairs every text colour of a
 * compiled sheet with the background it most likely sits on, then reports what the alternate sheet
 * makes worse than the main one. Contrast the site already had in its main style is not reported.
 *
 * Pairing:
 * - the rule's own background (buttons, badges, labels), over the surface behind it;
 * - else the nearest selector compound with a known background (".uk-card-primary.uk-card-body"
 *   sits on ".uk-card-primary"; :where()/:is() unwrapped);
 * - else the page background, unless the selector depends on an inverse context (.uk-light,
 *   overlays) whose background is not in the sheet;
 * - inheritance: inside each container surface (section, card, tile, navbar, dropdown…), every
 *   global text colour the surface does not redefine.
 * Interaction states, print media, icons, SVG fills, form controls and lightbox captions are skipped,
 * and so is text whose own rule paints a background the sheet cannot tell (gradient, image, var()).
 * Minimum 4.5:1, or 3:1 for headings (WCAG 2 AA).
 *
 * Port of spike/contrast/report.mjs (the reference, validated against axe): same operations in the
 * same order, so both give the same pairs (tests/fixtures/contrast.*).
 *
 * @phpstan-import-type Color from ColorRemap
 * @phpstan-type Pair array{selector: string, fg: string, bg: string, ratio: float, min: float, pass: bool, source: string}
 * @phpstan-type Regression array{selector: string, fg: string, bg: string, ratio: float, min: float, pass: bool, source: string, main: float|null, kind: string}
 * @phpstan-type Group array{fg: string, bg: string, ratio: float, main: float|null, min: float, kind: string, count: int, examples: list<string>}
 * @phpstan-type Rule array{selectors: list<string>, decls: array<string, string>, media: string}
 */
final class ContrastReport
{
    private const COLOR = '/#[0-9a-f]{3,8}\b|\b(?:rgba?|hsla?)\([^)]*\)|\b(?:white|black|transparent)\b/i';

    /** Not text, or text over an image: SVG fills, icons, list markers, form controls, lightbox captions. */
    private const SKIP = '/\.uk-svg-|\.uk-icon(?:-link|-button)?\b|::marker|\bsvg\b|\boption\b|\.uk-(?:checkbox|radio|range|lightbox)\b/';

    private const STATE = '/:(?:hover|focus|focus-visible|focus-within|active|disabled|checked|indeterminate|invalid|visited|target)\b|::(?:placeholder|selection|-webkit-|-moz-)|::?(?:before|after)\b/';

    private const INVERSE = '/\.uk-(?:light|dark)\b|\.uk-overlay|\.uk-inverse|\[class\*=/';

    private const HEADING = '/(?:^|[\s>+~,])(?:h[1-6]|\.uk-h[1-6]|\.uk-heading-[\w-]+|\.uk-article-title|\.uk-logo)\b/';

    private const CONTAINER = '/\.uk-(?:section|card|tile|navbar-container|dropdown|navbar-dropdown|modal-dialog|offcanvas-bar|background|table-striped|table-hover|overlay-default)\b/';

    /**
     * Colour pairs the alternate sheet makes worse, grouped by colour pair, lowest ratio first.
     *
     * @return array{groups: list<Group>, total: int}
     */
    public static function check(string $mainCss, string $altCss, int $limit = 20): array
    {
        $groups = [];
        foreach (self::regressions($mainCss, $altCss) as $p) {
            $key = $p['fg'] . '/' . $p['bg'];
            if (!isset($groups[$key])) {
                $groups[$key] = ['fg' => $p['fg'], 'bg' => $p['bg'], 'ratio' => $p['ratio'], 'main' => $p['main'], 'min' => $p['min'], 'kind' => $p['kind'], 'count' => 0, 'examples' => []];
            }
            $groups[$key]['count']++;
            if (count($groups[$key]['examples']) < 3) {
                $groups[$key]['examples'][] = $p['selector'];
            }
        }

        return ['groups' => array_slice(array_values($groups), 0, $limit), 'total' => count($groups)];
    }

    /**
     * Pairs below the minimum in the alternate sheet that pass in the main one (or do not exist
     * there), or that lose more than 0.5 of ratio. Lowest ratio first.
     *
     * @return list<Regression>
     */
    public static function regressions(string $mainCss, string $altCss): array
    {
        $main = [];
        foreach (self::report($mainCss)['pairs'] as $p) {
            $main[$p['selector']] = $p;
        }

        $out = [];
        foreach (self::report($altCss)['pairs'] as $p) {
            if ($p['pass']) {
                continue;
            }
            $m = $main[$p['selector']] ?? null;
            if ($m === null || $m['pass']) {
                $out[] = $p + ['main' => $m['ratio'] ?? null, 'kind' => 'new'];
            } elseif ($p['ratio'] < $m['ratio'] - 0.5) {
                $out[] = $p + ['main' => $m['ratio'], 'kind' => 'worse'];
            }
        }
        usort($out, fn(array $a, array $b): int => $a['ratio'] <=> $b['ratio']);

        return $out;
    }

    /** @return array{pageBg: string, baseText: string, dark: bool, pairs: list<Pair>} */
    public static function report(string $css): array
    {
        $all = self::rules($css);
        $plain = array_values(array_filter($all, fn(array $r): bool => $r['media'] === ''));
        $decl = function (string $sel, string $prop) use ($plain): ?string {
            for ($i = count($plain) - 1; $i >= 0; $i--) {
                if (in_array($sel, $plain[$i]['selectors'], true) && isset($plain[$i]['decls'][$prop])) {
                    return $plain[$i]['decls'][$prop];
                }
            }

            return null;
        };
        $pageBg = self::colourOf($decl('html', 'background') ?? $decl('html', 'background-color')) ?? [255.0, 255.0, 255.0, 1.0];
        $baseText = self::over(self::colourOf($decl('html', 'color')) ?? [0.0, 0.0, 0.0, 1.0], $pageBg);
        $background = fn(array $r): ?array => self::colourOf($r['decls']['background-color'] ?? $r['decls']['background'] ?? null);

        // Backgrounds of simple compounds (".uk-card-primary", ".uk-navbar-container:not(…)" -> stripped).
        /** @var array<string, Color> $surfaces */
        $surfaces = [];
        foreach ($plain as $r) {
            $bg = $background($r);
            if ($bg === null || $bg[3] == 0) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                $c = self::compounds($s);
                if (count($c) === 1 && preg_match(self::STATE, $s) !== 1) {
                    $surfaces[$c[0]] = self::over($bg, $pageBg);
                }
            }
        }

        // A compound sits on a surface when it holds all of the surface's classes/tags; the most
        // specific one wins.
        $known = [];
        foreach (array_keys($surfaces) as $k) {
            $known[] = [(string) $k, self::parts((string) $k)];
        }
        usort($known, fn(array $a, array $b): int => count($b[1]) <=> count($a[1]));
        /** @param list<string> $chain */
        $surfaceOf = function (array $chain) use ($known): ?string {
            foreach ($chain as $c) {
                $have = array_flip(self::parts($c));
                foreach ($known as [$key, $need]) {
                    if (array_diff_key(array_flip($need), $have) === []) {
                        return $key;
                    }
                }
            }

            return null;
        };

        /** @var list<Pair> $pairs */
        $pairs = [];
        $seen = [];

        foreach ($all as $r) {
            $fg = self::colourOf($r['decls']['color'] ?? null);
            $ownBg = $background($r);
            if (self::unknownBackground($r['decls'])) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                if (preg_match(self::STATE, $s) === 1 || preg_match(self::SKIP, $s) === 1) {
                    continue;
                }
                if ($fg !== null && $ownBg !== null && $ownBg[3] > 0) {
                    // A translucent background shows the surface behind it: the context's, else the page's.
                    $ctx = $surfaceOf(array_slice(self::compounds($s), 1));
                    if ($ownBg[3] < 1 && $ctx === null && preg_match(self::INVERSE, $s) === 1) {
                        continue;
                    }
                    self::add($pairs, $seen, self::pair($s, $fg, self::over($ownBg, $ctx !== null ? $surfaces[$ctx] : $pageBg), $ctx !== null ? "rule on {$ctx}" : 'rule'));
                    continue;
                }
                if ($fg !== null) {
                    $ctx = $surfaceOf(self::compounds($s));
                    if ($ctx !== null) {
                        self::add($pairs, $seen, self::pair($s, $fg, $surfaces[$ctx], "on {$ctx}"));
                    } elseif (preg_match(self::INVERSE, $s) !== 1 && preg_match('/\bhtml\b/', $s) !== 1) {
                        self::add($pairs, $seen, self::pair($s, $fg, $pageBg, 'on page'));
                    }
                }
            }
        }

        // Inheritance: inside a container surface, every global text colour the surface does not
        // redefine (links, headings, muted text, table cells…) sits on the surface's background.
        $roles = ['html' => $baseText];
        /** @var array<string, array<string, true>> $scoped */
        $scoped = [];
        foreach ($plain as $r) {
            $fg = self::colourOf($r['decls']['color'] ?? null);
            $bg = $background($r);
            if ($fg === null || ($bg !== null && $bg[3] > 0) || self::unknownBackground($r['decls'])) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                if (preg_match(self::STATE, $s) === 1 || preg_match(self::SKIP, $s) === 1) {
                    continue;
                }
                $chain = self::compounds($s);
                if ($chain === []) {
                    continue;
                }
                $ctx = $surfaceOf($chain);
                if ($ctx !== null) {
                    $scoped[$ctx][$chain[0]] = true;
                } elseif (preg_match(self::INVERSE, $s) !== 1 && preg_match('/^(?:html|body|\*)$/', $chain[0]) !== 1) {
                    $roles[$chain[0]] = $fg;
                }
            }
        }
        $containers = [];
        foreach ($plain as $r) {
            $bg = $background($r);
            if ($bg === null || $bg[3] == 0 || isset($r['decls']['color'])) {
                continue;
            }
            foreach ($r['selectors'] as $s) {
                if (preg_match(self::CONTAINER, self::compounds($s)[0] ?? '') === 1 && preg_match(self::INVERSE, $s) !== 1 && preg_match('/:(?:hover|focus|active)/', $s) !== 1) {
                    $ctx = $surfaceOf(array_slice(self::compounds($s), 1));
                    $containers[] = [$s, self::over($bg, $ctx !== null ? $surfaces[$ctx] : $pageBg), $surfaceOf(self::compounds($s))];
                }
            }
        }
        foreach ($containers as [$s, $bg, $key]) {
            $own = $key !== null ? ($scoped[$key] ?? []) : [];
            $ownsText = $key !== null && isset($own[$key]);
            if (!$ownsText) {
                self::add($pairs, $seen, self::pair("{$s} (text)", $roles['html'], $bg, 'inherits'));
            }
            foreach ($roles as $role => $fg) {
                $role = (string) $role;
                if ($role === 'html' || isset($own[$role]) || $ownsText) {
                    continue;
                }
                self::add($pairs, $seen, self::pair("{$s} {$role}", $fg, $bg, 'inherits'));
            }
        }

        return ['pageBg' => self::hex($pageBg), 'baseText' => self::hex($baseText), 'dark' => ColorRemap::luminance($pageBg) <= 0.18, 'pairs' => $pairs];
    }

    /**
     * Adds a pair once per selector and colour pair.
     *
     * @param list<Pair> $pairs
     * @param array<string, true> $seen
     * @param Pair $pair
     * @param-out list<Pair> $pairs
     * @param-out array<string, true> $seen
     */
    private static function add(array &$pairs, array &$seen, array $pair): void
    {
        $key = $pair['selector'] . '|' . $pair['fg'] . '|' . $pair['bg'];
        if (!isset($seen[$key])) {
            $seen[$key] = true;
            $pairs[] = $pair;
        }
    }

    /**
     * @param Color $fg
     * @param Color $bg
     * @return Pair
     */
    private static function pair(string $selector, array $fg, array $bg, string $source): array
    {
        $text = self::over($fg, $bg);
        $ratio = self::contrast($text, $bg);
        $min = preg_match(self::HEADING, $selector) === 1 ? 3.0 : 4.5;

        return ['selector' => $selector, 'fg' => self::hex($text), 'bg' => self::hex($bg), 'ratio' => floor($ratio * 100 + 0.5) / 100, 'min' => $min, 'pass' => $ratio >= $min, 'source' => $source];
    }

    /** @return list<Rule> */
    private static function rules(string $css): array
    {
        $src = (string) preg_replace(['~/\*.*?\*/~s', '/url\([^)]*\)/'], ['', 'url()'], $css);
        $out = [];
        $stack = [];
        $buf = '';
        foreach (preg_split('/([{}])/', $src, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY) ?: [] as $token) {
            if ($token === '{') {
                $stack[] = trim($buf);
                $buf = '';
            } elseif ($token === '}') {
                $prelude = array_pop($stack) ?? '';
                if (trim($buf) !== '' && !str_starts_with($prelude, '@')) {
                    $ctx = array_values(array_filter($stack, fn(string $p): bool => str_starts_with($p, '@')));
                    $skip = array_filter($ctx, fn(string $p): bool => preg_match('/^@(?:keyframes|-webkit-keyframes|font-face|page|media\s+print)/', $p) === 1);
                    if ($skip === []) {
                        $decls = [];
                        foreach (explode(';', $buf) as $d) {
                            $i = strpos($d, ':');
                            if ($i !== false && $i > 0) {
                                $decls[strtolower(trim(substr($d, 0, $i)))] = trim((string) preg_replace('/!important/', '', substr($d, $i + 1), 1));
                            }
                        }
                        $out[] = ['selectors' => self::splitTop($prelude), 'decls' => $decls, 'media' => implode(' ', $ctx)];
                    }
                }
                $buf = '';
            } else {
                $buf .= $token;
            }
        }

        return $out;
    }

    /** @return list<string> selector list split at top-level commas */
    private static function splitTop(string $list): array
    {
        $parts = [];
        $depth = 0;
        $cur = '';
        foreach (str_split($list) as $ch) {
            if ($ch === '(') {
                $depth++;
            }
            if ($ch === ')') {
                $depth--;
            }
            if ($ch === ',' && $depth === 0) {
                $parts[] = trim($cur);
                $cur = '';
            } else {
                $cur .= $ch;
            }
        }
        if (trim($cur) !== '') {
            $parts[] = trim($cur);
        }

        return $parts;
    }

    /**
     * Colour of a `color`/`background(-color)` value; null for images, gradients, var().
     *
     * @return Color|null
     */
    private static function colourOf(?string $value): ?array
    {
        if ($value === null || $value === '' || preg_match('/gradient|url\(|var\(|inherit|initial|currentcolor/i', $value) === 1) {
            return null;
        }
        if (preg_match(self::COLOR, $value, $m) !== 1) {
            return null;
        }
        $c = ColorRemap::parse($m[0]);

        return $c !== null && array_filter($c, fn(float $n): bool => !is_finite($n)) === [] ? $c : null;
    }

    /**
     * The rule paints its own background with something that is not a plain colour (gradient,
     * image, var()): the text on it cannot be checked from the sheet.
     *
     * @param array<string, string> $decls
     */
    private static function unknownBackground(array $decls): bool
    {
        foreach (['background', 'background-color', 'background-image'] as $prop) {
            if (isset($decls[$prop]) && preg_match('/gradient|url\(|var\(/i', $decls[$prop]) === 1) {
                return true;
            }
        }

        return false;
    }

    /** ":where(.a:not(.b)) > *" -> ".a:not(.b) > *" (nested parentheses kept). */
    private static function unwrap(string $selector): string
    {
        $out = $selector;
        while (preg_match('/:(?:where|is)\(/', $out, $m, PREG_OFFSET_CAPTURE) === 1) {
            $i = $m[0][1];
            $open = (int) strpos($out, '(', $i);
            $depth = 0;
            $j = $open;
            for ($n = strlen($out); $j < $n; $j++) {
                if ($out[$j] === '(') {
                    $depth++;
                }
                if ($out[$j] === ')' && --$depth === 0) {
                    break;
                }
            }
            $out = substr($out, 0, $i) . substr($out, $open + 1, $j - $open - 1) . substr($out, $j + 1);
        }

        return $out;
    }

    /**
     * Compounds of a selector, subject first, pseudo-classes stripped: ".a .b > .c:not(.d)" -> [".c", ".b", ".a"].
     *
     * @return list<string>
     */
    private static function compounds(string $selector): array
    {
        $bare = (string) preg_replace('/:not\([^)]*\)|::?[\w-]+(?:\([^)]*\))?/', '', self::unwrap($selector));

        return array_reverse(preg_split('/\s*[\s>+~]\s*/', $bare, -1, PREG_SPLIT_NO_EMPTY) ?: []);
    }

    /** @return list<string> classes, ids, tags and attribute selectors of a compound */
    private static function parts(string $compound): array
    {
        preg_match_all('/[.#]?[\w-]+|\[[^\]]*\]/', $compound, $m);

        return $m[0];
    }

    /**
     * @param Color $fg
     * @param Color $bg
     * @return Color
     */
    private static function over(array $fg, array $bg): array
    {
        [$r, $g, $b, $a] = $fg;

        return [$r * $a + $bg[0] * (1 - $a), $g * $a + $bg[1] * (1 - $a), $b * $a + $bg[2] * (1 - $a), 1.0];
    }

    /**
     * @param Color $x
     * @param Color $y
     */
    private static function contrast(array $x, array $y): float
    {
        [$a, $b] = [ColorRemap::luminance($x), ColorRemap::luminance($y)];

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    /** @param Color $c */
    private static function hex(array $c): string
    {
        return sprintf('#%02x%02x%02x', (int) floor($c[0] + 0.5), (int) floor($c[1] + 0.5), (int) floor($c[2] + 0.5));
    }
}
