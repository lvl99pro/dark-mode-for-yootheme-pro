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

    /** @throws InvalidSheet */
    public static function validate(string $css): void
    {
        if ($css === '') {
            throw new InvalidSheet('The stylesheet is empty.');
        }

        if (strlen($css) > self::MAX_BYTES) {
            throw new InvalidSheet(sprintf('The stylesheet is larger than %d bytes.', self::MAX_BYTES)); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception text, escaped where it is printed
        }

        if (!str_starts_with($css, self::HEADER)) {
            throw new InvalidSheet('The stylesheet was not compiled by YOOtheme Pro (header comment missing).');
        }

        if (preg_match('~</style|<script~i', $css) === 1) {
            throw new InvalidSheet('The stylesheet contains markup.');
        }
    }
}
