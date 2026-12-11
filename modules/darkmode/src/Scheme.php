<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * A colour scheme. The site's main YOOtheme style has the base scheme; the captured style is the
 * alternate, always the opposite scheme (a dark-base site gets a light mode).
 */
enum Scheme: string
{
    case Light = 'light';
    case Dark = 'dark';

    public function opposite(): self
    {
        return $this === self::Light ? self::Dark : self::Light;
    }

    /** The media query that selects this scheme when the visitor has made no explicit choice. */
    public function mediaQuery(): string
    {
        return "(prefers-color-scheme: {$this->value})";
    }

    /** Unknown or missing input falls back to light, the common case. */
    public static function fromInput(mixed $value): self
    {
        return is_string($value) ? (self::tryFrom($value) ?? self::Light) : self::Light;
    }
}
