<?php

declare(strict_types=1);

namespace DarkMode\Wordpress;

use DarkMode\Assets;
use DarkMode\HeaderToggle;
use DarkMode\Platform;
use DarkMode\Runtime;
use YOOtheme\Config;
use YOOtheme\Metadata;
use YOOtheme\Theme\Widgets\WidgetsListener;

use function YOOtheme\app;

/**
 * WordPress side of the native header option (prototype). YOOtheme renders every header position
 * with dynamic_sidebar() and adds its own items (logo, search, social) in a `dynamic_sidebar_after`
 * listener at priority 10, from the public `WidgetsListener::$widgets` list. This runs at 9 and
 * appends one more item there, so YOOtheme lays it out like its own (uk-navbar-item, split/push).
 * `is_active_sidebar` makes an otherwise empty position render. Like YOOtheme's own listeners, both
 * do nothing in the admin and in cron, where no header is rendered.
 */
final class HeaderItem
{
    public function __construct(private readonly Config $config, private readonly Platform $platform) {}

    /**
     * @param bool $active
     * @param int|string $sidebar
     */
    public function isActive($active, $sidebar): bool
    {
        if (!self::front()) {
            return (bool) $active;
        }

        return (bool) $active || ($this->placement((string) $sidebar) !== null && $this->live() !== null);
    }

    /**
     * @param int|string $sidebar
     */
    public function append($sidebar): void
    {
        if (!self::front()) {
            return;
        }
        $sidebar = (string) $sidebar;
        $edge = $this->placement($sidebar);
        $visible = $this->live();
        // YOOtheme internals changed (class or property gone): show nothing rather than break the header.
        if ($edge === null || $visible === null || !class_exists(WidgetsListener::class)
            || !property_exists(WidgetsListener::class, 'widgets')) {
            return;
        }

        $listener = app(WidgetsListener::class);

        $item = (object) [
            'id' => 'darkmode-toggle',
            'title' => '',
            'position' => $sidebar,
            'attrs' => ['class' => []],
            'type' => 'darkmode-toggle',
            'content' => HeaderToggle::markup($this->config->get('~theme.' . HeaderToggle::NO_AUTO), $visible),
        ];

        // YOOtheme names a Navigation Menu widget's type "menu" (WidgetsListener::createWidget).
        $listener->widgets[$sidebar] = HeaderToggle::insert(
            $listener->widgets[$sidebar] ?? [],
            $item,
            $edge,
            static fn(object $widget): bool => true,
            static fn(object $widget): bool => ($widget->type ?? null) === 'menu',
        );

        Assets::register(app(Metadata::class), dirname(__DIR__, 2) . '/darkmode/assets');
    }

    /** Same condition YOOtheme uses to register its widget listeners. */
    private static function front(): bool
    {
        return !is_admin() && !wp_doing_cron();
    }

    /** @return 'start'|'end'|null */
    private function placement(string $sidebar): ?string
    {
        return HeaderToggle::placement(
            $sidebar,
            $this->config->get('~theme.' . HeaderToggle::DESKTOP),
            $this->config->get('~theme.' . HeaderToggle::MOBILE),
        );
    }

    private function live(): ?bool
    {
        return HeaderToggle::visibility(
            Runtime::activeState($this->platform, (int) $this->config->get('theme.id')) !== null,
            (bool) $this->config->get('app.isCustomizer'),
        );
    }
}
