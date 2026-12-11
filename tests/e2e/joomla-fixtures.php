<?php

// Joomla e2e fixtures, run inside the Joomla container: php joomla-fixtures.php <mode>
//   reset     - remove captured files and state; (re)create the toggle test article
//   synthetic - reset, then write a small synthetic alternate sheet and its state
//   cleanup   - remove files, state and the test article; check the plugin row in
// Uses the site's default YOOtheme template style. Prints JSON with the theme id and article URL.
// The synthetic sheet is not YOOtheme code (header + a few known colours); see fixtures.php.

require '/var/www/html/configuration.php';

$mode = $argv[1] ?? 'reset';
$c = new JConfig();
$db = new mysqli($c->host, $c->user, $c->password, $c->db);
$p = $c->dbprefix;
$root = '/var/www/html';

$themeId = (int) $db->query("SELECT id FROM {$p}template_styles WHERE client_id = 0 AND template = 'yootheme' ORDER BY home DESC, id LIMIT 1")->fetch_row()[0];

// Files and state (state lives in the plugin row's custom_data, see JoomlaPlatform).
foreach (glob("{$root}/images/darkmode/theme.{$themeId}.alt*.css") ?: [] as $file) {
    unlink($file);
}
$db->query("UPDATE {$p}extensions SET custom_data = '', checked_out = NULL, checked_out_time = NULL WHERE type = 'plugin' AND folder = 'system' AND element = 'darkmode'");

// Test article with both toggle variants, stored like YOOtheme's PageController does.
$alias = 'darkmode-e2e-toggle';
$stmt = $db->prepare("DELETE FROM {$p}content WHERE alias = ?");
$stmt->bind_param('s', $alias);
$stmt->execute();

$url = null;
if ($mode !== 'cleanup') {
    $el = static fn(string $type, array $props): array => ['type' => $type, 'props' => $props];
    $layout = ['type' => 'layout', 'version' => '5.0.56', 'children' => [[
        'type' => 'section', 'props' => new stdClass(), 'children' => [[
            'type' => 'row', 'children' => [['type' => 'column', 'props' => new stdClass(), 'children' => [
                $el('darkmode_toggle', ['variant' => 'icon', 'id' => 'e2e-icon']),
                $el('darkmode_toggle', ['variant' => 'segmented', 'show_labels' => true, 'id' => 'e2e-segmented', 'label_light' => 'Claro']),
            ]]],
        ]],
    ]]];
    $fulltext = '<!-- ' . json_encode($layout, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ' -->';
    $intro = '<p>Dark Mode e2e.</p>';
    $now = gmdate('Y-m-d H:i:s');
    $stmt = $db->prepare("INSERT INTO {$p}content
        (title, alias, introtext, `fulltext`, state, catid, created, created_by, modified, publish_up,
         images, urls, attribs, metakey, metadesc, metadata, access, language, version)
        VALUES ('Dark Mode e2e toggle', ?, ?, ?, 1, 2, ?, 0, ?, ?, '{}', '{}', '{}', '', '', '{}', 1, '*', 1)");
    $stmt->bind_param('ssssss', $alias, $intro, $fulltext, $now, $now, $now);
    $stmt->execute();
    $url = "/index.php?option=com_content&view=article&id={$db->insert_id}&catid=2";
}

if ($mode === 'synthetic') {
    $css = "/* YOOtheme Pro v0.0.0 compiled on 2026-12-10T00:00:00+00:00 (darkmode e2e fixture) */\n"
        . "html{background:#101214;color:#e6e6e6}\n.uk-section-default{background:#101214}\n";
    @mkdir("{$root}/images/darkmode", 0o755, true);
    file_put_contents("{$root}/images/darkmode/theme.{$themeId}.alt.css", $css);
    $hash = hash('sha256', $css);
    $state = ['states' => [(string) $themeId => [
        'base' => 'light', 'theme_id' => $themeId, 'style' => 'e2e-synthetic',
        'captured_at' => gmdate(DATE_ATOM), 'alt_hash' => $hash, 'base_hash_at_capture' => $hash, 'has_rtl' => false,
    ]]];
    $json = json_encode($state, JSON_UNESCAPED_SLASHES);
    $stmt = $db->prepare("UPDATE {$p}extensions SET custom_data = ? WHERE type = 'plugin' AND folder = 'system' AND element = 'darkmode'");
    $stmt->bind_param('s', $json);
    $stmt->execute();
}

$extensionId = (int) $db->query("SELECT extension_id FROM {$p}extensions WHERE type = 'plugin' AND folder = 'system' AND element = 'darkmode'")->fetch_row()[0];
echo json_encode(['mode' => $mode, 'theme_id' => $themeId, 'extension_id' => $extensionId, 'toggle_url' => $url]), "\n";
