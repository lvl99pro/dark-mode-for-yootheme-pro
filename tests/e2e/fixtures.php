<?php

// e2e fixtures, run with `wp eval-file` inside the sandbox (no declare(strict_types): eval-file
// rejects it). First argument:
//   reset     - remove state and files; (re)create the toggle test page
//   synthetic - reset, then capture a small synthetic alternate sheet through SheetStore
//   lowcontrast - synthetic, plus two text colours that are unreadable on its dark page
//   cleanup   - remove state, files and the toggle test page (leaves the sandbox as found)
//
// The synthetic sheet is not YOOtheme code: a YOOtheme-style header plus a few known colours the
// browser checks assert on. Pixel fidelity of real styles was measured in ../../spike/.

use DarkMode\Platform;
use DarkMode\Scheme;
use DarkMode\SheetStore;
use YOOtheme\Config;

use function YOOtheme\app;

$mode = $args[0] ?? 'reset';
$platform = app(Platform::class);
$themeId = (int) app(Config::class)->get('theme.id');

$platform->store()->clear($themeId);
$platform->clearState($themeId);

// Test page with both toggle variants (builder layout JSON in post_content, as YOOtheme stores it).
$slug = 'darkmode-e2e-toggle';
$existing = get_page_by_path($slug, OBJECT, 'page');
if ($existing) {
    wp_delete_post($existing->ID, true);
}

if ($mode !== 'cleanup') {
    $node = static fn(string $type, array $props = [], array $children = []): array => array_filter(['type' => $type, 'props' => (object) $props, 'children' => $children], static fn($v) => $v !== []);
    $layout = $node('layout', [], [$node('section', ['style' => 'default'], [$node('row', [], [$node('column', [], [
        $node('darkmode_toggle', ['variant' => 'icon', 'id' => 'e2e-icon']),
        $node('darkmode_toggle', ['variant' => 'segmented', 'show_labels' => true, 'id' => 'e2e-segmented', 'label_light' => 'Claro']),
    ])])])]);
    $id = wp_insert_post([
        'post_type' => 'page',
        'post_name' => $slug,
        'post_title' => 'Dark Mode e2e toggle',
        'post_status' => 'publish',
        'post_content' => wp_slash('<!-- ' . wp_json_encode($layout) . ' -->'),
    ], true);
    if (is_wp_error($id)) {
        fwrite(STDERR, 'insert failed: ' . $id->get_error_message() . "\n");
        exit(1);
    }
}

if ($mode === 'synthetic' || $mode === 'lowcontrast') {
    $src = sys_get_temp_dir() . '/darkmode-e2e-' . bin2hex(random_bytes(4));
    mkdir($src);
    file_put_contents(
        "{$src}/theme.{$themeId}.css",
        "/* YOOtheme Pro v0.0.0 compiled on 2026-12-10T00:00:00+00:00 (darkmode e2e fixture) */\n"
        . "html{background:#101214;color:#e6e6e6}\n.uk-section-default{background:#101214}\n"
        . ($mode === 'lowcontrast' ? ".uk-text-emphasis{color:#151515}\n.uk-text-muted{color:#202020!important}\n" : ''),
    );

    $uploads = wp_upload_dir(null, false);
    $store = new SheetStore($src, $uploads['basedir'] . '/darkmode', $uploads['baseurl'] . '/darkmode', '/wp-content/themes/yootheme/css');
    $platform->saveState($store->capture($themeId, Scheme::Light, 'e2e-synthetic', new DateTimeImmutable()));

    unlink("{$src}/theme.{$themeId}.css");
    rmdir($src);
}

echo json_encode(['mode' => $mode, 'theme_id' => $themeId, 'state' => $platform->state($themeId)?->toArray()]), "\n";
