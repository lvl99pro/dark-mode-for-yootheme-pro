<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Automatic variant: derives the opposite scheme from a compiled YOOtheme sheet by remapping every
 * colour in declaration values. Each colour keeps its WCAG contrast ratio against the page
 * background, now measured against the opposite surface (dark text on a light page becomes light
 * text on a dark one, and the reverse); hue and chroma are kept (OKLCH). Dark translucent colours
 * in shadows are kept; a translucent dark background (an overlay) is remapped like any other colour,
 * so the text on it stays readable. Selectors, at-rule preludes, custom properties, font, content and mask values and
 * URLs are left alone, except the URL-encoded colours of inline SVG icons.
 *
 * Port of spike/auto/{colors,transform}.mjs (the reference): same operations in the same order, so
 * both give identical output (tests/fixtures/remap.*).
 *
 * @phpstan-type Color array{0: float, 1: float, 2: float, 3: float}
 */
final class ColorRemap
{
    /** OKLCH lightness of the dark surface (the light page background maps here). */
    private const DARK_SURFACE_L = 0.18;

    /** Shadows keep their dark translucent colours: a shadow stays a shadow on a dark page. */
    private const SHADOW = '/^(?:-webkit-)?(?:box-shadow|text-shadow|filter)$/';

    private const COLOR = '/#[0-9a-fA-F]{3,8}\b|rgba?\([^)]*\)|hsla?\([^)]*\)|\b(?:white|black)\b/';

    /** @var array{colors: int, changed: int, kept: int} */
    private array $stats = ['colors' => 0, 'changed' => 0, 'kept' => 0];

    private readonly float $sourceBgY;

    private readonly float $targetBgY;

    private function __construct(float $sourceBgY)
    {
        $this->sourceBgY = $sourceBgY;
        $dark = $sourceBgY > 0.18;
        $this->targetBgY = $dark ? self::luminance(self::fromOklch([self::DARK_SURFACE_L, 0.0, 0.0, 1.0])) : 1.0;
    }

    /**
     * Remaps $css to the opposite scheme of its own page background.
     *
     * @return array{css: string, stats: array{colors: int, changed: int, kept: int}}
     */
    public static function remap(string $css): array
    {
        $remap = new self(self::luminance(self::pageBackground($css)));
        $out = $remap->transform($css);

        return ['css' => $out, 'stats' => $remap->stats];
    }

    /** True when $css has a light page background (its remap is a dark scheme). */
    public static function isLight(string $css): bool
    {
        return self::luminance(self::pageBackground($css)) > 0.18;
    }

    private function transform(string $css): string
    {
        // Text before '{' is a prelude (selector or at-rule); text before '}' holds declarations.
        $parts = preg_split('/([{}])/', $css, -1, PREG_SPLIT_DELIM_CAPTURE);
        if ($parts === false) {
            return $css;
        }

        $out = '';
        $count = count($parts);
        for ($i = 0; $i < $count; $i++) {
            $part = $parts[$i];
            $next = $parts[$i + 1] ?? null;
            if ($next === '}') {
                $out .= $this->values($part) . '}';
                $i++;
            } elseif ($next === '{') {
                $out .= $part . '{';
                $i++;
            } else {
                $out .= $part;
            }
        }

        return $out;
    }

    private function values(string $block): string
    {
        // url(...) is masked before declarations are split: data URIs contain ';' (";charset=UTF-8").
        $urls = [];
        $masked = (string) preg_replace_callback('/url\((?:"[^"]*"|\'[^\']*\'|[^)]*)\)/', function (array $m) use (&$urls): string {
            $urls[] = preg_match('~data:image/svg\+xml~i', $m[0]) === 1 ? $this->svgColours($m[0]) : $m[0];

            return "\0" . (count($urls) - 1) . "\0";
        }, $block);

        $mapped = (string) preg_replace_callback('/([;\s]*)([a-zA-Z-]+)(\s*:)([^;]*)/', function (array $m): string {
            [$all, $pre, $prop, $colon, $value] = $m;
            if (str_starts_with($prop, '--') || preg_match('/^(src|font-family|content|(-webkit-)?mask(-.*)?)$/', $prop) === 1) {
                return $all;
            }

            $shadow = preg_match(self::SHADOW, $prop) === 1;

            return $pre . $prop . $colon . preg_replace_callback(self::COLOR, fn(array $c): string => $this->map($c[0], $shadow), $value);
        }, $masked);

        return (string) preg_replace_callback('/\x00(\d+)\x00/', fn(array $m): string => $urls[(int) $m[1]], $mapped);
    }

