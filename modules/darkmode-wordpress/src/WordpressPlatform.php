<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\Platform;
use DarkMode\SheetStore;
use DarkMode\State;
use YOOtheme\Path;

/**
 * Captured sheets live in wp-content/uploads/darkmode/ (they survive theme updates);
 * the state is the autoloaded option `darkmode`. WordPress has one YOOtheme theme id, so the
 * option holds a single state; a state for another id is treated as absent.
 */
final class WordpressPlatform implements Platform
{
    public const OPTION = 'darkmode';

    private ?SheetStore $store = null;

    public function store(): SheetStore
    {
        if ($this->store === null) {
            // Second argument false: do not create the year/month upload folder as a side effect.
            $uploads = wp_upload_dir(null, false);
            $this->store = new SheetStore(
                Path::get('~theme/css'),
                $uploads['basedir'] . '/darkmode',
                set_url_scheme($uploads['baseurl'] . '/darkmode'),
                wp_make_link_relative(get_template_directory_uri() . '/css'),
            );
        }

        return $this->store;
    }

    public function state(int $themeId): ?State
    {
        $state = State::fromArray(get_option(self::OPTION));

        return $state?->themeId === $themeId ? $state : null;
    }

    public function saveState(State $state): void
    {
        update_option(self::OPTION, $state->toArray(), true);
    }

    public function clearState(int $themeId): void
    {
        delete_option(self::OPTION);
    }

    public function canCapture(): bool
    {
        return current_user_can('edit_theme_options');
    }

    public function log(string $level, string $event, array $fields = []): void
    {
        error_log((string) json_encode(['plugin' => 'darkmode', 'level' => $level, 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one structured JSON event per line, no secrets or personal data
    }
}
