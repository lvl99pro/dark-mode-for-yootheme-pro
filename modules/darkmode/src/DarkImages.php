<?php

declare(strict_types=1);

namespace DarkMode;

use YOOtheme\Event;
use YOOtheme\Html\HtmlElement;

/**
 * Per-element dark images (spike).
 *
 * 1. `builder.type` filter: every element type with an `image` field of type "image" gets a
 *    `darkmode_image` field placed right after it (image, panel, card/grid items, slideshows…).
 * 2. View loader: while an element's template renders, the element's "light path => dark path"
 *    sits on top of a stack (children push their own frame, so nothing leaks between elements;
 *    two elements sharing a light image can each have a different dark one).
 * 3. `html.image` middleware (priority 40, before YOOtheme's own image listeners at 30…0): when the
 *    image's raw `src` has a dark counterpart, the dark one goes through the SAME YOOtheme pipeline
 *    (resize, srcset, WebP/AVIF sources) and its URLs are copied onto the light markup as
 *    `data-darkmode-src` / `data-darkmode-srcset`. head.js swaps them before first paint.
 *
 * The plugin never builds or signs an image URL itself; YOOtheme's image handler does. Still,
 * the feature touches the image pipeline, so it stays off below YOOtheme Pro 5.0.59, the plugin's
 * minimum: the newest release with a security fix (5.0.53 fixed CVE-2026-102785, an unauthenticated
 * RCE in the image handler; 5.0.59 fixed CVE-2026-149343).
 */
final class DarkImages
{
    public const FIELD = 'darkmode_image';

    public const MIN_YOOTHEME = '5.0.59';

    /** @var list<array{string, string}|null> one frame per template being rendered: [light, dark] */
    private static array $stack = [];

    private static bool $rendering = false;

    public static function supported(mixed $version): bool
    {
        return is_string($version) && $version !== '' && version_compare($version, self::MIN_YOOTHEME, '>=');
    }

    /**
     * `builder.type|filter`: adds the field to the type's editor JSON.
     *
     * @param array<string, mixed> $type
     * @return array<string, mixed>
     */
    public static function addField(array $type): array
    {
        $fields = $type['fields'] ?? null;
        if (!is_array($fields) || !is_array($fields['image'] ?? null) || ($fields['image']['type'] ?? '') !== 'image'
            || isset($fields[self::FIELD]) || !isset($type['fieldset'])) {
            return $type;
        }

        $placed = false;
        $type['fieldset'] = self::place($type['fieldset'], $placed);
        if (!$placed) {
            return $type;
        }

        $type['fields'][self::FIELD] = [
            'label' => 'Dark Mode Image',
            'description' => 'Shown instead of the image while the dark scheme is active. Use the same aspect ratio.',
            'type' => 'image',
            'enable' => 'image',
        ];

        return $type;
    }

    /**
     * View loader (wraps every template render). Builder::render passes the element as `node`;
     * sub-templates inherit it, child elements bring their own. Params stay untyped (YOOtheme convention).
     *
     * @param string $name
     * @param array<string, mixed> $parameters
     * @param callable $next
     */
    public static function loader($name, $parameters, $next): mixed
    {
        $node = $parameters['node'] ?? null;
        if (!is_object($node)) {
            return $next($name, $parameters);
        }

        self::$stack[] = self::frame($node);
        try {
            return $next($name, $parameters);
        } finally {
            array_pop(self::$stack);
        }
    }

    /**
     * @return array{string, string}|null
     */
    public static function frame(object $node): ?array
    {
        $props = $node->props ?? null;
        $props = is_object($props) ? get_object_vars($props) : $props;
        if (!is_array($props)) {
            return null;
        }

        $light = $props['image'] ?? null;
        $dark = $props[self::FIELD] ?? null;

        return is_string($light) && is_string($dark) && $light !== '' && $dark !== '' && $light !== $dark
            ? [$light, $dark]
            : null;
    }

    /**
     * Runs $render with $node as the element being rendered (what loader() does around a template).
     */
    public static function within(object $node, callable $render): mixed
    {
        return self::loader('', ['node' => $node], fn() => $render());
    }

