<?php

/*
 * Minimal test doubles for the YOOtheme and Joomla pieces the header item touches (HeaderItem on
 * WordPress, HeaderModules on Joomla). Unit tests run without either; these mirror only the
 * behaviour the adapters rely on (see stubs/yootheme.stub and stubs/joomla.stub).
 */

declare(strict_types=1);

namespace YOOtheme {
    if (!class_exists(Config::class)) {
        class Config
        {
            /** @param array<string, mixed> $values */
            public function __construct(public array $values = []) {}

            public function get(string $key, mixed $default = null): mixed
            {
                return $this->values[$key] ?? $default;
            }
        }
    }

    if (!class_exists(Metadata::class)) {
        class Metadata
        {
            /** @var array<string, mixed> */
            public array $set = [];

            public function set(string $name, mixed $value): void
            {
                $this->set[$name] = $value;
            }
        }
    }

    if (!function_exists('YOOtheme\app')) {
        /** Service registry for app(): tests put instances in $GLOBALS['yootheme_app']. */
        function app(string $id): object
        {
            return $GLOBALS['yootheme_app'][$id] ?? throw new \RuntimeException("no test service {$id}");
        }
    }
}

namespace YOOtheme\Theme\Widgets {
    if (!class_exists(WidgetsListener::class)) {
        class WidgetsListener
        {
            /** @var array<string, list<object>> */
            public array $widgets = [];
        }
    }
}

namespace Joomla\CMS\Document {
    if (!class_exists(Document::class)) {
        class Document {}

        class HtmlDocument extends Document {}
    }
}

namespace DarkMode\Tests {
    use DarkMode\Platform;
    use DarkMode\SheetStore;
    use DarkMode\State;

    final class FakePlatform implements Platform
    {
        public function __construct(private readonly SheetStore $store, private readonly ?State $state) {}

        public function store(): SheetStore
        {
            return $this->store;
        }

        public function state(int $themeId): ?State
        {
            return $this->state;
        }

        public function saveState(State $state): void {}

        public function clearState(int $themeId): void {}

        public function canCapture(): bool
        {
            return true;
        }

        public function log(string $level, string $event, array $fields = []): void {}
    }

    /** Stand-in for Joomla's AfterCleanModuleListEvent. */
    final class FakeModuleEvent
    {
        /** @param list<object> $modules */
        public function __construct(public array $modules) {}

        /** @return list<object> */
        public function getModules(): array
        {
            return $this->modules;
        }

        public function setArgument(string $name, mixed $value): void
        {
            $this->modules = $value;
        }
    }
}

namespace {
    // WordPress request context for HeaderItem: front end unless a test sets $GLOBALS['wp_admin'].
    if (!function_exists('is_admin')) {
        function is_admin(): bool
        {
            return (bool) ($GLOBALS['wp_admin'] ?? false);
        }

        function wp_doing_cron(): bool
        {
            return (bool) ($GLOBALS['wp_cron'] ?? false);
        }
    }
}