    /** Inline SVG icons carry their colours URL-encoded (%23rrggbb). */
    private function svgColours(string $url): string
    {
        return (string) preg_replace_callback(
            '/(%23|#)([0-9a-fA-F]{6}|[0-9a-fA-F]{3})(?![0-9a-fA-F])/',
            fn(array $m): string => $m[1] . substr($this->map('#' . $m[2]), 1),
            $url,
        );
    }

    private function map(string $token, bool $shadow = false): string
    {
        $rgba = self::parse($token);
        if ($rgba === null) {
            return $token;
        }
        $this->stats['colors']++;

        $lch = self::toOklch($rgba);
        if ($shadow && $lch[3] < 1 && $lch[0] < 0.35) {
            $this->stats['kept']++;

            return $token;
        }

        $y = self::luminance($rgba);
        $ratio = (max($y, $this->sourceBgY) + 0.05) / (min($y, $this->sourceBgY) + 0.05);
        // Contrast side: darker than a light page, or lighter than a dark one. It flips on the target.
        $sourceLight = $this->sourceBgY > $this->targetBgY;
        $contrastSide = $sourceLight ? $y <= $this->sourceBgY : $y >= $this->sourceBgY;
        $target = $contrastSide === $sourceLight
            ? min(1.0, $ratio * ($this->targetBgY + 0.05) - 0.05)
            : max(0.0, ($this->targetBgY + 0.05) / $ratio - 0.05);

        $this->stats['changed']++;

        return self::format(self::fromOklch(self::withLuminance($lch, $target)));
    }

    /**
     * OKLCH colour with the hue and chroma of $lch and WCAG luminance $y (bisection on L).
     *
     * @param Color $lch
     *
     * @return Color
     */
    private static function withLuminance(array $lch, float $y): array
    {
        [, $c, $h, $a] = $lch;
        $lo = 0.0;
        $hi = 1.0;
        for ($i = 0; $i < 30; $i++) {
            $mid = ($lo + $hi) / 2;
            if (self::luminance(self::fromOklch([$mid, $c, $h, 1.0])) < $y) {
                $lo = $mid;
            } else {
                $hi = $mid;
            }
        }

        return [($lo + $hi) / 2, $c, $h, $a];
    }

    /**
     * The page background: the first `html { … background: … }` colour, else white.
     *
     * @return Color
     */
    private static function pageBackground(string $css): array
    {
        $flat = (string) preg_replace('/\s+/', ' ', (string) preg_replace('~/\*[\s\S]*?\*/~', '', $css));
        if (preg_match_all('/(?:^|})\s*html\s*\{([^}]*)\}/', $flat, $blocks) > 0) {
            foreach ($blocks[1] as $block) {
                if (preg_match('/background(?:-color)?\s*:\s*([^;]+)/', $block, $bg) === 1 && ($rgba = self::parse(trim($bg[1]))) !== null) {
                    return $rgba;
                }
            }
        }

        return [255.0, 255.0, 255.0, 1.0];
    }

    /** @return Color|null r, g, b (0-255), alpha (0-1) */
    public static function parse(string $token): ?array
    {
        $t = strtolower(trim($token));
        if ($t === 'white') {
            return [255.0, 255.0, 255.0, 1.0];
        }
        if ($t === 'black') {
            return [0.0, 0.0, 0.0, 1.0];
        }

        if (preg_match('/^#([0-9a-f]{3,8})$/', $t, $m) === 1) {
            $h = $m[1];
            if (strlen($h) === 3 || strlen($h) === 4) {
                $h = implode('', array_map(fn(string $c): string => $c . $c, str_split($h)));
            }
            if (strlen($h) !== 6 && strlen($h) !== 8) {
                return null;
            }
            $n = fn(int $i): float => (float) hexdec(substr($h, $i, 2));

            return [$n(0), $n(2), $n(4), strlen($h) === 8 ? $n(6) / 255 : 1.0];
        }

        if (preg_match('/^rgba?\(([^)]+)\)$/', $t, $m) === 1) {
            $p = array_values(array_filter(preg_split('~[\s,/]+~', $m[1]) ?: [], fn(string $s): bool => $s !== ''));
            if (count($p) < 3 || !self::numbers($p)) {
                return null; // var(), calc(): left alone
            }
            $v = fn(string $s): float => str_ends_with($s, '%') ? (float) $s * 255 / 100 : (float) $s;

            return [$v($p[0]), $v($p[1]), $v($p[2]), self::alpha($p[3] ?? null)];
        }

        if (preg_match('/^hsla?\(([^)]+)\)$/', $t, $m) === 1) {
            $p = array_values(array_filter(preg_split('~[\s,/]+~', $m[1]) ?: [], fn(string $s): bool => $s !== ''));
            if (count($p) < 3 || !self::numbers($p)) {
                return null; // var(), calc(): left alone
            }
            [$h, $s, $l] = [(float) $p[0], (float) $p[1] / 100, (float) $p[2] / 100];
            $k = fn(float $n): float => fmod($n + $h / 30, 12);
            $f = fn(float $n): float => $l - $s * min($l, 1 - $l) * max(-1, min($k($n) - 3, 9 - $k($n), 1));

            return [$f(0) * 255, $f(8) * 255, $f(4) * 255, self::alpha($p[3] ?? null)];
        }

        return null;
    }

