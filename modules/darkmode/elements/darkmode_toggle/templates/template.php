<?php

/**
 * @var array<string, mixed> $props
 * @var array<string, mixed> $attrs
 * @var YOOtheme\View        $this
 */

use DarkMode\Toggle;

use function YOOtheme\app;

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

echo $el($props, $attrs, $toggle->markup() . $note);
