<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * The one rule shared by the head listener and the toggle element: the switch is live on the site
 * when an alternate scheme was captured for the current theme id and its files are present.
 */
final class Runtime
{
    public static function activeState(Platform $platform, int $themeId): ?State
    {
        $state = $platform->state($themeId);

        return $state && $state->themeId === $themeId && $platform->store()->has($state) ? $state : null;
    }
}