    /** @param list<string> $parts */
    private static function numbers(array $parts): bool
    {
        foreach ($parts as $part) {
            if (preg_match('/^-?(\d+\.?\d*|\.\d+)(%|deg)?$/', $part) !== 1) {
                return false;
            }
        }

        return true;
    }

    private static function alpha(?string $s): float
    {
        if ($s === null) {
            return 1.0;
        }

        return str_ends_with($s, '%') ? (float) $s / 100 : (float) $s;
    }

    /** @param Color $rgba */
    public static function format(array $rgba): string
    {
        [$r, $g, $b, $a] = $rgba;
        $c = fn(float $x): int => (int) round(min(255, max(0, $x)));
        if ($a >= 1) {
            return sprintf('#%02x%02x%02x', $c($r), $c($g), $c($b));
        }

        return sprintf('rgba(%d, %d, %d, %s)', $c($r), $c($g), $c($b), (string) round($a, 3));
    }

    private static function lin(float $x): float
    {
        $x /= 255;

        return $x <= 0.04045 ? $x / 12.92 : (($x + 0.055) / 1.055) ** 2.4;
    }

    private static function gam(float $x): float
    {
        return 255 * ($x <= 0.0031308 ? 12.92 * $x : 1.055 * $x ** (1 / 2.4) - 0.055);
    }

    private static function cbrt(float $x): float
    {
        return ($x <=> 0) * abs($x) ** (1 / 3);
    }

    /**
     * @param Color $rgba
     *
     * @return Color L, C, H (degrees), alpha
     */
    public static function toOklch(array $rgba): array
    {
        [$r, $g, $b, $a] = $rgba;
        [$R, $G, $B] = [self::lin($r), self::lin($g), self::lin($b)];
        $l = self::cbrt(0.4122214708 * $R + 0.5363325363 * $G + 0.0514459929 * $B);
        $m = self::cbrt(0.2119034982 * $R + 0.6806995451 * $G + 0.1073969566 * $B);
        $s = self::cbrt(0.0883024619 * $R + 0.2817188376 * $G + 0.6299787005 * $B);
        $L = 0.2104542553 * $l + 0.793617785 * $m - 0.0040720468 * $s;
        $A = 1.9779984951 * $l - 2.428592205 * $m + 0.4505937099 * $s;
        $Bb = 0.0259040371 * $l + 0.7827717662 * $m - 0.808675766 * $s;

        return [$L, hypot($A, $Bb), (atan2($Bb, $A) * 180) / M_PI, $a];
    }

    /**
     * @param Color $lch
     *
     * @return Color r, g, b (0-255), alpha
     */
    public static function fromOklch(array $lch): array
    {
        [$L, $C, $H, $a] = $lch;
        // Reduce chroma until the colour fits in sRGB (simple gamut mapping).
        for ($c = $C; $c >= 0; $c -= 0.005) {
            $A = $c * cos(($H * M_PI) / 180);
            $B = $c * sin(($H * M_PI) / 180);
            $l = ($L + 0.3963377774 * $A + 0.2158037573 * $B) ** 3;
            $m = ($L - 0.1055613458 * $A - 0.0638541728 * $B) ** 3;
            $s = ($L - 0.0894841775 * $A - 1.291485548 * $B) ** 3;
            $rgb = [
                4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
                -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
                -0.0041960863 * $l - 0.7034186147 * $m + 1.707614701 * $s,
            ];
            if ($rgb[0] >= -0.0005 && $rgb[0] <= 1.0005 && $rgb[1] >= -0.0005 && $rgb[1] <= 1.0005 && $rgb[2] >= -0.0005 && $rgb[2] <= 1.0005) {
                return [self::gam($rgb[0]), self::gam($rgb[1]), self::gam($rgb[2]), $a];
            }
        }
        $g = self::gam($L ** 3);

        return [$g, $g, $g, $a];
    }

    /**
     * WCAG 2 relative luminance.
     *
     * @param Color $rgba
     */
    public static function luminance(array $rgba): float
    {
        return 0.2126 * self::lin($rgba[0]) + 0.7152 * self::lin($rgba[1]) + 0.0722 * self::lin($rgba[2]);
    }
}
