<?php

// e2e fixtures, run with `wp eval-file` inside the sandbox (no declare(strict_types): eval-file
// rejects it). First argument:
//   reset     - remove state and files; (re)create the toggle test page
//   synthetic - reset, then capture a small synthetic alternate sheet through SheetStore
//   lowcontrast - synthetic, plus two text colours that are unreadable on its dark page
//   darkimages - synthetic, plus image/panel elements with a dark image (generated JPEG/SVG files)
//   header    - synthetic, plus the native header option: Navbar End (desktop) and Navbar End (mobile)
//   lightweight - synthetic on top of the site's real main sheet, as a captured style is: the diff
//               must transfer less than the full sheet, which a few-rule sheet never does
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

// Generated test images (solid colours, not real artwork) for the darkimages mode.
$uploads = wp_upload_dir(null, false);
$imageDir = $uploads['basedir'] . '/darkmode-e2e';
foreach (glob("{$imageDir}/*") ?: [] as $file) {
    unlink($file);
}
if (is_dir($imageDir)) {
    rmdir($imageDir);
}

if ($mode !== 'cleanup') {
    $node = static fn(string $type, array $props = [], array $children = []): array => array_filter(['type' => $type, 'props' => (object) $props, 'children' => $children], static fn($v) => $v !== []);
    $layout = $node('layout', [], [$node('section', ['style' => 'default'], [$node('row', [], [$node('column', [], [
        $node('darkmode_toggle', ['variant' => 'icon', 'id' => 'e2e-icon']),
        $node('darkmode_toggle', ['variant' => 'segmented', 'show_labels' => true, 'id' => 'e2e-segmented', 'label_light' => 'Claro']),
        ...($mode === 'darkimages' ? darkImageNodes($node, $imageDir, 'wp-content/uploads/darkmode-e2e') : []),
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

if (in_array($mode, ['synthetic', 'lowcontrast', 'darkimages', 'header', 'lightweight'], true)) {
    $src = sys_get_temp_dir() . '/darkmode-e2e-' . bin2hex(random_bytes(4));
    mkdir($src);
    file_put_contents(
        "{$src}/theme.{$themeId}.css",
        "/* YOOtheme Pro v0.0.0 compiled on 2026-12-10T00:00:00+00:00 (darkmode e2e fixture) */\n"
        . ($mode === 'lightweight' ? mainSheetBody(get_template_directory() . "/css/theme.{$themeId}.css") : '')
        . "html{background:#101214;color:#e6e6e6}\n.uk-section-default{background:#101214}\n"
        . ($mode === 'lowcontrast' ? ".uk-text-emphasis{color:#151515}\n.uk-text-muted{color:#202020!important}\n" : ''),
    );

    $uploads = wp_upload_dir(null, false);
    $store = new SheetStore($src, $uploads['basedir'] . '/darkmode', $uploads['baseurl'] . '/darkmode', '/wp-content/themes/yootheme/css');
    $platform->saveState($store->capture($themeId, Scheme::Light, 'e2e-synthetic', new DateTimeImmutable()));

    unlink("{$src}/theme.{$themeId}.css");
    rmdir($src);
}

// Native header option: set only in header mode, removed by every other mode (YOOtheme's theme config).
$config = json_decode((string) get_theme_mod('config', '{}'), true) ?: [];
$before = $config;
unset($config['header']['darkmode_toggle'], $config['header']['darkmode_toggle_no_auto'], $config['mobile']['header']['darkmode_toggle']);
if ($mode === 'header') {
    $config['header']['darkmode_toggle'] = 'navbar:end';
    $config['mobile']['header']['darkmode_toggle'] = 'navbar-mobile:end';
}
if ($config !== $before) {
    set_theme_mod('config', json_encode($config, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
}

echo json_encode(['mode' => $mode, 'theme_id' => $themeId, 'state' => $platform->state($themeId)?->toArray()]), "\n";

/**
 * Writes the test images and returns the builder nodes that use them: a JPEG with a JPEG dark image,
 * the same light JPEG with an SVG dark image (two elements sharing one light image), and a panel.
 * Also used by joomla-fixtures.php (same code, kept in sync by hand).
 */
function darkImageNodes(callable $node, string $dir, string $rel): array
{
    @mkdir($dir, 0o755, true);
    foreach (['light' => [250, 240, 200], 'dark' => [20, 30, 60]] as $name => $rgb) {
        $im = imagecreatetruecolor(1600, 800);
        imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
        imagejpeg($im, "{$dir}/hero-{$name}.jpg", 80);
    }
    file_put_contents("{$dir}/logo-dark.svg", '<svg xmlns="http://www.w3.org/2000/svg" width="400" height="200"><rect width="400" height="200" fill="#123"/></svg>');

    return [
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/hero-dark.jpg", 'image_alt' => 'e2e-jpg', 'image_width' => 800, 'image_height' => 400]),
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/logo-dark.svg", 'image_alt' => 'e2e-svg']),
        $node('panel', ['title' => 'e2e panel', 'image' => "{$rel}/hero-light.jpg", 'darkmode_image' => "{$rel}/hero-dark.jpg", 'image_alt' => 'e2e-panel', 'image_width' => 400]),
        $node('image', ['image' => "{$rel}/hero-light.jpg", 'image_alt' => 'e2e-plain', 'image_width' => 200]),
    ];
}

/** The site's compiled main sheet without its "YOOtheme Pro … compiled" header comment. */
function mainSheetBody(string $path): string
{
    return (string) preg_replace('~^/\*.*?\*/\s*~s', '', (string) file_get_contents($path)) . "\n";
}
