<?php

declare(strict_types=1);

namespace DarkMode;

/**
 * What the core needs from the CMS: where files live and where the state is persisted.
 * State is per theme id: WordPress has one (Wordpress\WordpressPlatform), Joomla one per YOOtheme
 * template style (Joomla\JoomlaPlatform).
 */
interface Platform
{
    public function store(): SheetStore;

    public function state(int $themeId): ?State;

    public function saveState(State $state): void;

    public function clearState(int $themeId): void;

    /** The current user may capture or remove a scheme (WordPress: edit_theme_options; Joomla: core.admin). */
    public function canCapture(): bool;

    /**
     * One structured event in the CMS log. $level: INFO | WARN | ERROR.
     *
     * @param array<string, scalar|null> $fields
     */
    public function log(string $level, string $event, array $fields = []): void;
}
