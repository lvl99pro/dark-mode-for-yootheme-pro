<?php

declare(strict_types=1);

defined('YOOLAB_DARKMODE_LOG_LEVEL') || define('YOOLAB_DARKMODE_LOG_LEVEL', 'INFO'); // the migration tests read INFO events

require_once __DIR__ . '/../Support/wp-doubles.php';

use DarkMode\Wordpress\OlderCopy;
use DarkMode\Wordpress\WordpressPlatform;

// One plugins directory for the whole process: WP_PLUGIN_DIR is a constant.
if (!defined('WP_PLUGIN_DIR')) {
    define('WP_PLUGIN_DIR', sys_get_temp_dir() . '/darkmode-tests-plugins-' . getmypid());
}
if (!defined('WP_UNINSTALL_PLUGIN')) {
    define('WP_UNINSTALL_PLUGIN', 'yoolab-dark-mode-for-yootheme-pro/yoolab-dark-mode-for-yootheme-pro.php');
}

function migrationUploads(): string
{
    $dir = sys_get_temp_dir() . '/darkmode-tests-' . bin2hex(random_bytes(4));
    mkdir($dir . '/darkmode', 0o755, true);
    file_put_contents($dir . '/darkmode/theme.1.alt.css', 'html{background:#000}');
    file_put_contents($dir . '/darkmode/theme.1.alt.diff.css', 'html{color:#fff}');

    return $dir;
}

/** Same steps as WordPress's delete_plugins(): pre_uninstall_plugin, the uninstall, deleted_plugin. */
function deleteOldCopy(bool $skipDelete = false, int $uninstallRuns = 1, string $plugin = OlderCopy::PLUGINS[0]): void
{
    for ($i = 0; $i < $uninstallRuns; ++$i) {
        wpDo('pre_uninstall_plugin', $plugin);
        // The 0.9.0 uninstall.php: its option (the old name) and the sheets removed.
        delete_option(WordpressPlatform::LEGACY_OPTION);
        foreach (glob($GLOBALS['wp']['uploads'] . '/darkmode/*') ?: [] as $file) {
            unlink($file);
        }
    }
    if (!$skipDelete) {
        wpDo('deleted_plugin', $plugin, true);
    }
}

function legacyDir(bool $present, string $plugin = OlderCopy::PLUGINS[0]): void
{
    $file = WP_PLUGIN_DIR . '/' . $plugin;
    if ($present) {
        @mkdir(dirname($file), 0o755, true);
        file_put_contents($file, '<?php');
    } elseif (is_file($file)) {
        unlink($file);
    }
}

/** PHPUnit 12 redirects error_log() once the test starts; point it at our file inside the test. */
function logHere(string $file): void
{
    ini_set('error_log', $file);
}

function runUninstall(): void
{
    require dirname(__DIR__, 2) . '/build/wordpress/uninstall.php';
}

beforeEach(function () {
    $this->uploads = migrationUploads();
    wpReset($this->uploads, ['options' => [WordpressPlatform::OPTION => ['states' => ['1' => ['style' => 'fuse']]]]]);
    $this->log = tempnam(sys_get_temp_dir(), 'darkmode-log');
    $this->previousLog = ini_set('error_log', $this->log);
    OlderCopy::keepDataWhenDeleted();
    foreach (OlderCopy::PLUGINS as $plugin) {
        legacyDir(false, $plugin);
    }
});

afterEach(function () {
    ini_set('error_log', (string) $this->previousLog);
    @unlink($this->log);
});

it('detects an older copy as active on the site or network-wide', function (string $plugin) {
    expect(OlderCopy::active())->toBeNull();
    wpReset($this->uploads, ['options' => ['active_plugins' => ['other/other.php', $plugin]]]);
    expect(OlderCopy::active())->toBe($plugin);
    wpReset($this->uploads, ['multisite' => true, 'site_options' => ['active_sitewide_plugins' => [$plugin => 1]]]);
    expect(OlderCopy::active())->toBe($plugin);
})->with(OlderCopy::PLUGINS);

it('keeps the data when the 0.10.x copy (folder dark-mode-for-yootheme-pro) is deleted', function () {
    logHere($this->log);
    deleteOldCopy(plugin: OlderCopy::PLUGINS[1]);

    expect(get_option(WordpressPlatform::OPTION))->toBe(['states' => ['1' => ['style' => 'fuse']]])
        ->and(file_get_contents($this->uploads . '/darkmode/theme.1.alt.css'))->toBe('html{background:#000}')
        ->and((string) file_get_contents($this->log))->toContain('"copy":"dark-mode-for-yootheme-pro/dark-mode-for-yootheme-pro.php","files":2');
});

it('keeps the option and the sheets when the old copy is deleted', function () {
    logHere($this->log);
    deleteOldCopy();

    expect(get_option(WordpressPlatform::OPTION))->toBe(['states' => ['1' => ['style' => 'fuse']]])
        ->and(file_get_contents($this->uploads . '/darkmode/theme.1.alt.css'))->toBe('html{background:#000}')
        ->and(glob($this->uploads . '/darkmode/*.tmp'))->toBe([])
        ->and((string) file_get_contents($this->log))->toContain('"event":"legacy_copy_data_kept","copy":"darkmode/darkmode.php","files":2');
});

it('keeps the first copy when WP-CLI runs the uninstall twice', function () {
    deleteOldCopy(uninstallRuns: 2);

    expect(file_get_contents($this->uploads . '/darkmode/theme.1.alt.diff.css'))->toBe('html{color:#fff}');
});

