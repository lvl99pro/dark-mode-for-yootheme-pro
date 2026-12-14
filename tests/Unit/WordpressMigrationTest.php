<?php

declare(strict_types=1);

require_once __DIR__ . '/../Support/wp-doubles.php';

use DarkMode\Wordpress\LegacyCopy;
use DarkMode\Wordpress\WordpressPlatform;

// One plugins directory for the whole process: WP_PLUGIN_DIR is a constant.
if (!defined('WP_PLUGIN_DIR')) {
    define('WP_PLUGIN_DIR', sys_get_temp_dir() . '/darkmode-tests-plugins-' . getmypid());
}
if (!defined('WP_UNINSTALL_PLUGIN')) {
    define('WP_UNINSTALL_PLUGIN', 'dark-mode-for-yootheme-pro/dark-mode-for-yootheme-pro.php');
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
function deleteOldCopy(bool $skipDelete = false, int $uninstallRuns = 1): void
{
    for ($i = 0; $i < $uninstallRuns; ++$i) {
        wpDo('pre_uninstall_plugin', LegacyCopy::PLUGIN);
        // The 0.9.0 uninstall.php: option and sheets removed.
        delete_option(WordpressPlatform::OPTION);
        foreach (glob($GLOBALS['wp']['uploads'] . '/darkmode/*') ?: [] as $file) {
            unlink($file);
        }
    }
    if (!$skipDelete) {
        wpDo('deleted_plugin', LegacyCopy::PLUGIN, true);
    }
}

function legacyDir(bool $present): void
{
    $dir = WP_PLUGIN_DIR . '/darkmode';
    if ($present) {
        @mkdir($dir, 0o755, true);
        file_put_contents($dir . '/darkmode.php', '<?php');
    } elseif (is_file($dir . '/darkmode.php')) {
        unlink($dir . '/darkmode.php');
    }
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
    LegacyCopy::keepDataWhenDeleted();
    legacyDir(false);
});

afterEach(function () {
    ini_set('error_log', (string) $this->previousLog);
    @unlink($this->log);
});

it('detects the old copy as active on the site or network-wide', function () {
    expect(LegacyCopy::isActive())->toBeFalse();
    wpReset($this->uploads, ['options' => ['active_plugins' => [LegacyCopy::PLUGIN]]]);
    expect(LegacyCopy::isActive())->toBeTrue();
    wpReset($this->uploads, ['multisite' => true, 'site_options' => ['active_sitewide_plugins' => [LegacyCopy::PLUGIN => 1]]]);
    expect(LegacyCopy::isActive())->toBeTrue();
});

it('keeps the option and the sheets when the old copy is deleted', function () {
    deleteOldCopy();

    expect(get_option(WordpressPlatform::OPTION))->toBe(['states' => ['1' => ['style' => 'fuse']]])
        ->and(file_get_contents($this->uploads . '/darkmode/theme.1.alt.css'))->toBe('html{background:#000}')
        ->and(glob($this->uploads . '/darkmode/*.tmp'))->toBe([])
        ->and((string) file_get_contents($this->log))->toContain('"event":"legacy_copy_data_kept","files":2');
});

it('keeps the first copy when WP-CLI runs the uninstall twice', function () {
    deleteOldCopy(uninstallRuns: 2);

    expect(file_get_contents($this->uploads . '/darkmode/theme.1.alt.diff.css'))->toBe('html{color:#fff}');
});

it('puts the data back at shutdown when no deletion follows (--skip-delete)', function () {
    deleteOldCopy(skipDelete: true);
    expect(get_option(WordpressPlatform::OPTION, null))->toBeNull();

    wpDo('shutdown');

    expect(get_option(WordpressPlatform::OPTION))->not->toBeNull()
        ->and(is_file($this->uploads . '/darkmode/theme.1.alt.css'))->toBeTrue();
});

it('ignores other plugins and restores only once', function () {
    wpDo('pre_uninstall_plugin', 'other/other.php');
    wpDo('deleted_plugin', 'other/other.php', true);
    expect((string) file_get_contents($this->log))->toBe('');

    deleteOldCopy();
    wpDo('shutdown');
    expect(substr_count((string) file_get_contents($this->log), 'legacy_copy_data_kept'))->toBe(1);
});

it('logs an ERROR naming the files it could not write back', function () {
    wpDo('pre_uninstall_plugin', LegacyCopy::PLUGIN);
    // The uploads dir becomes a file: nothing can be written there.
    array_map('unlink', glob($this->uploads . '/darkmode/*') ?: []);
    rmdir($this->uploads . '/darkmode');
    file_put_contents($this->uploads . '/darkmode', 'not a directory');
    wpDo('deleted_plugin', LegacyCopy::PLUGIN, true);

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

it('uninstall keeps everything while the old "darkmode" copy is still installed', function () {
    legacyDir(true);
    runUninstall();
    legacyDir(false);

    expect(get_option(WordpressPlatform::OPTION))->not->toBeNull()
        ->and(is_file($this->uploads . '/darkmode/theme.1.alt.css'))->toBeTrue();
});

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
