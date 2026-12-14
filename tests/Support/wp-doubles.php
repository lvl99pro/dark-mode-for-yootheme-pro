<?php

declare(strict_types=1);

// Hand-written runtime doubles of the few WordPress functions LegacyCopy and uninstall.php call.
// State lives in $GLOBALS['wp'] so each test can reset it with wpReset(). Not WordPress code.

/** @param array<string, mixed> $state */
function wpReset(string $uploads, array $state = []): void
{
    $GLOBALS['wp'] = $state + [
        'uploads' => $uploads,           // basedir of the current site; sites: ['<id>' => basedir]
        'options' => [],                 // current site options; per site: ['<id>' => [...]]
        'site_options' => [],
        'multisite' => false,
        'sites' => [],                   // id => ['uploads' => dir, 'options' => [...]]
        'blog' => null,
        'actions' => [],
    ];
}

function wpDo(string $hook, mixed ...$args): void
{
    foreach ($GLOBALS['wp']['actions'][$hook] ?? [] as $callback) {
        $callback(...$args);
    }
}

/** @return array<string, mixed> */
function &wpOptions(): array
{
    $blog = $GLOBALS['wp']['blog'];
    if ($blog === null) {
        return $GLOBALS['wp']['options'];
    }

    return $GLOBALS['wp']['sites'][$blog]['options'];
}

if (!function_exists('add_action')) {
    function add_action(string $hook, callable $callback, int $priority = 10, int $args = 1): bool
    {
        $GLOBALS['wp']['actions'][$hook][] = $callback;

        return true;
    }

    function get_option(string $name, mixed $default = false): mixed
    {
        return wpOptions()[$name] ?? $default;
    }

    function update_option(string $name, mixed $value, ?bool $autoload = null): bool
    {
        wpOptions()[$name] = $value;

        return true;
    }

    function delete_option(string $name): bool
    {
        $options = &wpOptions();
        unset($options[$name]);

        return true;
    }

    function get_site_option(string $name, mixed $default = false): mixed
    {
        return $GLOBALS['wp']['site_options'][$name] ?? $default;
    }

    function is_multisite(): bool
    {
        return $GLOBALS['wp']['multisite'];
    }

    /** @return array{basedir: string} */
    function wp_upload_dir(mixed $time = null, bool $create = true): array
    {
        $blog = $GLOBALS['wp']['blog'];

        return ['basedir' => $blog === null ? $GLOBALS['wp']['uploads'] : $GLOBALS['wp']['sites'][$blog]['uploads']];
    }

    function wp_mkdir_p(string $dir): bool
    {
        if (file_exists($dir)) {
            return is_dir($dir);
        }

        return mkdir($dir, 0o755, true);
    }

    function wp_delete_file(string $file): void
    {
        @unlink($file);
    }

    /** @param array<string, mixed> $args @return list<int> */
    function get_sites(array $args = []): array
    {
        return array_keys($GLOBALS['wp']['sites']);
    }

    function switch_to_blog(int $id): bool
    {
        $GLOBALS['wp']['blog'] = $id;

        return true;
    }

    function restore_current_blog(): bool
    {
        $GLOBALS['wp']['blog'] = null;

        return true;
    }
}