    public static function darkFor(mixed $src): ?string
    {
        $frame = self::$stack === [] ? null : self::$stack[array_key_last(self::$stack)];

        return $frame !== null && $src === $frame[0] ? $frame[1] : null;
    }

    /**
     * `html.image|middleware` listener. Params stay untyped (YOOtheme middleware convention).
     *
     * @param HtmlElement $element
     * @param array<string, mixed> $params
     * @param callable $next
     */
    public static function handle($element, $params, $next): HtmlElement
    {
        $dark = self::$rendering ? null : self::darkFor($element->attr('src'));
        $light = $next($element, $params);

        if ($dark === null) {
            return $light;
        }

        // Re-enter the public pipeline for the dark image (a Middleware's $next is single-use).
        self::$rendering = true;
        try {
            $darkElement = Event::emit('html.image|middleware', fn($el) => $el, $element->withAttr('src', $dark), $params);
        } finally {
            self::$rendering = false;
        }

        return self::annotate($light, $darkElement);
    }

    /**
     * Copies the dark image's src/srcset onto the light markup: <img> or <picture> (<source>s + <img>).
     * Children are paired by position and tag. A light srcset with no dark counterpart (e.g. a dark SVG
     * next to a light JPEG with WebP sources) gets an empty dark srcset, so the browser falls back to src.
     */
    public static function annotate(HtmlElement $light, HtmlElement $dark): HtmlElement
    {
        $darkChildren = array_values(array_filter($dark->children(), fn($c) => $c instanceof HtmlElement));
        $darkImg = self::tagOf($dark) === 'img' ? $dark : null;
        foreach ($darkChildren as $c) {
            $darkImg = self::tagOf($c) === 'img' ? $c : $darkImg;
        }
        $children = [];
        $changed = false;
        $j = 0;

        foreach ($light->children() as $child) {
            if (!$child instanceof HtmlElement) {
                $children[] = $child;
                continue;
            }
            $match = $darkChildren[$j] ?? null;
            if ($match !== null && self::sameTag($child, $match)) {
                $j++;
            } else {
                $match = null;
            }
            // The <img> pairs with the dark <img>, wherever that one sits.
            if ($match === null && self::tagOf($child) === 'img') {
                $match = $darkImg;
            }
            $children[] = self::copy($child, $match);
            $changed = true;
        }

        $light = self::tagOf($light) === 'picture' ? $light : self::copy($light, $darkImg);

        return $changed ? $light->withChildren($children) : $light;
    }

    private static function copy(HtmlElement $light, ?HtmlElement $dark): HtmlElement
    {
        $src = $dark?->attr('src');
        if (is_string($src) && $src !== '' && $src !== $light->attr('src')) {
            $light = $light->withAttr('data-darkmode-src', $src);
        }

        $lightSet = $light->attr('srcset');
        $darkSet = $dark?->attr('srcset');
        $darkSet = is_string($darkSet) ? $darkSet : '';
        if ((is_string($lightSet) && $lightSet !== '') || $darkSet !== '') {
            if ($darkSet !== $lightSet) {
                $light = $light->withAttr('data-darkmode-srcset', $darkSet);
            }
        }

        return $light;
    }

    private static function sameTag(HtmlElement $a, HtmlElement $b): bool
    {
        return self::tagOf($a) === self::tagOf($b) && $a->attr('type') === $b->attr('type');
    }

    private static function tagOf(HtmlElement $element): string
    {
        return preg_match('~^<([a-z0-9-]+)~i', $element->open(), $m) === 1 ? strtolower($m[1]) : '';
    }

    /**
     * Inserts the field name after every 'image' entry of the fieldset's field lists.
     */
    private static function place(mixed $node, bool &$placed): mixed
    {
        if (!is_array($node)) {
            return $node;
        }

        // Not array_is_list(): Plugin Check reads it as the WordPress 6.5 polyfill and the floor is 6.4.
        if ($node !== [] && array_keys($node) === range(0, count($node) - 1) && in_array('image', $node, true)) {
            $out = [];
            foreach ($node as $item) {
                $out[] = $item;
                if ($item === 'image') {
                    $out[] = self::FIELD;
                    $placed = true;
                }
            }

            return $out;
        }

        foreach ($node as $key => $value) {
            $node[$key] = self::place($value, $placed);
        }

        return $node;
    }
}
