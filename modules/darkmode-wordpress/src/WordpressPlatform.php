<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\LogLevel;
use DarkMode\Platform;
use DarkMode\SheetStore;
use DarkMode\State;
use YOOtheme\Path;

/**
 * Captured sheets live in wp-content/uploads/darkmode/ (they survive theme updates);
 * the state is the autoloaded option `yoolab_darkmode`. WordPress has one YOOtheme theme id, so the
 * option holds a single state; a state for another id is treated as absent.
 *
 * Up to 0.10.1 the option was named `darkmode`, a generic name another plugin could also use. It is
 * moved on first read, and only when it holds a state of this plugin.
 */
final class WordpressPlatform implements Platform
{
    public const OPTION = 'yoolab_darkmode';

    public const LEGACY_OPTION = 'darkmode';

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
        $state = State::fromArray(self::stored());

        return $state?->themeId === $themeId ? $state : null;
    }

    public function saveState(State $state): void
    {
        update_option(self::OPTION, $state->toArray(), true);
    }

    public function clearState(int $themeId): void
    {
        update_option(self::OPTION, [], true);
    }

    /**
     * The stored option, moved from the 0.10.1 name on first read. The new option is written even
     * when empty: an autoloaded marker, so later requests never query the old name again.
     */
    public static function stored(): mixed
    {
        $value = get_option(self::OPTION, null);
        if ($value !== null) {
            return $value;
        }

        $legacy = get_option(self::LEGACY_OPTION, null);
        $ours = State::fromArray($legacy) !== null;
        update_option(self::OPTION, $ours ? $legacy : [], true);
        if ($ours) {
            delete_option(self::LEGACY_OPTION);
            self::write('INFO', 'option_renamed', ['from' => self::LEGACY_OPTION, 'to' => self::OPTION]);
        }

        return $ours ? $legacy : [];
    }

    public function canCapture(): bool
    {
        return current_user_can('edit_theme_options');
    }

    public function log(string $level, string $event, array $fields = []): void
    {
        self::write($level, $event, $fields);
    }

    /**
     * The one WordPress log writer: one JSON event per line in the PHP error log, filtered by
     * LogLevel (INFO only with WP_DEBUG or YOOLAB_DARKMODE_LOG_LEVEL). No secrets or personal data.
     *
     * @param array<string, mixed> $fields
     */
    public static function write(string $level, string $event, array $fields = []): void
    {
        $configured = defined('YOOLAB_DARKMODE_LOG_LEVEL') ? (string) constant('YOOLAB_DARKMODE_LOG_LEVEL') : null;
        if (!LogLevel::allows($level, $configured, defined('WP_DEBUG') && constant('WP_DEBUG'))) {
            return;
        }

        error_log((string) json_encode(['plugin' => 'darkmode', 'level' => $level, 'event' => $event] + $fields, JSON_UNESCAPED_SLASHES)); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- one structured JSON event per line, level-filtered, no secrets or personal data
    }
}
