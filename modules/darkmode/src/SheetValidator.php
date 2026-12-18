<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * Checks that a stylesheet is one YOOtheme compiled, before it is copied and served.
 * The sheet is served as a static .css file, so the checks guard against capturing
 * something unexpected (an empty or truncated file, or markup) rather than against an attacker:
 * only administrators can trigger a capture.
 */
final class SheetValidator
{
    public const MAX_BYTES = 2 * 1024 * 1024;

    /** YOOtheme's StyleController prefixes every compiled sheet with this comment. */
    private const HEADER = '/* YOOtheme Pro v';

    /**
     * A sheet read from disk, which YOOtheme's StyleController wrote with its header comment.
     *
     * @throws InvalidSheet
     */
    public static function validate(string $css): void
    {
        self::validateBody($css);

        if (!str_starts_with($css, self::HEADER)) {
            throw new InvalidSheet('The stylesheet was not compiled by YOOtheme Pro (header comment missing).');
        }
    }

    /**
     * A sheet the customizer compiled in the browser and posted (no header yet: the server adds it,
     * as YOOtheme's own StyleController does). Checked before that header exists, so the header
     * check above never vouches for posted CSS. A posted body that already carries the header was
     * not produced by the customizer's compiler.
     *
     * Same trust as YOOtheme's style save: an administrator who can save the theme style can
     * already publish any CSS; these checks catch broken or unexpected input, not that admin.
     *
     * @throws InvalidSheet
     */
    public static function validatePosted(string $css): void
    {
        self::validateBody($css);

        if (str_starts_with(ltrim($css), self::HEADER)) {
            throw new InvalidSheet('The posted stylesheet already carries a compiled-file header; it was not produced by the customizer.');
        }
    }

    /**
     * A sheet about to be stored and served as the alternate scheme. YOOtheme keeps a remote
     * @import of Google Fonts when it cannot download them on save; served by this plugin, such a
     * sheet would make every visitor's browser contact Google. It is refused instead.
     *
     * @throws InvalidSheet
     */
    public static function validateLocalFonts(string $css): void
    {
        if (preg_match('~@import\s+url\(\s*[\'"]?https?://fonts\.googleapis\.com|url\(\s*[\'"]?https?://fonts\.gstatic\.com~i', $css) === 1) {
            throw new InvalidSheet('This style still loads its Google Fonts from Google, because YOOtheme Pro could not download them to your server. Save the style again in the customizer, then capture or generate again.');
        }
    }

    /** @throws InvalidSheet */
    private static function validateBody(string $css): void
    {
        if (trim($css) === '') {
            throw new InvalidSheet('The stylesheet is empty.');
        }

        if (strlen($css) > self::MAX_BYTES) {
            throw new InvalidSheet(sprintf('The stylesheet is larger than %d bytes.', self::MAX_BYTES)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception text, escaped where it is printed
        }

        if (preg_match('~</style|<script~i', $css) === 1) {
            throw new InvalidSheet('The stylesheet contains markup.');
        }
    }
}