it('puts the data back at shutdown when no deletion follows (--skip-delete)', function () {
    deleteOldCopy(skipDelete: true);
    expect(is_file($this->uploads . '/darkmode/theme.1.alt.css'))->toBeFalse();

    wpDo('shutdown');

    expect(get_option(WordpressPlatform::OPTION))->not->toBeNull()
        ->and(is_file($this->uploads . '/darkmode/theme.1.alt.css'))->toBeTrue();
});

it('ignores other plugins and restores only once', function () {
    logHere($this->log);
    wpDo('pre_uninstall_plugin', 'other/other.php');
    wpDo('deleted_plugin', 'other/other.php', true);
    expect((string) file_get_contents($this->log))->toBe('');

    deleteOldCopy();
    wpDo('shutdown');
    expect(substr_count((string) file_get_contents($this->log), 'legacy_copy_data_kept'))->toBe(1);
});

it('logs an ERROR naming the files it could not write back', function () {
    logHere($this->log);
    wpDo('pre_uninstall_plugin', OlderCopy::PLUGINS[0]);
    // The uploads dir becomes a file: nothing can be written there.
    array_map('unlink', glob($this->uploads . '/darkmode/*') ?: []);
    rmdir($this->uploads . '/darkmode');
    file_put_contents($this->uploads . '/darkmode', 'not a directory');
    wpDo('deleted_plugin', OlderCopy::PLUGINS[0], true);

    $log = (string) file_get_contents($this->log);
    expect($log)->toContain('"level":"ERROR","event":"legacy_copy_data_lost"')
        ->and($log)->toContain('theme.1.alt.css')
        ->and($log)->not->toContain('legacy_copy_data_kept');
});

it('uninstall removes the option and the sheets', function () {
    runUninstall();

    expect(get_option(WordpressPlatform::OPTION, null))->toBeNull()
        ->and(is_dir($this->uploads . '/darkmode'))->toBeFalse();
});

it('uninstall keeps everything while an older copy is still installed', function (string $plugin) {
    legacyDir(true, $plugin);
    runUninstall();
    legacyDir(false, $plugin);

    expect(get_option(WordpressPlatform::OPTION))->not->toBeNull()
        ->and(is_file($this->uploads . '/darkmode/theme.1.alt.css'))->toBeTrue();
})->with(OlderCopy::PLUGINS);

it('uninstall cleans every site of a multisite network', function () {
    $second = migrationUploads();
    wpReset($this->uploads, ['multisite' => true, 'sites' => [
        1 => ['uploads' => $this->uploads, 'options' => [WordpressPlatform::OPTION => ['states' => []]]],
        2 => ['uploads' => $second, 'options' => [WordpressPlatform::OPTION => ['states' => []], 'blogname' => 'B']],
    ]]);

    runUninstall();

    expect($GLOBALS['wp']['sites'][1]['options'])->toBe([])
        ->and($GLOBALS['wp']['sites'][2]['options'])->toBe(['blogname' => 'B'])
        ->and(is_dir($this->uploads . '/darkmode'))->toBeFalse()
        ->and(is_dir($second . '/darkmode'))->toBeFalse()
        ->and($GLOBALS['wp']['blog'])->toBeNull();
});

function legacyState(): array
{
    return ['base' => 'light', 'theme_id' => 1, 'style' => 'fuse', 'captured_at' => '2026-12-01T00:00:00+00:00', 'alt_hash' => str_repeat('a', 64), 'base_hash_at_capture' => str_repeat('b', 64)];
}

it('moves a state stored under the 0.10.1 option name, once', function () {
    logHere($this->log);
    wpReset($this->uploads, ['options' => [WordpressPlatform::LEGACY_OPTION => legacyState()]]);

    expect((new WordpressPlatform())->state(1)?->style)->toBe('fuse')
        ->and(get_option(WordpressPlatform::OPTION))->toBe(legacyState())
        ->and(get_option(WordpressPlatform::LEGACY_OPTION, null))->toBeNull()
        ->and((string) file_get_contents($this->log))->toContain('"event":"option_renamed"');
});

it('leaves a "darkmode" option of another plugin alone and stores an empty marker', function () {
    wpReset($this->uploads, ['options' => [WordpressPlatform::LEGACY_OPTION => 'someone else']]);

    expect((new WordpressPlatform())->state(1))->toBeNull()
        ->and(get_option(WordpressPlatform::LEGACY_OPTION))->toBe('someone else')
        ->and(get_option(WordpressPlatform::OPTION))->toBe([]);
});

it('the old copy deleted before any request still keeps the state, under the new name', function () {
    wpReset($this->uploads, ['options' => [WordpressPlatform::LEGACY_OPTION => legacyState()]]);
    OlderCopy::keepDataWhenDeleted(); // wpReset() dropped the hooks
    deleteOldCopy();

    expect(get_option(WordpressPlatform::OPTION))->toBe(legacyState())
        ->and(get_option(WordpressPlatform::LEGACY_OPTION, null))->toBeNull()
        ->and(is_file($this->uploads . '/darkmode/theme.1.alt.css'))->toBeTrue();
});

it('uninstall removes a never-moved old option only when it is this plugin\'s state', function () {
    wpReset($this->uploads, ['options' => [WordpressPlatform::LEGACY_OPTION => legacyState()]]);
    runUninstall();
    expect(get_option(WordpressPlatform::LEGACY_OPTION, null))->toBeNull();

    wpReset($this->uploads, ['options' => [WordpressPlatform::LEGACY_OPTION => 'someone else']]);
    runUninstall();
    expect(get_option(WordpressPlatform::LEGACY_OPTION))->toBe('someone else');
});
