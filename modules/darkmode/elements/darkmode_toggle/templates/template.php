<?php

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var YOOtheme\View        $this
 */

use DarkMode\Toggle;

use function YOOtheme\app;

// Loaded by YOOtheme inside WordPress or Joomla only.
if (!defined('ABSPATH')) {
    defined('_JEXEC') || exit;
}

// Variables below are local to YOOtheme's View::render() scope, not globals.
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound

$isCustomizer = (bool) app(YOOtheme\Config::class)->get('app.isCustomizer');
$toggle = Toggle::fromProps($props);

// On the site the markup starts `hidden`: toggle.js reveals it once head.js is running, so
// visitors without JavaScript never see a button that cannot work. The customizer shows it.
$el = $this->el('div', [
    'class' => ['darkmode-toggle', "darkmode-toggle--{$toggle->variant}"],
    'data-darkmode-toggle' => $toggle->variant,
    'hidden' => !$isCustomizer,
]);

$note = !empty($props['darkmode_inactive'])
    ? '<div class="uk-text-meta uk-margin-small-top">Capture an alternate scheme in the plugin settings: until then this toggle is hidden on the site.</div>'
    : '';

// YOOtheme's element builder escapes attributes; Toggle::markup() escapes every value.
echo $el($props, $attrs, $toggle->markup() . $note); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
